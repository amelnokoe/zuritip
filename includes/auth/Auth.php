<?php
if (!defined('TIPSTER_ROOT')) exit;

class TipsterAuth {
    const MAX_FAILS = 6;      // per IP+email within WINDOW
    const WINDOW    = 900;    // seconds

    private static function pfx(): string { return TipsterConfig::get('db_prefix','tp_'); }

    /* ── Usernames ────────────────────────────────────── */
    const RESERVED = ['admin','administrator','root','support','help','staff','system','zynkara','tipster','tipsterpro','zuritip','zuri','moderator','owner','null','undefined','api','www'];
    public static function validUsername(string $u): ?string {
        if (!preg_match('/^[A-Za-z][A-Za-z0-9_.]{2,23}$/', $u)) return 'Username must be 3–24 characters, start with a letter, and use only letters, numbers, "_" or ".".';
        if (in_array(strtolower($u), self::RESERVED, true))     return 'That username is reserved. Please choose another.';
        return null;
    }
    /** A free username derived from any string (used for Google sign-up). */
    public static function uniqueUsername(string $seed): string {
        $p = self::pfx();
        $base = preg_replace('/[^A-Za-z0-9_.]/', '', explode('@', $seed)[0]); $base = substr(ltrim($base, '0123456789_.'), 0, 18);
        if (strlen($base) < 3 || in_array(strtolower($base), self::RESERVED, true)) $base = 'user'.$base;
        $cand = $base;
        for ($n = 0; $n < 30; $n++) {
            if (!TipsterDB::val("SELECT COUNT(*) FROM `{$p}users` WHERE LOWER(username)=?", [strtolower($cand)])) return $cand;
            $cand = $base.random_int(10, 99999);
        }
        return $base.bin2hex(random_bytes(4));
    }

    /* ── Register ─────────────────────────────────────── */
    public static function ajaxRegister(): void {
        TipsterCSRF::verify();
        $username = trim(tp_post('username'));
        $email   = strtolower(trim(tp_post('email')));
        $phone   = tp_post('phone');
        $optin   = tp_post('sms_optin') === '1' ? 1 : 0;
        $pass    = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
        $confirm = is_string($_POST['confirm']  ?? null) ? $_POST['confirm']  : null;   // optional: the new form has a single password field

        if ($e = self::validUsername($username))        tp_json(['success'=>false,'message'=>$e]);
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) tp_json(['success'=>false,'message'=>'Invalid email address.']);
        if (strlen($pass) < 8)                          tp_json(['success'=>false,'message'=>'Password must be at least 8 characters.']);
        if ($confirm !== null && $pass !== $confirm)    tp_json(['success'=>false,'message'=>'Passwords do not match.']);
        if ($phone !== '' || TipsterSms::phoneRequired()) {
            $phone = TipsterSms::phone($phone);
            if ($phone === '') tp_json(['success'=>false,'message'=>'Enter a valid phone number, for example 0241234567.']);
        }
        if (self::tooManyAttempts('register:'.$email)) tp_json(['success'=>false,'message'=>'Too many attempts. Please wait a few minutes.'], 429);

        $p = self::pfx();
        if (TipsterDB::val("SELECT COUNT(*) FROM `{$p}users` WHERE LOWER(username)=?",[strtolower($username)])) {
            self::recordAttempt('register:'.$email);
            tp_json(['success'=>false,'message'=>'That username is taken. Please choose another.']);
        }
        if (TipsterDB::val("SELECT COUNT(*) FROM `{$p}users` WHERE email=?",[$email])) {
            self::recordAttempt('register:'.$email);
            tp_json(['success'=>false,'message'=>'This email is already registered.']);
        }
        $uid = TipsterDB::insert("{$p}users", [
            'name'=>$username,'username'=>$username,'email'=>$email,'phone'=>$phone !== '' ? $phone : null,'password'=>password_hash($pass, PASSWORD_DEFAULT),
            'role'=>'member','status'=>'active','wallet'=>0,'created_at'=>tp_now(),
        ]);
        TipsterSms::migrate();
        TipsterDB::update("{$p}users", ['sms_optin'=>$phone !== '' ? $optin : 0], ['id'=>$uid]);
        $user = TipsterDB::row("SELECT * FROM `{$p}users` WHERE id=?",[$uid]);
        session_regenerate_id(true);
        self::startSession($user);
        try { TipsterMailer::sendWelcome($uid); } catch (\Throwable $e) {}
        tp_json(['success'=>true,'message'=>'Account created! Welcome.','redirect'=>tp_url('account?welcome=1')]);
    }

    /* ── Login (username OR email) ────────────────────── */
    public static function ajaxLogin(): void {
        TipsterCSRF::verify();
        $id       = trim(tp_post('login') ?: tp_post('username') ?: tp_post('email'));   // "email" kept for older clients
        $id       = strtolower($id);
        $pass     = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
        $remember = !empty($_POST['remember']);
        $key      = 'login:'.$id;

        if (self::tooManyAttempts($key)) tp_json(['success'=>false,'message'=>'Too many failed attempts. Try again in 15 minutes.'], 429);

        $p    = self::pfx();
        $col  = strpos($id, '@') !== false ? 'email' : 'username';
        $user = $id === '' ? null : TipsterDB::row("SELECT * FROM `{$p}users` WHERE LOWER(`{$col}`)=? AND status='active'",[$id]);
        // Always run a hash check so response time does not reveal whether the account exists.
        $hash = $user ? $user->password : '$2y$10$usesomesillystringforsaltuQ5x6h5V1l0e3F4B8rUq0f0b1Zk9wGvK7y';
        if (!password_verify($pass, $hash) || !$user) {
            self::recordAttempt($key);
            tp_json(['success'=>false,'message'=>'Incorrect username or password.']);
        }
        if (password_needs_rehash($user->password, PASSWORD_DEFAULT)) {
            TipsterDB::update("{$p}users", ['password'=>password_hash($pass, PASSWORD_DEFAULT)], ['id'=>$user->id]);
        }
        self::clearAttempts($key);
        if (TipsterTwoFactor::enabled($user)) { TipsterTwoFactor::begin($user, $remember, tp_post('next')); tp_json(['success'=>true,'need_2fa'=>true,'message'=>'Enter your authentication code.']); }
        TipsterPinGate::loginJson($user, $remember, tp_post('next'));
    }
    public static function ajaxLogout(): void {
        TipsterCSRF::verify();
        self::destroy();
        tp_json(['success'=>true,'redirect'=>tp_url('auth')]);
    }

    /* ── Brute-force throttling (DB backed, works on shared hosting) ── */
    private static function attemptKey(string $k): string { return substr($k.'|'.tp_client_ip(), 0, 255); }
    public static function tooManyAttempts(string $k): bool {
        try {
            $p = self::pfx();
            $since = date('Y-m-d H:i:s', time() - self::WINDOW);
            return (int)TipsterDB::val("SELECT COUNT(*) FROM `{$p}login_attempts` WHERE email=? AND created_at>?", [self::attemptKey($k), $since]) >= self::MAX_FAILS;
        } catch (\Throwable $e) { return false; }
    }
    public static function recordAttempt(string $k): void {
        try { TipsterDB::insert(self::pfx().'login_attempts', ['ip'=>tp_client_ip(),'email'=>self::attemptKey($k),'created_at'=>tp_now()]); } catch (\Throwable $e) {}
    }
    public static function clearAttempts(string $k): void {
        try { TipsterDB::delete(self::pfx().'login_attempts', ['email'=>self::attemptKey($k)]); } catch (\Throwable $e) {}
    }

    /* ── Sessions ─────────────────────────────────────── */
    public static function startSession(object $user, int $days = 1): void {
        $token   = bin2hex(random_bytes(32));
        $expires = date('Y-m-d H:i:s', time() + $days * 86400);
        TipsterDB::insert(self::pfx().'sessions', [
            'user_id'=>$user->id, 'token'=>hash('sha256',$token),         // only the hash is stored
            'ip'=>tp_client_ip(), 'ua'=>substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 255),
            'expires_at'=>$expires, 'created_at'=>tp_now(),
        ]);
        if ($days > 1) {   // persistent "remember me" cookie only when asked
            setcookie('tp_sess', $token, ['expires'=>time()+$days*86400,'path'=>TIPSTER_BASE ?: '/','secure'=>TIPSTER_HTTPS,'httponly'=>true,'samesite'=>'Lax']);
        }
        $_SESSION['tp_uid']  = (int)$user->id;
        $_SESSION['tp_role'] = $user->role;
        $_SESSION['tp_ep']   = (int)($user->auth_epoch ?? 0);
    }

    public static function destroy(): void {
        $token = $_COOKIE['tp_sess'] ?? '';
        if ($token) {
            try { TipsterDB::delete(self::pfx().'sessions', ['token'=>hash('sha256',(string)$token)]); } catch (\Throwable $e) {}
            setcookie('tp_sess', '', ['expires'=>time()-3600,'path'=>TIPSTER_BASE ?: '/']);
        }
        $_SESSION = [];
        if (session_status() === PHP_SESSION_ACTIVE) session_destroy();
    }

    public static function currentUser(): ?object {
        static $user = false;
        if ($user !== false) return $user;
        $p = self::pfx();
        try {
            if (!empty($_SESSION['tp_uid'])) {
                $user = TipsterDB::row("SELECT * FROM `{$p}users` WHERE id=? AND status='active'",[$_SESSION['tp_uid']]);
                if ($user && (int)($user->auth_epoch ?? 0) !== (int)($_SESSION['tp_ep'] ?? 0)) { unset($_SESSION['tp_uid'], $_SESSION['tp_role'], $_SESSION['tp_ep']); $user = false; }   // signed out remotely (2FA reset)
                if ($user) return $user;
            }
            $token = $_COOKIE['tp_sess'] ?? '';
            if (is_string($token) && $token !== '') {
                $sess = TipsterDB::row("SELECT * FROM `{$p}sessions` WHERE token=? AND expires_at > NOW()",[hash('sha256',$token)]);
                if ($sess) {
                    $user = TipsterDB::row("SELECT * FROM `{$p}users` WHERE id=? AND status='active'",[$sess->user_id]);
                    if ($user) {
                        // A remembered browser session must not bypass a configured Security PIN.
                        if (TipsterPinGate::hasPin((int)$user->id)) {
                            $_SESSION['tp_pin_login'] = ['uid'=>(int)$user->id,'rem'=>true,'next'=>'','exp'=>time()+300];
                            return $user = null;
                        }
                        $_SESSION['tp_uid'] = (int)$user->id; $_SESSION['tp_role'] = $user->role; $_SESSION['tp_ep'] = (int)($user->auth_epoch ?? 0); return $user;
                    }
                }
            }
        } catch (\Throwable $e) {}
        return $user = null;
    }

    public static function isLoggedIn(): bool { return (bool)self::currentUser(); }
    public static function isAdmin(): bool { $u = self::currentUser(); return $u && $u->role === 'admin'; }
    /** Any staff role (admin, manager, tipster, editor, finance, agent). */
    public static function isStaff(): bool { $u = self::currentUser(); return $u && TipsterRoles::isRole((string)$u->role); }
    public static function can(string $perm): bool { $u = self::currentUser(); return $u && TipsterRoles::can((string)$u->role, $perm); }
    public static function requireStaff(): void {
        if (self::isStaff()) { TipsterTwoFactor::enforce(); return; }
        if (self::wantsJson()) tp_json(['success'=>false,'message'=>'Staff access required.'], 403);
        tp_redirect(self::isLoggedIn() ? tp_url() : tp_url('auth?tab=login&next='.urlencode($_SERVER['REQUEST_URI'] ?? '')));
    }
    public static function requirePerm(string $perm): void {
        if (self::can($perm)) { TipsterTwoFactor::enforce(); return; }
        if (self::wantsJson()) tp_json(['success'=>false,'message'=>'You do not have permission to do that.'], 403);
        if (self::isStaff()) { http_response_code(403); tp_redirect(tp_url('admin?denied=1')); }
        self::requireStaff();
    }

    private static function wantsJson(): bool {
        return strpos($_SERVER['REQUEST_URI'] ?? '', '/api/') !== false
            || stripos($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json') !== false;
    }
    public static function requireLogin(): void {
        if (self::isLoggedIn()) return;
        if (self::wantsJson()) tp_json(['success'=>false,'message'=>'Please log in.'], 401);
        if (!empty($_SESSION['tp_pin_login'])) tp_redirect(tp_url('auth?needpin=1'));
        tp_redirect(tp_url('auth?next='.urlencode($_SERVER['REQUEST_URI'] ?? '')));
    }
    public static function requireAdmin(): void {
        if (self::isAdmin()) return;
        if (self::wantsJson()) tp_json(['success'=>false,'message'=>'Admin access required.'], 403);
        tp_redirect(self::isLoggedIn() ? tp_url() : tp_url('auth?tab=login&next='.urlencode($_SERVER['REQUEST_URI'] ?? '')));
    }
}
