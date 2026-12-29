<?php
if (!defined('TIPSTER_ROOT')) exit;

/** Two-factor authentication: TOTP (RFC 6238; Google Authenticator, Authy, 1Password, Microsoft Authenticator…) + one-time recovery codes. */
class TipsterTwoFactor {
    const PENDING_TTL = 300;
    private static function pfx(): string { return TipsterConfig::get('db_prefix','tp_'); }

    /* ── TOTP primitives ─────────────────────────────── */
    const B32 = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    public static function b32enc(string $b): string { $o = ''; $bits = ''; foreach (str_split($b) as $c) $bits .= str_pad(decbin(ord($c)), 8, '0', STR_PAD_LEFT); foreach (str_split($bits, 5) as $ch) $o .= self::B32[bindec(str_pad($ch, 5, '0'))]; return $o; }
    public static function b32dec(string $s): string { $s = strtoupper(preg_replace('/[^A-Z2-7]/i', '', $s)); $bits = ''; foreach (str_split($s) as $c) $bits .= str_pad(decbin(strpos(self::B32, $c)), 5, '0', STR_PAD_LEFT); $o = ''; foreach (str_split($bits, 8) as $by) if (strlen($by) === 8) $o .= chr(bindec($by)); return $o; }
    public static function newSecret(): string { return self::b32enc(random_bytes(20)); }
    public static function code(string $secret, int $step): string {
        $h = hash_hmac('sha1', pack('N2', 0, $step), self::b32dec($secret), true); $o = ord($h[19]) & 15;
        $n = ((ord($h[$o]) & 0x7f) << 24) | (ord($h[$o+1]) << 16) | (ord($h[$o+2]) << 8) | ord($h[$o+3]);
        return str_pad((string)($n % 1000000), 6, '0', STR_PAD_LEFT);
    }
    /** Returns the matched time-step (so it can be stored and never accepted twice) or null. Accepts ±1 step (30s) of clock drift. */
    public static function match(string $secret, string $input, int $lastStep = 0): ?int {
        $input = preg_replace('/\D/', '', $input); if (strlen($input) !== 6) return null; $now = intdiv(time(), 30);
        for ($d = -1; $d <= 1; $d++) { $s = $now + $d; if ($s > $lastStep && hash_equals(self::code($secret, $s), $input)) return $s; }
        return null;
    }
    public static function uri(string $secret, string $account): string {
        $issuer = TipsterDB::getSetting('site_name', 'Naval Stakes');
        return 'otpauth://totp/'.rawurlencode($issuer.':'.$account).'?secret='.$secret.'&issuer='.rawurlencode($issuer).'&algorithm=SHA1&digits=6&period=30';
    }

    /* ── Secret storage (encrypted with a key derived from config app_key) ── */
    private static function key(): string { return hash('sha256', 'tp-2fa|'.TipsterConfig::get('app_key', ''), true); }
    public static function seal(string $plain): string { $n = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES); return base64_encode($n.sodium_crypto_secretbox($plain, $n, self::key())); }
    public static function open(string $blob): ?string {
        $r = base64_decode($blob, true); if ($r === false || strlen($r) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) return null;
        $p = sodium_crypto_secretbox_open(substr($r, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), substr($r, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), self::key()); return $p === false ? null : $p;
    }
    private static function rhash(string $c): string { return hash_hmac('sha256', strtoupper(str_replace('-', '', trim($c))), self::key()); }
    private static function makeRecovery(): array { $codes = []; for ($i = 0; $i < 8; $i++) { $h = strtoupper(bin2hex(random_bytes(5))); $codes[] = substr($h, 0, 5).'-'.substr($h, 5); } return $codes; }

    public static function enabled(object $u): bool { return !empty($u->totp_enabled) && !empty($u->totp_secret); }

    /** Check a code OR recovery code for a user; consumes it. */
    public static function check(object $u, string $input): bool {
        $secret = self::open((string)$u->totp_secret); if ($secret === null) return false; $T = self::pfx().'users';
        if (preg_match('/^\s*\d{3}\s?\d{3}\s*$/', $input)) {
            $step = self::match($secret, $input, (int)$u->totp_last); if ($step === null) return false;
            TipsterDB::query("UPDATE `{$T}` SET totp_last=? WHERE id=? AND totp_last<?", [$step, $u->id, $step]); return true;
        }
        $list = json_decode((string)$u->totp_recovery, true) ?: []; $h = self::rhash($input);
        foreach ($list as $i => $x) if (hash_equals($x, $h)) { unset($list[$i]); TipsterDB::update($T, ['totp_recovery'=>json_encode(array_values($list))], ['id'=>$u->id]); TipsterDB::audit('2fa.recovery_used', "user #{$u->id}"); return true; }
        return false;
    }

    /* ── Setup from the app, which has no web session ─── */
    /** Keeps the new key, switched off, until a code from it proves the phone has it. */
    public static function start(object $u): array {
        $s = self::newSecret();
        TipsterDB::update(self::pfx().'users', ['totp_secret'=>self::seal($s), 'totp_enabled'=>0], ['id'=>$u->id]);
        return ['secret'=>trim(chunk_split($s, 4, ' ')), 'uri'=>self::uri($s, $u->email)];
    }
    /** Switches it on and returns the recovery codes, or null when the code is wrong. */
    public static function confirm(object $u, string $input): ?array {
        $secret = self::open((string)$u->totp_secret);
        if ($secret === null || self::match($secret, $input, 0) === null) return null;
        $codes = self::makeRecovery();
        TipsterDB::update(self::pfx().'users', ['totp_enabled'=>1, 'totp_last'=>intdiv(time(), 30), 'totp_recovery'=>json_encode(array_map([self::class,'rhash'], $codes))], ['id'=>$u->id]);
        TipsterDB::audit('2fa.enable', "user #{$u->id}");
        return $codes;
    }
    public static function turnOff(object $u): void {
        TipsterDB::update(self::pfx().'users', ['totp_secret'=>null, 'totp_enabled'=>0, 'totp_recovery'=>null], ['id'=>$u->id]);
        TipsterDB::audit('2fa.disable', "user #{$u->id}");
    }

    /* ── Login step 2 ────────────────────────────────── */
    public static function begin(object $user, bool $remember, string $next = ''): void { $_SESSION['tp_2fa'] = ['uid'=>(int)$user->id,'rem'=>$remember,'next'=>tp_safe_next($next,''),'exp'=>time() + self::PENDING_TTL]; }
    public static function ajaxLogin(): void {
        TipsterCSRF::verify(); $p = $_SESSION['tp_2fa'] ?? null;
        if (!is_array($p) || $p['exp'] < time()) { unset($_SESSION['tp_2fa']); tp_json(['success'=>false,'message'=>'Your sign-in expired. Enter your password again.','restart'=>true]); }
        $key = '2fa:'.$p['uid']; if (TipsterAuth::tooManyAttempts($key)) tp_json(['success'=>false,'message'=>'Too many wrong codes. Try again in 15 minutes.'], 429);
        $u = TipsterDB::row("SELECT * FROM `".self::pfx()."users` WHERE id=? AND status='active'", [$p['uid']]);
        if (!$u || !self::enabled($u) || !self::check($u, (string)tp_post('code'))) { TipsterAuth::recordAttempt($key); tp_json(['success'=>false,'message'=>'That code is not valid.']); }
        TipsterAuth::clearAttempts($key); unset($_SESSION['tp_2fa']);
        TipsterPinGate::loginJson($u, !empty($p['rem']), (string)($p['next'] ?? ''));
    }

    /* ── Self-service setup (security page) ──────────── */
    public static function ajax(array $p = []): void {
        TipsterCSRF::verify(); TipsterAuth::requireLogin(); $me = TipsterAuth::currentUser(); $a = $p['action'] ?? ''; $T = self::pfx().'users';
        $pwOk = fn() => is_string($_POST['password'] ?? null) && password_verify($_POST['password'], $me->password);
        switch ($a) {
            case 'begin':
                if (self::enabled($me)) tp_json(['success'=>false,'message'=>'Two-factor is already on.']);
                $s = self::newSecret(); $_SESSION['tp_2fa_setup'] = ['s'=>$s,'exp'=>time() + 900];
                tp_json(['success'=>true,'secret'=>trim(chunk_split($s, 4, ' ')),'uri'=>self::uri($s, $me->email)]);
            case 'enable':
                $st = $_SESSION['tp_2fa_setup'] ?? null; if (!is_array($st) || $st['exp'] < time()) tp_json(['success'=>false,'message'=>'Setup expired. Start again.']);
                if (self::match($st['s'], (string)tp_post('code'), 0) === null) tp_json(['success'=>false,'message'=>'That code does not match. Check the time on your phone and try again.']);
                $codes = self::makeRecovery(); TipsterDB::update($T, ['totp_secret'=>self::seal($st['s']),'totp_enabled'=>1,'totp_last'=>intdiv(time(), 30),'totp_recovery'=>json_encode(array_map([self::class,'rhash'], $codes))], ['id'=>$me->id]);
                unset($_SESSION['tp_2fa_setup']); TipsterDB::audit('2fa.enable', "user #{$me->id}"); tp_json(['success'=>true,'message'=>'Two-factor authentication is on.','recovery'=>$codes]);
            case 'disable':
                if (!self::enabled($me)) tp_json(['success'=>false,'message'=>'Two-factor is not on.']);
                if (TipsterDB::getSetting('require_2fa_staff', '0') === '1' && TipsterRoles::isRole((string)$me->role)) tp_json(['success'=>false,'message'=>'Your administrator requires two-factor for staff.']);
                if (!$pwOk() || !self::check($me, (string)tp_post('code'))) tp_json(['success'=>false,'message'=>'Password or code incorrect.']);
                TipsterDB::update($T, ['totp_secret'=>null,'totp_enabled'=>0,'totp_recovery'=>null], ['id'=>$me->id]); TipsterDB::audit('2fa.disable', "user #{$me->id}"); tp_json(['success'=>true,'message'=>'Two-factor is off.']);
            case 'recovery':
                if (!self::enabled($me) || !$pwOk() || !self::check($me, (string)tp_post('code'))) tp_json(['success'=>false,'message'=>'Password or code incorrect.']);
                $codes = self::makeRecovery(); TipsterDB::update($T, ['totp_recovery'=>json_encode(array_map([self::class,'rhash'], $codes))], ['id'=>$me->id]); TipsterDB::audit('2fa.recovery_regen', "user #{$me->id}");
                tp_json(['success'=>true,'message'=>'New recovery codes created. Old ones no longer work.','recovery'=>$codes]);
            case 'reset':   // an administrator clears a locked-out colleague
                TipsterAuth::requirePerm('roles'); $uid = (int)tp_post('user_id');
                if ($uid === (int)$me->id) tp_json(['success'=>false,'message'=>'Use the disable option for your own account.']);
                if (!$pwOk()) tp_json(['success'=>false,'message'=>'Enter your own password to confirm.']);
                TipsterDB::query("UPDATE `{$T}` SET totp_secret=NULL,totp_enabled=0,totp_recovery=NULL,auth_epoch=auth_epoch+1 WHERE id=?", [$uid]); TipsterDB::query("DELETE FROM `".self::pfx()."sessions` WHERE user_id=?", [$uid]);
                TipsterDB::audit('2fa.reset', "user #{$uid} by #{$me->id}"); tp_json(['success'=>true,'message'=>'Two-factor reset for that user. They are signed out everywhere.']);
            case 'policy':
                TipsterAuth::requirePerm('settings'); TipsterDB::setSetting('require_2fa_staff', tp_post('on') === '1' ? '1' : '0'); TipsterDB::audit('2fa.policy', tp_post('on')); tp_json(['success'=>true,'message'=>'Saved.']);
        }
        tp_json(['success'=>false,'message'=>'Unknown action.'], 404);
    }
    public static function page(): void {
        $me = TipsterAuth::currentUser(); $on = self::enabled($me); $left = $on ? count(json_decode((string)$me->totp_recovery, true) ?: []) : 0;
        $policy = TipsterDB::getSetting('require_2fa_staff', '0') === '1'; require TIPSTER_ROOT.'/templates/admin/security.php';
    }
    /** Staff must have 2FA when the policy is on. Called by the admin router. */
    public static function enforce(string $page = ''): void {
        $u = TipsterAuth::currentUser(); if (!$u || !TipsterRoles::isRole((string)$u->role) || TipsterDB::getSetting('require_2fa_staff', '0') !== '1' || self::enabled($u)) return;
        $uri = (string)($_SERVER['REQUEST_URI'] ?? ''); if ($page === 'security' || preg_match('#/admin/security(\?|$)#', $uri)) return;
        if (strpos($uri, '/api/') !== false) tp_json(['success'=>false,'message'=>'Two-factor authentication is required for staff. Set it up under Security.'], 403);
        tp_redirect(tp_url('admin/security?required=1'));
    }
}
