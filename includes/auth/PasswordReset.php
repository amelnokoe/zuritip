<?php
if (!defined('TIPSTER_ROOT')) exit;

/** Forgotten passwords: a one-time link, emailed, good for one hour. */
class TipsterPasswordReset {
    private static function pfx(): string { return TipsterConfig::get('db_prefix','tp_'); }

    /** The stored address, so a forged Host header can never point an emailed link somewhere else. */
    private static function link(string $path): string {
        $base = rtrim((string)TipsterDB::getSetting('site_url', ''), '/');
        return $base === '' ? tp_url($path) : $base.'/'.$path;
    }

    private static function issue(int $uid): string {
        $p = self::pfx(); $token = bin2hex(random_bytes(32));
        TipsterDB::delete("{$p}user_tokens", ['user_id'=>$uid, 'purpose'=>'reset']);
        TipsterDB::insert("{$p}user_tokens", ['user_id'=>$uid, 'purpose'=>'reset', 'token_hash'=>hash('sha256', $token), 'expires_at'=>date('Y-m-d H:i:s', time() + 3600)]);
        return $token;
    }

    public static function lookup(string $token): ?object {
        if (!preg_match('/^[a-f0-9]{64}$/', $token)) return null;
        $p = self::pfx();
        return TipsterDB::row("SELECT u.* FROM `{$p}user_tokens` t JOIN `{$p}users` u ON u.id=t.user_id
            WHERE t.token_hash=? AND t.purpose='reset' AND t.expires_at>? AND u.status='active'", [hash('sha256', $token), tp_now()]) ?: null;
    }

    /** Same answer whether or not the address exists, so it cannot be used to find members. */
    public static function ajaxForgot(): void {
        TipsterCSRF::verify();
        $email = strtolower(trim(tp_post('email')));
        $keys = ['forgot:'.$email, 'forgot-ip:'.tp_client_ip()];
        foreach ($keys as $key) if (TipsterAuth::tooManyAttempts($key)) tp_json(['success'=>false,'message'=>'Too many requests. Please wait a few minutes.'], 429);
        foreach ($keys as $key) TipsterAuth::recordAttempt($key);
        $p = self::pfx();
        $user = TipsterDB::row("SELECT id,email FROM `{$p}users` WHERE email=? AND status='active'", [$email]);
        if ($user) {
            $site = (string)TipsterDB::getSetting('site_name','Naval Stakes');
            $url  = self::link('reset-password?token='.self::issue((int)$user->id));
            $lead = 'Open this link within one hour to choose a new password:';
            $html = '<p>'.tp_h($lead).'</p><p><a href="'.tp_h($url).'">'.tp_h($url).'</a></p><p>If you did not ask for this, ignore this email.</p><p>'.tp_h($site).'</p>';
            if (!TipsterMailer::send($user->email, 'Reset your password - '.$site, $html, "{$lead}\n\n{$url}\n\nIf you did not ask for this, ignore this email.\n\n{$site}"))
                error_log('[tipster] password reset email could not be sent for user #'.(int)$user->id);
        }
        tp_json(['success'=>true,'message'=>'If that email belongs to an account, a reset link is on its way. Check your spam folder too.']);
    }

    public static function ajaxReset(): void {
        TipsterCSRF::verify();
        $user = self::lookup(tp_post('token'));
        if (!$user) tp_json(['success'=>false,'message'=>'This link has expired. Please ask for a new one.']);
        $pass = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
        if (strlen($pass) < 8) tp_json(['success'=>false,'message'=>'Password must be at least 8 characters.']);
        $p = self::pfx(); $id = (int)$user->id;
        TipsterDB::update("{$p}users", ['password'=>password_hash($pass, PASSWORD_DEFAULT), 'auth_epoch'=>(int)($user->auth_epoch ?? 0) + 1, 'token'=>null, 'token_expiry'=>null], ['id'=>$id]);
        TipsterDB::delete("{$p}sessions", ['user_id'=>$id]);                 // sign out everywhere, the app too
        TipsterDB::delete("{$p}user_tokens", ['user_id'=>$id, 'purpose'=>'reset']);
        TipsterDB::audit('account.password_reset', "user #{$id}");
        tp_json(['success'=>true,'message'=>'Password changed. You can now log in.','redirect'=>tp_url('auth')]);
    }
}
