<?php
if (!defined('TIPSTER_ROOT')) exit;

/**
 * JSON API for the Naval Stakes mobile app, under /api/app/v1.
 *
 * The app sends its sign-in token in the X-App-Token header. Cookies and the web
 * session are never used to identify a caller, so no CSRF token is needed here.
 * A VIP tip is sent to a non-member without teams, pick or odds.
 * See docs/APP-API.md.
 */
class TipsterAppApi {
    private const DAYS = 60;          // how far back the tip list goes
    private const LIMIT = 300;
    private const TOKEN_DAYS = 60;

    private static function pfx(): string { return TipsterConfig::get('db_prefix', 'tp_'); }

    /* ── Feed ─────────────────────────────────────────── */
    public static function feed(): void {
        $p = self::pfx();
        $user = self::user();
        $member = $user ? TipsterAccess::isVip((int)$user->id) : false;
        $since = date('Y-m-d 00:00:00', time() - self::DAYS * 86400);
        $rows = TipsterDB::rows("SELECT * FROM `{$p}tips` WHERE published_at>=? ORDER BY published_at DESC, id DESC LIMIT ".self::LIMIT, [$since]);
        $plans = [];
        foreach (TipsterAccess::plans() as $plan) $plans[] = ['id'=>$plan['id'], 'name'=>$plan['name'], 'price'=>$plan['price'], 'days'=>$plan['days']];
        tp_json([
            'success'  => true,
            'site'     => [
                'name'     => (string)TipsterDB::getSetting('site_name', 'Naval Stakes'),
                'currency' => TipsterAccess::currency(),
                'joinUrl'  => tp_url('pricing'),
            ],
            'plans'    => $plans,
            'pages'    => TipsterPages::links(),
            'canReset' => true,
            'ai'       => TipsterAi::ready(),
            'payments' => TipsterPayment::labels(),
            'member'   => $member,
            'user'     => $user ? self::publicUser($user) : null,
            'tips'     => self::tips($rows, $member),
            'vipRecord'=> self::vipRecord(),
        ]);
    }

    /**
     * Adds `post`, the slip a tip belongs to, grouped as TipsterTips::slips() groups them:
     * by booking code and posting day, else tips posted within 15 minutes of each other.
     * It is the newest tip's id. The booking code goes on each tip the viewer may see (tip()).
     */
    private static function tips(array $rows, bool $member): array {
        $posts = []; $loose = []; $out = [];
        foreach ($rows as $t) {                                  // newest first
            $kind = ($t->sport === 'basketball' ? 'b' : 'f').($t->access === 'vip' ? 'v' : 'f');
            $code = strtoupper(trim((string)$t->booking_code));
            if ($code !== '') $key = $kind.'|'.$code.'|'.substr((string)$t->published_at, 0, 10);
            else {
                $at = (int)strtotime((string)$t->published_at);
                if (!isset($loose[$kind]) || $loose[$kind][1] - $at > 900) $loose[$kind] = [(string)$t->id, $at];
                $loose[$kind][1] = $at;
                $key = $kind.'|'.$loose[$kind][0];
            }
            $posts[$key] ??= (string)$t->id;
            $out[] = self::tip($t, $member) + ['post' => $posts[$key]];
        }
        return $out;
    }

    /** Fields are listed one by one so a new database column is never exposed by accident. */
    private static function tip(object $t, bool $member): array {
        $out = [
            'id'        => (string)$t->id,
            'sport'     => $t->sport === 'basketball' ? 'basketball' : 'football',
            'league'    => (string)($t->league ?? ''),
            'kickoff'   => date('c', strtotime($t->kickoff ?: $t->published_at)),
            'published' => date('Y-m-d', strtotime($t->published_at)),
            'status'    => in_array($t->result, ['won', 'lost', 'void'], true) ? $t->result : 'pending',
            'vip'       => $t->access === 'vip',
        ];
        if ($out['vip'] && !$member) return $out + ['locked' => true];
        return $out + [
            'home'       => (string)$t->home,
            'away'       => (string)$t->away,
            'homeBadge'  => TipsterBadges::url((string)$t->sport, (string)$t->home),
            'awayBadge'  => TipsterBadges::url((string)$t->sport, (string)$t->away),
            'pick'       => (string)$t->tip_val,
            'odds'       => (float)$t->odds,
            'confidence' => $t->confidence === null ? null : (int)$t->confidence,
            'stake'      => ucfirst((string)($t->stake ?: 'medium')),
            'banker'     => (bool)$t->is_banker,
            'score'      => ($t->home_score === null || $t->away_score === null) ? null : [(int)$t->home_score, (int)$t->away_score],
            'code'       => trim((string)($t->booking_code ?? '')),
        ];
    }

    /** Public win and loss record of settled VIP tips. No picks are included. */
    private static function vipRecord(): array {
        $p = self::pfx();
        $since = date('Y-m-d 00:00:00', time() - 30 * 86400);
        $rows = TipsterDB::rows("SELECT result FROM `{$p}tips` WHERE access='vip' AND result IN ('won','lost') AND kickoff>=? ORDER BY kickoff DESC, id DESC LIMIT 500", [$since]);
        $won = count(array_filter($rows, static fn($r) => $r->result === 'won'));
        return ['won'=>$won, 'lost'=>count($rows) - $won, 'last'=>array_reverse(array_map(static fn($r) => $r->result, array_slice($rows, 0, 10)))];
    }

    /* ── Accounts ─────────────────────────────────────── */
    public static function register(): void {
        $in = self::input();
        $username = trim($in['username'] ?? '');
        $email    = strtolower(trim($in['email'] ?? ''));
        $pass     = $in['password'] ?? '';
        if ($e = TipsterAuth::validUsername($username)) self::fail($e);
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) self::fail('Invalid email address.');
        if (strlen($pass) < 8) self::fail('Password must be at least 8 characters.');
        if (TipsterAuth::tooManyAttempts('register:'.$email) || TipsterAuth::tooManyAttempts('app-register')) self::fail('Too many attempts. Please wait a few minutes.', 429);
        TipsterAuth::recordAttempt('app-register');
        $p = self::pfx();
        if (TipsterDB::val("SELECT COUNT(*) FROM `{$p}users` WHERE LOWER(username)=?", [strtolower($username)])) self::fail('That username is taken. Please choose another.');
        if (TipsterDB::val("SELECT COUNT(*) FROM `{$p}users` WHERE email=?", [$email])) { TipsterAuth::recordAttempt('register:'.$email); self::fail('This email is already registered.'); }
        $uid = TipsterDB::insert("{$p}users", [
            'name'=>$username, 'username'=>$username, 'email'=>$email, 'password'=>password_hash($pass, PASSWORD_DEFAULT),
            'role'=>'member', 'status'=>'active', 'wallet'=>0, 'created_at'=>tp_now(),
        ]);
        try { TipsterMailer::sendWelcome($uid); } catch (\Throwable $e) {}
        self::signedIn(TipsterDB::row("SELECT * FROM `{$p}users` WHERE id=?", [$uid]));
    }

    public static function login(): void {
        $in = self::input();
        $id = strtolower(trim($in['login'] ?? ''));
        $pass = $in['password'] ?? '';
        $key = 'login:'.$id;                                   // same throttle as the website
        if (TipsterAuth::tooManyAttempts($key)) self::fail('Too many failed attempts. Try again in 15 minutes.', 429);
        $p = self::pfx();
        $col = strpos($id, '@') !== false ? 'email' : 'username';
        $user = $id === '' ? null : TipsterDB::row("SELECT * FROM `{$p}users` WHERE LOWER(`{$col}`)=? AND status='active'", [$id]);
        $hash = $user ? $user->password : '$2y$10$usesomesillystringforsaltuQ5x6h5V1l0e3F4B8rUq0f0b1Zk9wGvK7y';
        if (!password_verify($pass, $hash) || !$user) { TipsterAuth::recordAttempt($key); self::fail('Incorrect username or password.', 401); }

        if (TipsterTwoFactor::enabled($user)) {
            $code = trim($in['code'] ?? '');
            if ($code === '') self::fail('Enter your authentication code.', 401, ['need_code'=>true]);
            if (!TipsterTwoFactor::check($user, $code)) { TipsterAuth::recordAttempt($key); self::fail('That code is not valid.', 401, ['need_code'=>true]); }
        }
        if (TipsterPinGate::hasPin((int)$user->id)) self::checkPin((int)$user->id, trim($in['pin'] ?? ''));
        TipsterAuth::clearAttempts($key);
        self::signedIn($user);
    }

    public static function logout(): void {
        $token = self::token();
        if ($token !== '') TipsterDB::delete(self::pfx().'sessions', ['token'=>self::hashToken($token)]);
        tp_json(['success'=>true]);
    }

    /**
     * App stores require that an account can be deleted from inside the app.
     * Personal details are removed; payment records stay for bookkeeping.
     */
    public static function deleteAccount(): void {
        $user = self::user();
        if (!$user) self::fail('Please sign in again.', 401);
        $in = self::input();
        $key = 'delete:'.$user->id;
        if (TipsterAuth::tooManyAttempts($key)) self::fail('Too many failed attempts. Try again in 15 minutes.', 429);
        if (!password_verify($in['password'] ?? '', $user->password)) { TipsterAuth::recordAttempt($key); self::fail('Incorrect password.', 403); }
        if ($user->role !== 'member') self::fail('Staff accounts can only be removed by the site administrator.', 403);
        if ((float)$user->wallet > 0) self::fail('Your wallet still holds money. Please contact support before deleting your account.', 409);
        $p = self::pfx();
        $id = (int)$user->id;
        TipsterDB::update("{$p}users", [
            'name'=>'Deleted member', 'username'=>null, 'email'=>"deleted-{$id}@invalid.invalid", 'phone'=>null, 'google_id'=>null,
            'password'=>password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT), 'status'=>'deleted', 'vip_expiry'=>null,
            'totp_secret'=>null, 'totp_enabled'=>0, 'totp_recovery'=>null, 'share_image'=>null, 'auth_epoch'=>(int)($user->auth_epoch ?? 0) + 1,
        ], ['id'=>$id]);
        TipsterDB::delete("{$p}sessions", ['user_id'=>$id]);
        TipsterAi::forget($id);
        TipsterSms::forget($id);
        TipsterPush::forget($id);
        TipsterBanger::revoke($id);
        TipsterDB::audit('app.account_deleted', "user #{$id}");
        tp_json(['success'=>true]);
    }

    /**
     * A link that opens the pricing page already signed in, so a member does not log in twice to pay.
     * It works once, for one minute. Staff get the plain page: an app sign-in lasts 60 days and must
     * not turn into a way into the dashboard.
     */
    public static function webLink(): void {
        $user = self::user();
        if (!$user) self::fail('Please sign in again.', 401);
        if (TipsterRoles::isRole((string)$user->role)) tp_json(['success'=>true, 'url'=>tp_url('pricing')]);
        if (TipsterAuth::tooManyAttempts('web-link:'.$user->id)) self::fail('Too many requests. Please wait a few minutes.', 429);
        TipsterAuth::recordAttempt('web-link:'.$user->id);
        $nonce = bin2hex(random_bytes(32));
        TipsterDB::insert(self::pfx().'sessions', [
            'user_id'=>$user->id, 'token'=>self::hashLink($nonce), 'ip'=>tp_client_ip(), 'ua'=>'Naval Stakes app link',
            'expires_at'=>date('Y-m-d H:i:s', time() + 60), 'created_at'=>tp_now(),
        ]);
        tp_json(['success'=>true, 'url'=>tp_url('app-login').'?t='.$nonce]);
    }

    /** The browser end of webLink(). It only ever leads to the pricing page. */
    public static function openWebLink(): void {
        header('Cache-Control: no-store');
        header('Referrer-Policy: no-referrer');
        $nonce = $_GET['t'] ?? '';
        $p = self::pfx();
        if (is_string($nonce) && preg_match('/^[a-f0-9]{64}$/', $nonce)) {
            $hash = self::hashLink($nonce);
            $row = TipsterDB::row("SELECT user_id FROM `{$p}sessions` WHERE token=? AND expires_at>?", [$hash, tp_now()]);
            // Whoever deletes the row uses the link; a second opening finds nothing.
            if ($row && TipsterDB::query("DELETE FROM `{$p}sessions` WHERE token=?", [$hash])->rowCount() === 1) {
                $user = TipsterDB::row("SELECT * FROM `{$p}users` WHERE id=? AND status='active'", [$row->user_id]);
                if ($user && !TipsterRoles::isRole((string)$user->role)) {
                    session_regenerate_id(true);
                    TipsterAuth::startSession($user);
                }
            }
        }
        tp_redirect(tp_url('pricing'));
    }

    /** A tipster's share picture, sent by the app as base64. It is checked and redrawn before it is kept. */
    public static function shareImage(): void {
        $user = self::user();
        if (!$user) self::fail('Please sign in again.', 401);
        if (!TipsterShare::eligible($user)) self::fail('Only tipster accounts can set a share image.', 403);
        if (stripos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') !== 0) self::fail('Send JSON.', 415);
        if (TipsterAuth::tooManyAttempts('share-image:'.$user->id)) self::fail('Too many uploads. Please wait a few minutes.', 429);
        TipsterAuth::recordAttempt('share-image:'.$user->id);
        $data = json_decode((string)file_get_contents('php://input', false, null, 0, 6000000), true);
        $bytes = is_array($data) && is_string($data['image'] ?? null) ? base64_decode($data['image'], true) : false;
        if ($bytes === false || $bytes === '') self::fail('That image is too large or could not be read.');
        $tmp = tempnam(sys_get_temp_dir(), 'ns');
        if ($tmp === false || file_put_contents($tmp, $bytes) === false) self::fail('The image could not be saved.', 500);
        try { $r = TipsterShare::process((int)$user->id, $tmp, 'image'); } finally { @unlink($tmp); }
        tp_json($r);
    }

    /** Two-factor on or off from the app. The password is asked for, so a borrowed phone cannot change it. */
    public static function twoFactor(): void {
        $user = self::user();
        if (!$user) self::fail('Please sign in again.', 401);
        $in = self::input();
        $action = $in['action'] ?? '';
        $key = '2fa-set:'.$user->id;
        if (TipsterAuth::tooManyAttempts($key)) self::fail('Too many failed attempts. Try again in 15 minutes.', 429);
        if ($action === 'confirm') {
            if (TipsterTwoFactor::enabled($user)) self::fail('Two-factor is already on.', 409);
            $codes = TipsterTwoFactor::confirm($user, $in['code'] ?? '');
            if ($codes === null) { TipsterAuth::recordAttempt($key); self::fail('That code does not match. Check the time on your phone and try again.'); }
            tp_json(['success'=>true, 'recovery'=>$codes]);
        }
        if (!password_verify($in['password'] ?? '', $user->password)) { TipsterAuth::recordAttempt($key); self::fail('Incorrect password.', 403); }
        if ($action === 'begin') {
            if (TipsterTwoFactor::enabled($user)) self::fail('Two-factor is already on.', 409);
            tp_json(['success'=>true] + TipsterTwoFactor::start($user));
        }
        if ($action === 'disable') {
            if (!TipsterTwoFactor::enabled($user)) self::fail('Two-factor is not on.', 409);
            if (TipsterDB::getSetting('require_2fa_staff', '0') === '1' && TipsterRoles::isRole((string)$user->role)) self::fail('Your administrator requires two-factor for staff.', 403);
            if (!TipsterTwoFactor::check($user, $in['code'] ?? '')) { TipsterAuth::recordAttempt($key); self::fail('That code is not valid.'); }
            TipsterTwoFactor::turnOff($user);
            tp_json(['success'=>true]);
        }
        self::fail('Unknown action.', 404);
    }

    /* ── Tokens ───────────────────────────────────────── */
    private static function signedIn(object $user): void {
        $token = bin2hex(random_bytes(32));
        TipsterDB::insert(self::pfx().'sessions', [
            'user_id'=>$user->id, 'token'=>self::hashToken($token), 'ip'=>tp_client_ip(), 'ua'=>'Naval Stakes app',
            'expires_at'=>date('Y-m-d H:i:s', time() + self::TOKEN_DAYS * 86400), 'created_at'=>tp_now(),
        ]);
        tp_json(['success'=>true, 'token'=>$token, 'user'=>self::publicUser($user)]);
    }

    /** Keyed hash, so an app token can never be replayed as the website's "remember me" cookie. */
    private static function hashToken(string $token): string { return hash_hmac('sha256', $token, 'tipster-app-token'); }

    private static function hashLink(string $nonce): string { return hash_hmac('sha256', $nonce, 'tipster-web-link'); }

    private static function token(): string {
        $t = $_SERVER['HTTP_X_APP_TOKEN'] ?? '';
        return is_string($t) && preg_match('/^[a-f0-9]{64}$/', $t) ? $t : '';
    }

    public static function currentUser(): ?object { return self::user(); }

    private static function user(): ?object {
        $token = self::token();
        if ($token === '') return null;
        $p = self::pfx();
        $user = TipsterDB::row(
            "SELECT u.* FROM `{$p}sessions` s JOIN `{$p}users` u ON u.id=s.user_id WHERE s.token=? AND s.expires_at>? AND u.status='active'",
            [self::hashToken($token), tp_now()]
        );
        return $user ?: null;
    }

    private static function publicUser(object $u): array {
        $vip = !empty($u->vip_expiry) && strtotime($u->vip_expiry) > time();
        return [
            'username' => (string)($u->username ?: $u->name),
            'email'    => (string)$u->email,
            'wallet'   => (float)$u->wallet,
            'vipEnd'   => $vip ? date('c', strtotime($u->vip_expiry)) : null,
            'number'   => (int)$u->id,
            'twoFactor'=> TipsterTwoFactor::enabled($u),
            'since'    => date('c', strtotime($u->created_at)),
            'tipster'  => TipsterShare::eligible($u),
            'shareImage' => TipsterShare::imageUrl($u),
            'profileUrl' => TipsterShare::eligible($u) ? TipsterShare::profileUrl((int)$u->id) : null,
        ];
    }

    /* ── Security PIN (optional module) ───────────────── */
    private static function checkPin(int $uid, string $pin): void {
        if ($pin === '') self::fail('Enter your Security PIN.', 401, ['need_pin'=>true]);
        $table = self::pfx().'m_ztl_account_security_pin_pins';
        TipsterDB::query("UPDATE `{$table}` SET failed_attempts=0,locked_until=NULL WHERE user_id=? AND locked_until IS NOT NULL AND locked_until<=?", [$uid, tp_now()]);
        // Counted before it is checked, so many guesses at once cannot get past the limit.
        $taken = TipsterDB::query("UPDATE `{$table}` SET failed_attempts=failed_attempts+1 WHERE user_id=? AND locked_until IS NULL AND failed_attempts<5", [$uid])->rowCount();
        $row = TipsterDB::row("SELECT * FROM `{$table}` WHERE user_id=? LIMIT 1", [$uid]);
        $lock = static fn() => TipsterDB::query("UPDATE `{$table}` SET locked_until=? WHERE user_id=? AND locked_until IS NULL AND failed_attempts>=5", [date('Y-m-d H:i:s', time() + 900), $uid]);
        if (!$taken || !$row) { $lock(); self::fail('PIN verification is temporarily locked. Try again later.', 429); }
        if (!password_verify($pin, (string)$row->pin_hash)) { $lock(); self::fail('Incorrect Security PIN.', 403, ['need_pin'=>true]); }
        TipsterDB::query("UPDATE `{$table}` SET failed_attempts=0,locked_until=NULL WHERE user_id=?", [$uid]);
    }

    /* ── Helpers ──────────────────────────────────────── */
    private static function input(): array {
        if (stripos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') !== 0) self::fail('Send JSON.', 415);
        $data = json_decode((string)file_get_contents('php://input', false, null, 0, 10000), true);
        if (!is_array($data)) self::fail('Send JSON.', 400);
        return array_filter($data, 'is_string');
    }

    private static function fail(string $message, int $code = 422, array $extra = []): void {
        tp_json(['success'=>false, 'message'=>$message] + $extra, $code);
    }
}
