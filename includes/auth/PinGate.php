<?php
if (!defined('TIPSTER_ROOT')) exit;

/**
 * Core enforcement bridge for the optional ZTL Account Security PIN module.
 * No PIN is required unless the module is enabled and the member has configured one.
 */
final class TipsterPinGate {
    private static function pfx(): string { return TipsterConfig::get('db_prefix','tp_'); }
    private static function table(): string { return self::pfx().'m_ztl_account_security_pin_pins'; }

    public static function moduleReady(): bool {
        try {
            $row = TipsterDB::row("SELECT status FROM `".self::pfx()."modules` WHERE slug='ztl-account-security-pin' LIMIT 1");
            if (!$row || $row->status !== 'enabled') return false;
            TipsterDB::val("SELECT COUNT(*) FROM `".self::table()."` LIMIT 1");
            return true;
        } catch (\Throwable $e) { return false; }
    }

    public static function hasPin(int $uid): bool {
        if ($uid < 1 || !self::moduleReady()) return false;
        try { return (bool)TipsterDB::val("SELECT COUNT(*) FROM `".self::table()."` WHERE user_id=?",[$uid]); }
        catch (\Throwable $e) { return false; }
    }

    /** Staff land on the dashboard, except when an assistant connection is waiting for their Allow. */
    private static function staffTarget(string $next, string $default): string {
        return strpos($next, '/mcp/authorize?') !== false ? tp_safe_next($next, $default) : $default;
    }

    /** Finish password/Google/2FA authentication, or hold it pending for PIN. */
    public static function loginJson(object $user, bool $remember = false, string $next = ''): void {
        if (self::hasPin((int)$user->id)) {
            $_SESSION['tp_pin_login'] = ['uid'=>(int)$user->id,'rem'=>$remember,'next'=>tp_safe_next($next,''),'exp'=>time()+300];
            unset($_SESSION['tp_uid'],$_SESSION['tp_role'],$_SESSION['tp_ep']);
            tp_json(['success'=>true,'need_pin'=>true,'message'=>'Enter your Security PIN to finish signing in.']);
        }
        session_regenerate_id(true);
        TipsterAuth::startSession($user, $remember ? 30 : 1);
        $default = TipsterRoles::isRole((string)$user->role) ? tp_url('admin') : tp_url('account');
        $redirect = TipsterRoles::isRole((string)$user->role) ? self::staffTarget($next,$default) : tp_safe_next($next,$default);
        tp_json(['success'=>true,'message'=>'Welcome back, '.explode(' ',$user->name)[0].'!','redirect'=>$redirect]);
    }

    public static function loginRedirect(object $user, bool $remember = false, string $next = ''): void {
        if (self::hasPin((int)$user->id)) {
            $_SESSION['tp_pin_login'] = ['uid'=>(int)$user->id,'rem'=>$remember,'next'=>tp_safe_next($next,''),'exp'=>time()+300];
            unset($_SESSION['tp_uid'],$_SESSION['tp_role'],$_SESSION['tp_ep']);
            tp_redirect(tp_url('auth?needpin=1'));
        }
        session_regenerate_id(true);
        TipsterAuth::startSession($user, $remember ? 30 : 1);
        $default = TipsterRoles::isRole((string)$user->role) ? tp_url('admin') : tp_url('account');
        tp_redirect(TipsterRoles::isRole((string)$user->role) ? self::staffTarget($next,$default) : ($next !== '' ? tp_safe_next($next,$default) : $default));
    }

    /** POST /api/auth/pin — verify pending login PIN or issue a one-use action grant. */
    public static function ajaxVerify(): void {
        TipsterCSRF::verify();
        if (!self::moduleReady()) tp_json(['success'=>false,'message'=>'Security PIN module is not active.'],503);
        $mode = (string)tp_post('mode','action');
        if ($mode === 'login') {
            $pending = $_SESSION['tp_pin_login'] ?? null;
            if (!is_array($pending) || (int)($pending['exp'] ?? 0) < time()) {
                unset($_SESSION['tp_pin_login']);
                tp_json(['success'=>false,'message'=>'Your sign-in verification expired. Please sign in again.','restart'=>true],401);
            }
            $uid = (int)$pending['uid'];
        } else {
            $u = TipsterAuth::currentUser();
            if (!$u) tp_json(['success'=>false,'message'=>'Please sign in again.'],401);
            $uid = (int)$u->id;
            $scope = preg_replace('/[^a-z0-9_:-]/i','',(string)tp_post('scope',''));
            if ($scope === '') tp_json(['success'=>false,'message'=>'Invalid security action.'],422);
        }
        $pin = (string)($_POST['pin'] ?? '');
        if (!preg_match('/^[0-9]{4,6}$/',$pin)) tp_json(['success'=>false,'message'=>'Enter your 4 to 6 digit Security PIN.'],422);
        $table = self::table();
        // An expired lock gives a fresh set of attempts.
        TipsterDB::query("UPDATE `{$table}` SET failed_attempts=0,locked_until=NULL WHERE user_id=? AND locked_until IS NOT NULL AND locked_until<=?",[$uid,tp_now()]);
        // Count the attempt BEFORE checking it, so many guesses sent at once cannot get past the limit.
        $taken = TipsterDB::query("UPDATE `{$table}` SET failed_attempts=failed_attempts+1 WHERE user_id=? AND locked_until IS NULL AND failed_attempts<5",[$uid])->rowCount();
        $row = TipsterDB::row("SELECT * FROM `{$table}` WHERE user_id=? LIMIT 1",[$uid]);
        if (!$row) tp_json(['success'=>false,'message'=>'No Security PIN is configured.'],404);
        $lock = static fn() => TipsterDB::query("UPDATE `{$table}` SET locked_until=? WHERE user_id=? AND locked_until IS NULL AND failed_attempts>=5",[date('Y-m-d H:i:s',time()+900),$uid]);
        if (!$taken) { $lock(); tp_json(['success'=>false,'message'=>'PIN verification is temporarily locked. Try again later.'],429); }
        if (!password_verify($pin,(string)$row->pin_hash)) {
            $lock();
            tp_json(['success'=>false,'message'=>(int)$row->failed_attempts>=5?'Too many incorrect attempts. Try again in 15 minutes.':'Incorrect Security PIN.'],403);
        }
        TipsterDB::query("UPDATE `{$table}` SET failed_attempts=0,locked_until=NULL,last_verified_at=? WHERE user_id=?",[tp_now(),$uid]);
        if ($mode === 'login') {
            $pending = $_SESSION['tp_pin_login']; unset($_SESSION['tp_pin_login']);
            $user = TipsterDB::row("SELECT * FROM `".self::pfx()."users` WHERE id=? AND status='active'",[$uid]);
            if (!$user) tp_json(['success'=>false,'message'=>'This account is not active. Please contact support.'],403);
            session_regenerate_id(true);
            TipsterAuth::startSession($user, !empty($pending['rem']) ? 30 : 1);
            $default = TipsterRoles::isRole((string)$user->role) ? tp_url('admin') : tp_url('account');
            $redirect = TipsterRoles::isRole((string)$user->role) ? self::staffTarget((string)($pending['next'] ?? ''),$default) : tp_safe_next((string)($pending['next'] ?? ''),$default);
            tp_json(['success'=>true,'message'=>'Security PIN verified. Welcome back!','redirect'=>$redirect]);
        }
        $_SESSION['tp_pin_grants'][$scope] = ['uid'=>$uid,'exp'=>time()+300,'nonce'=>bin2hex(random_bytes(16))];
        tp_json(['success'=>true,'message'=>'Security PIN verified.']);
    }

    /** Consume a short-lived, user- and action-bound PIN grant exactly once. */
    public static function consume(string $scope, int $uid): bool {
        $g = $_SESSION['tp_pin_grants'][$scope] ?? null;
        unset($_SESSION['tp_pin_grants'][$scope]);
        return is_array($g) && (int)($g['uid'] ?? 0)===$uid && (int)($g['exp'] ?? 0)>=time();
    }

    public static function actionRequired(int $uid): bool { return self::hasPin($uid); }
}
