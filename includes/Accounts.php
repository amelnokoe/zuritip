<?php
if (!defined('TIPSTER_ROOT')) exit;

/** Free trial, account deletion, password reset and email confirmation. */
class TipsterAccounts {
    private static function pfx(): string { return TipsterConfig::get('db_prefix','tp_'); }

    /** Called once, when an account is created. Off unless the owner switches it on. */
    public static function newMember(int $uid): void {
        if (TipsterDB::getSetting('trial_enabled','0') === '1') { TipsterAccess::grantVip($uid, 1); TipsterDB::audit('vip.trial', "user #{$uid}"); }
        try { self::sendConfirm($uid); } catch (\Throwable $e) {}
    }

    /** Personal details are removed; payment records stay for bookkeeping. */
    public static function erase(object $user, string $source): void {
        $p = self::pfx(); $id = (int)$user->id;
        TipsterDB::update("{$p}users", [
            'name'=>'Deleted member', 'username'=>null, 'email'=>"deleted-{$id}@invalid.invalid", 'phone'=>null, 'google_id'=>null,
            'password'=>password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT), 'status'=>'deleted', 'vip_expiry'=>null,
            'totp_secret'=>null, 'totp_enabled'=>0, 'totp_recovery'=>null, 'share_image'=>null, 'auth_epoch'=>(int)($user->auth_epoch ?? 0) + 1,
        ], ['id'=>$id]);
        TipsterDB::delete("{$p}sessions", ['user_id'=>$id]);
        TipsterDB::delete("{$p}user_tokens", ['user_id'=>$id]);
        TipsterDB::audit($source.'.account_deleted', "user #{$id}");
    }

    /** Why this account cannot delete itself, or null when it can. */
    public static function deleteBlocker(object $user): ?string {
        if ($user->role !== 'member') return 'Staff accounts can only be removed by the site administrator.';
        if ((float)$user->wallet > 0) return 'Your wallet still holds money. Please contact support before deleting your account.';
        return null;
    }

    public static function ajaxDelete(): void {
        TipsterCSRF::verify();
        $user = TipsterAuth::currentUser();
        if (!$user) tp_json(['success'=>false,'message'=>'Please sign in again.'], 401);
        if ($why = self::deleteBlocker($user)) tp_json(['success'=>false,'message'=>$why]);
        if (TipsterAuth::tooManyAttempts('delete:'.$user->id)) tp_json(['success'=>false,'message'=>'Too many failed attempts. Try again in 15 minutes.'], 429);
        // Google-only members have no password of their own, so they type DELETE instead.
        $typed = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
        $ok = password_verify($typed, $user->password) || (!empty($user->google_id) && $typed === 'DELETE');
        if (!$ok) { TipsterAuth::recordAttempt('delete:'.$user->id); tp_json(['success'=>false,'message'=>'Incorrect password.']); }
        self::erase($user, 'web');
        TipsterAuth::destroy();
        tp_json(['success'=>true,'message'=>'Your account has been deleted.','redirect'=>tp_url('')]);
    }

    /* ── One-time links ──────────────────────────────── */
    private static function issue(int $uid, string $purpose, int $ttl): string {
        $p = self::pfx(); $token = bin2hex(random_bytes(32));
        TipsterDB::delete("{$p}user_tokens", ['user_id'=>$uid, 'purpose'=>$purpose]);
        TipsterDB::insert("{$p}user_tokens", ['user_id'=>$uid, 'purpose'=>$purpose, 'token_hash'=>hash('sha256', $token), 'expires_at'=>date('Y-m-d H:i:s', time() + $ttl)]);
        return $token;
    }

    public static function lookup(string $token, string $purpose): ?object {
        if (!preg_match('/^[a-f0-9]{64}$/', $token)) return null;
        $p = self::pfx();
        return TipsterDB::row("SELECT u.* FROM `{$p}user_tokens` t JOIN `{$p}users` u ON u.id=t.user_id
            WHERE t.token_hash=? AND t.purpose=? AND t.expires_at>? AND u.status='active'", [hash('sha256', $token), $purpose, tp_now()]) ?: null;
    }

    private static function mail(string $to, string $subject, string $lead, string $url): bool {
        $site = (string)TipsterDB::getSetting('site_name','Naval Stakes');
        $html = '<p>'.tp_h($lead).'</p><p><a href="'.tp_h($url).'">'.tp_h($url).'</a></p><p>If you did not ask for this, ignore this email.</p><p>'.tp_h($site).'</p>';
        return TipsterMailer::send($to, $subject.' - '.$site, $html, "{$lead}\n\n{$url}\n\nIf you did not ask for this, ignore this email.\n\n{$site}");
    }

    /** Same answer whether or not the address exists, so it cannot be used to find members. */
    public static function ajaxForgot(): void {
        TipsterCSRF::verify();
        $email = strtolower(trim(tp_post('email')));
        $key = 'forgot:'.$email;
        if (TipsterAuth::tooManyAttempts($key)) tp_json(['success'=>false,'message'=>'Too many requests. Please wait a few minutes.'], 429);
        TipsterAuth::recordAttempt($key);
        $p = self::pfx();
        $user = TipsterDB::row("SELECT id,email FROM `{$p}users` WHERE email=? AND status='active'", [$email]);
        if ($user) self::mail($user->email, 'Reset your password', 'Open this link within one hour to choose a new password:', tp_url('reset-password?token='.self::issue((int)$user->id, 'reset', 3600)));
        tp_json(['success'=>true,'message'=>'If that email belongs to an account, a reset link is on its way. Check your spam folder too.']);
    }

    public static function ajaxReset(): void {
        TipsterCSRF::verify();
        $user = self::lookup(tp_post('token'), 'reset');
        if (!$user) tp_json(['success'=>false,'message'=>'This link has expired. Please ask for a new one.']);
        $pass = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
        if (strlen($pass) < 8) tp_json(['success'=>false,'message'=>'Password must be at least 8 characters.']);
        $p = self::pfx(); $id = (int)$user->id;
        TipsterDB::update("{$p}users", ['password'=>password_hash($pass, PASSWORD_DEFAULT), 'auth_epoch'=>(int)($user->auth_epoch ?? 0) + 1], ['id'=>$id]);
        TipsterDB::delete("{$p}sessions", ['user_id'=>$id]);                 // sign out everywhere
        TipsterDB::delete("{$p}user_tokens", ['user_id'=>$id, 'purpose'=>'reset']);
        TipsterDB::audit('account.password_reset', "user #{$id}");
        tp_json(['success'=>true,'message'=>'Password changed. You can now log in.','redirect'=>tp_url('auth')]);
    }

    public static function sendConfirm(int $uid): bool {
        $p = self::pfx();
        $u = TipsterDB::row("SELECT email,email_verified_at,google_id FROM `{$p}users` WHERE id=?", [$uid]);
        if (!$u || $u->email_verified_at || $u->google_id) return false;      // Google has already confirmed the address
        return self::mail($u->email, 'Confirm your email', 'Open this link to confirm your email address:', tp_url('verify-email?token='.self::issue($uid, 'verify', 3 * 86400)));
    }

    public static function ajaxResendConfirm(): void {
        TipsterCSRF::verify();
        $user = TipsterAuth::currentUser();
        if (!$user) tp_json(['success'=>false,'message'=>'Please sign in again.'], 401);
        if (TipsterAuth::tooManyAttempts('verify:'.$user->id)) tp_json(['success'=>false,'message'=>'Too many requests. Please wait a few minutes.'], 429);
        TipsterAuth::recordAttempt('verify:'.$user->id);
        $sent = self::sendConfirm((int)$user->id);
        tp_json(['success'=>$sent,'message'=>$sent ? 'Confirmation email sent.' : 'The email could not be sent. Please try later.']);
    }

    public static function verify(string $token): bool {
        $user = self::lookup($token, 'verify');
        if (!$user) return false;
        $p = self::pfx();
        TipsterDB::update("{$p}users", ['email_verified_at'=>tp_now()], ['id'=>$user->id]);
        TipsterDB::delete("{$p}user_tokens", ['user_id'=>$user->id, 'purpose'=>'verify']);
        return true;
    }
}
