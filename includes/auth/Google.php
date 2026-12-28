<?php
if (!defined('TIPSTER_ROOT')) exit;

/**
 * "Continue with Google" — OAuth 2.0 authorization-code flow, done entirely on the server.
 *  - No Google JavaScript/CDN is loaded; the button is a normal link to /auth/google.
 *  - The site owner pastes a Client ID + Secret (Admin → Settings → Sign-in) created in Google Cloud Console.
 *  - A `state` value (single use, kept in the PHP session) protects against login-CSRF.
 *  - The Google account must have a VERIFIED email. An existing member with that email is linked to the Google account;
 *    otherwise a new member is created (random unusable password, username derived from the email).
 *  - Accounts with two-factor authentication still have to pass the 2FA step after Google confirms who they are.
 *
 * Optional config.php keys (used for local testing only): google_auth_url, google_token_url, google_userinfo_url.
 */
class TipsterGoogle {
    const AUTH_URL     = 'https://accounts.google.com/o/oauth2/v2/auth';
    const TOKEN_URL    = 'https://oauth2.googleapis.com/token';
    const USERINFO_URL = 'https://openidconnect.googleapis.com/v1/userinfo';

    private static function pfx(): string { return TipsterConfig::get('db_prefix','tp_'); }
    public static function clientId(): string     { return trim((string)TipsterDB::getSetting('google_client_id', '')); }
    private static function secret(): string      { return trim((string)TipsterDB::getSetting('google_client_secret', '')); }
    public static function enabled(): bool        { return TipsterDB::getSetting('google_enabled', '0') === '1' && self::clientId() !== '' && self::secret() !== ''; }
    public static function redirectUri(): string  { return tp_url('auth/google/callback'); }
    private static function url(string $k, string $d): string { return (string)TipsterConfig::get($k, $d); }

    private static function back(string $err = '', string $extra = ''): void {
        tp_redirect(tp_url('auth').'?tab=login'.($err !== '' ? '&err='.rawurlencode($err) : '').$extra);
    }

    /** GET /auth/google → send the visitor to Google. */
    public static function start(): void {
        if (!self::enabled()) self::back('google_off');
        $_SESSION['tp_gstate'] = bin2hex(random_bytes(24));
        $_SESSION['tp_gnext']  = tp_safe_next((string)tp_get('next',''), '');
        tp_redirect(self::url('google_auth_url', self::AUTH_URL).'?'.http_build_query([
            'client_id'=>self::clientId(), 'redirect_uri'=>self::redirectUri(), 'response_type'=>'code',
            'scope'=>'openid email profile', 'state'=>$_SESSION['tp_gstate'], 'prompt'=>'select_account',
        ]));
    }

    /** GET /auth/google/callback → verify, then sign in or sign up. */
    public static function callback(): void {
        if (!self::enabled()) self::back('google_off');
        $state = (string)($_SESSION['tp_gstate'] ?? ''); $next = (string)($_SESSION['tp_gnext'] ?? '');
        unset($_SESSION['tp_gstate'], $_SESSION['tp_gnext']);                                  // single use
        if (isset($_GET['error']))                                              self::back('google_cancelled');
        $given = is_string($_GET['state'] ?? null) ? $_GET['state'] : '';
        if ($state === '' || $given === '' || !hash_equals($state, $given))     self::back('google_state');
        $code = is_string($_GET['code'] ?? null) ? $_GET['code'] : '';
        if ($code === '')                                                       self::back('google_failed');
        if (TipsterAuth::tooManyAttempts('google'))                             self::back('google_throttled');

        $tok = self::http('POST', self::url('google_token_url', self::TOKEN_URL), [
            'code'=>$code, 'client_id'=>self::clientId(), 'client_secret'=>self::secret(),
            'redirect_uri'=>self::redirectUri(), 'grant_type'=>'authorization_code',
        ]);
        $access = is_array($tok) ? (string)($tok['access_token'] ?? '') : '';
        if ($access === '') { TipsterAuth::recordAttempt('google'); self::back('google_failed'); }
        $info = self::http('GET', self::url('google_userinfo_url', self::USERINFO_URL), null, $access);
        $sub = is_array($info) ? (string)($info['sub'] ?? '') : ''; $email = is_array($info) ? strtolower(trim((string)($info['email'] ?? ''))) : '';
        $verified = is_array($info) && (($info['email_verified'] ?? false) === true || ($info['email_verified'] ?? '') === 'true');
        if ($sub === '' || !preg_match('/^[A-Za-z0-9_-]{1,64}$/', $sub) || !filter_var($email, FILTER_VALIDATE_EMAIL)) self::back('google_failed');
        if (!$verified)                                                         self::back('google_unverified');

        $p = self::pfx();
        $user = TipsterDB::row("SELECT * FROM `{$p}users` WHERE google_id=?", [$sub]);
        if (!$user) {
            $user = TipsterDB::row("SELECT * FROM `{$p}users` WHERE email=?", [$email]);
            if ($user) {
                if ($user->status !== 'active') self::back('google_blocked');
                TipsterDB::update("{$p}users", ['google_id'=>$sub], ['id'=>$user->id]);          // link on first Google sign-in
                TipsterDB::audit('google.link', 'user '.$user->id);
            } else {
                $username = TipsterAuth::uniqueUsername($email);
                $uid = TipsterDB::insert("{$p}users", [
                    'name'=>$username,'username'=>$username,'email'=>$email,'phone'=>null,'google_id'=>$sub,
                    'password'=>password_hash(bin2hex(random_bytes(24)), PASSWORD_DEFAULT),        // unusable: they sign in with Google (or set one later via reset)
                    'role'=>'member','status'=>'active','wallet'=>0,'created_at'=>tp_now(),
                ]);
                $user = TipsterDB::row("SELECT * FROM `{$p}users` WHERE id=?", [$uid]);
                try { TipsterMailer::sendWelcome($uid); } catch (\Throwable $e) {}
                TipsterAccounts::newMember((int)$uid);
            }
        }
        if ($user->status !== 'active') self::back('google_blocked');

        if (TipsterTwoFactor::enabled($user)) {
            TipsterTwoFactor::begin($user, false, $next);
            self::back('', '&need2fa=1');
        }
        TipsterPinGate::loginRedirect($user, false, $next);
    }

    /** Minimal HTTPS JSON call. Returns decoded array or null. */
    private static function http(string $method, string $url, ?array $form, string $bearer = ''): ?array {
        if (!function_exists('curl_init')) return null;
        $ch = curl_init($url);
        $local = (bool)preg_match('#^https?://(localhost|127\.0\.0\.1)([:/]|$)#i', $url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER=>true, CURLOPT_TIMEOUT=>12, CURLOPT_CONNECTTIMEOUT=>6, CURLOPT_SSL_VERIFYPEER=>!$local,
            CURLOPT_HTTPHEADER=>array_merge(['Accept: application/json'], $bearer !== '' ? ['Authorization: Bearer '.$bearer] : []),
        ]);
        if ($method === 'POST') { curl_setopt($ch, CURLOPT_POST, true); curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query((array)$form)); }
        $raw = curl_exec($ch); curl_close($ch);
        $j = $raw === false ? null : json_decode((string)$raw, true);
        return is_array($j) ? $j : null;
    }
}
