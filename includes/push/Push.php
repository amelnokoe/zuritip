<?php
if (!defined('TIPSTER_ROOT')) exit;

/**
 * Tells VIP members about a newly published VIP prediction: a browser notification, and a text
 * message when the owner has switched that on. Runs after the publish request has been answered.
 *
 * Notifications carry no content: the service worker shows a fixed line, so no pick or booking code
 * ever leaves the site, and nothing needs encrypting. Requests are signed with our own key (VAPID).
 */
class TipsterPush {
    /** Browser push services. An address anywhere else is refused, so the server cannot be aimed at other sites. */
    const HOSTS = ['fcm.googleapis.com', 'push.services.mozilla.com', 'push.apple.com', 'notify.windows.com'];
    const DEVICES = 10;

    private static array $posted = [];

    private static function p(): string { return TipsterConfig::get('db_prefix', 'tp_'); }

    public static function migrate(): void {
        static $done = false;
        if ($done) return;
        if (TipsterDB::getSetting('push_db_version', '') !== '1') {
            $p = self::p();
            TipsterDB::query("CREATE TABLE IF NOT EXISTS `{$p}push_subs` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT, `user_id` bigint(20) NOT NULL, `endpoint` text NOT NULL, `hash` char(64) NOT NULL, `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`), UNIQUE KEY `hash` (`hash`), KEY `user_id` (`user_id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
            TipsterDB::query("CREATE TABLE IF NOT EXISTS `{$p}push_sent` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT, `code` varchar(60) NOT NULL, `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`), KEY `code` (`code`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
            TipsterDB::setSetting('push_db_version', '1');
        }
        $done = true;
    }

    public static function enabled(): bool { return (bool)(int)TipsterDB::getSetting('push_enabled', 1); }
    /** Whether members without VIP may hear about wins too. */
    public static function freeWins(): bool { return (bool)(int)TipsterDB::getSetting('push_win_free', 1); }

    /* ── The words ────────────────────────────────────── */
    /** Pushes arrive empty; the service worker asks here what to show. Public, so it never holds a pick. */
    private static function say(string $title, string $body, string $path): void {
        TipsterDB::setSetting('push_latest', json_encode(['title'=>$title, 'body'=>$body, 'url'=>tp_url($path), 'tag'=>$path === '' ? 'vip-won' : 'vip-new']));
    }
    public static function latest(): void {
        header('Cache-Control: no-store');
        tp_json((array)json_decode((string)TipsterDB::getSetting('push_latest', ''), true));
    }
    public static function finishResponse(): void {
        ignore_user_abort(true);
        @set_time_limit(300);
        if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
        elseif (function_exists('litespeed_finish_request')) litespeed_finish_request();
    }

    /** A VIP slip won: VIP members, and free members too unless switched off. */
    public static function winner(string $title, string $body): void {
        if (!self::enabled()) return;
        self::migrate(); $p = self::p();
        self::say($title, $body, '');
        self::finishResponse();
        self::send(self::freeWins()
            ? TipsterDB::rows("SELECT s.* FROM `{$p}push_subs` s JOIN `{$p}users` u ON u.id=s.user_id WHERE u.status='active'")
            : self::vipDevices());
    }

    /* ── Our signing key ──────────────────────────────── */
    private static function b64(string $s): string { return rtrim(strtr(base64_encode($s), '+/', '-_'), '='); }

    /** The public half, which browsers ask for when they subscribe. Made on first use. */
    public static function publicKey(): string {
        $public = (string)TipsterDB::getSetting('push_public', '');
        if ($public !== '') return $public;
        $key = openssl_pkey_new(['curve_name'=>'prime256v1', 'private_key_type'=>OPENSSL_KEYTYPE_EC, 'private_key_bits'=>2048]);
        if (!$key || !openssl_pkey_export($key, $pem)) return '';
        $ec = openssl_pkey_get_details($key)['ec'];
        $public = self::b64("\x04".str_pad($ec['x'], 32, "\0", STR_PAD_LEFT).str_pad($ec['y'], 32, "\0", STR_PAD_LEFT));
        TipsterDB::setSetting('push_private', $pem);
        TipsterDB::setSetting('push_public', $public);
        return $public;
    }

    /** The signed header one push service accepts for the next 12 hours. */
    private static function authorization(string $endpoint): string {
        $u = parse_url($endpoint);
        $aud = $u['scheme'].'://'.$u['host'].(isset($u['port']) ? ':'.$u['port'] : '');
        $public = self::publicKey();
        $input = self::b64(json_encode(['typ'=>'JWT', 'alg'=>'ES256'])).'.'.self::b64(json_encode(
            ['aud'=>$aud, 'exp'=>time() + 43200, 'sub'=>'https://'.preg_replace('#^https?://#', '', rtrim(tp_url(''), '/'))], JSON_UNESCAPED_SLASHES));
        if (!openssl_sign($input, $der, (string)TipsterDB::getSetting('push_private', ''), OPENSSL_ALGO_SHA256)) return '';
        // openssl gives the signature in DER; the token wants the two numbers side by side, 32 bytes each.
        $raw = ''; $at = 2;
        for ($i = 0; $i < 2; $i++) {
            $len = ord($der[$at + 1]);
            $raw .= str_pad(ltrim(substr($der, $at + 2, $len), "\0"), 32, "\0", STR_PAD_LEFT);
            $at += 2 + $len;
        }
        return 'vapid t='.$input.'.'.self::b64($raw).', k='.$public;
    }

    /* ── Members' devices ─────────────────────────────── */
    public static function allowed(string $endpoint): bool {
        if (strlen($endpoint) > 1000 || preg_match('/[\s\x00-\x1f]/', $endpoint)) return false;
        $test = (string)TipsterConfig::get('push_test_origin', '');   // local testing only, set in config.php
        if ($test !== '' && strpos($endpoint, $test.'/') === 0) return true;
        $u = parse_url($endpoint);
        if (!$u || ($u['scheme'] ?? '') !== 'https' || isset($u['port']) || isset($u['user'])) return false;
        $host = strtolower($u['host'] ?? '');
        foreach (self::HOSTS as $h) if ($host === $h || str_ends_with($host, '.'.$h)) return true;
        return false;
    }

    public static function ajax(): void {
        TipsterCSRF::verify();
        $user = TipsterAuth::currentUser();
        if (!$user) tp_json(['success'=>false, 'message'=>'Please log in.']);
        self::migrate(); $p = self::p();
        $endpoint = (isset($_POST['endpoint']) && is_string($_POST['endpoint'])) ? $_POST['endpoint'] : '';
        if (!self::allowed($endpoint)) tp_json(['success'=>false, 'message'=>'This browser\'s notification service is not supported.']);
        $hash = hash('sha256', $endpoint);
        if (tp_post('off') === '1') {
            TipsterDB::query("DELETE FROM `{$p}push_subs` WHERE hash=? AND user_id=?", [$hash, $user->id]);
            tp_json(['success'=>true, 'message'=>'Notifications are off on this device.']);
        }
        TipsterDB::query("INSERT INTO `{$p}push_subs` (user_id,endpoint,hash,created_at) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE user_id=VALUES(user_id)",
            [$user->id, $endpoint, $hash, tp_now()]);
        $old = TipsterDB::rows("SELECT id FROM `{$p}push_subs` WHERE user_id=? ORDER BY id DESC LIMIT 100 OFFSET ".self::DEVICES, [$user->id]);
        foreach ($old as $row) TipsterDB::query("DELETE FROM `{$p}push_subs` WHERE id=?", [$row->id]);
        tp_json(['success'=>true, 'message'=>'Notifications are on for this device.']);
    }

    public static function forget(int $uid): void {
        self::migrate();
        TipsterDB::query("DELETE FROM `".self::p()."push_subs` WHERE user_id=?", [$uid]);
    }

    /* ── Sending ──────────────────────────────────────── */

    /** Wakes each device. Addresses the push service says are gone are forgotten. @return array{sent:int,failed:int} */
    public static function send(array $subs): array {
        $sent = 0; $failed = 0; $auth = [];
        foreach (array_chunk($subs, 25) as $batch) {
            $multi = curl_multi_init(); $open = [];
            foreach ($batch as $s) {
                if (!self::allowed($s->endpoint)) continue;
                $origin = (parse_url($s->endpoint, PHP_URL_HOST) ?: '').':'.(parse_url($s->endpoint, PHP_URL_PORT) ?: '');
                $auth[$origin] ??= self::authorization($s->endpoint);
                $c = curl_init($s->endpoint);
                curl_setopt_array($c, [CURLOPT_POST=>true, CURLOPT_POSTFIELDS=>'', CURLOPT_RETURNTRANSFER=>true, CURLOPT_CONNECTTIMEOUT=>5, CURLOPT_TIMEOUT=>10,
                    CURLOPT_HTTPHEADER=>['Authorization: '.$auth[$origin], 'TTL: 43200', 'Urgency: high', 'Content-Length: 0']]);
                curl_multi_add_handle($multi, $c); $open[] = [$c, $s];
            }
            do { $status = curl_multi_exec($multi, $running); if ($running) curl_multi_select($multi, 1.0); } while ($running && $status === CURLM_OK);
            foreach ($open as [$c, $s]) {
                $code = (int)curl_getinfo($c, CURLINFO_HTTP_CODE);
                if ($code >= 200 && $code < 300) $sent++;
                else {
                    $failed++;
                    if ($code === 404 || $code === 410) TipsterDB::query("DELETE FROM `".self::p()."push_subs` WHERE id=?", [$s->id]);
                    else error_log('[push] '.parse_url($s->endpoint, PHP_URL_HOST).' answered '.$code);
                }
                curl_multi_remove_handle($multi, $c); curl_close($c);
            }
            curl_multi_close($multi);
        }
        return ['sent'=>$sent, 'failed'=>$failed];
    }

    /** Devices of members whose VIP is active now, plus the owner's. */
    private static function vipDevices(): array {
        $p = self::p();
        return TipsterDB::rows("SELECT s.* FROM `{$p}push_subs` s JOIN `{$p}users` u ON u.id=s.user_id WHERE u.status='active' AND (u.role='admin' OR u.vip_expiry>?)", [tp_now()]);
    }

    /** Wakes chosen members' devices; $vipsToo adds everyone whose VIP is active. */
    public static function notifyMembers(string $title, string $body, string $path, array $ids, bool $vipsToo): void {
        if (!self::enabled()) return;
        self::migrate(); $p = self::p();
        $subs = [];
        if ($vipsToo) foreach (self::vipDevices() as $s) $subs[$s->id] = $s;
        if ($ids) foreach (TipsterDB::rows("SELECT s.* FROM `{$p}push_subs` s JOIN `{$p}users` u ON u.id=s.user_id WHERE u.status='active' AND s.user_id IN (".implode(',', array_map('intval', $ids)).")") as $s) $subs[$s->id] = $s;
        self::say($title, $body, $path);
        self::send(array_values($subs));
    }

    /** Listens for tip_posted. The work waits until the publisher has had their answer. */
    public static function posted($id): void {
        if (!self::$posted) register_shutdown_function([self::class, 'announce']);
        self::$posted[] = (int)$id;
    }

    /**
     * One alert per slip, however many matches it has or however they were posted: a booking code
     * announces once in two days, tips without a code once in 15 minutes.
     */
    public static function announce(): void {
        try {
            self::migrate(); $p = self::p(); $alert = 0;
            foreach (self::$posted as $id) {
                $t = TipsterDB::row("SELECT * FROM `{$p}tips` WHERE id=?", [$id]);
                if (!$t || $t->access !== 'vip' || $t->result !== 'pending' || strtotime((string)$t->kickoff) <= time()) continue;
                $code = strtoupper(trim((string)$t->booking_code));
                $since = date('Y-m-d H:i:s', strtotime(tp_now()) - ($code !== '' ? 172800 : 900));
                if (TipsterDB::val("SELECT COUNT(*) FROM `{$p}push_sent` WHERE code=? AND created_at>?", [$code, $since])) continue;
                $alert = (int)TipsterDB::insert("{$p}push_sent", ['code'=>$code, 'created_at'=>tp_now()]);
            }
            self::$posted = [];
            if (!$alert) return;
            if (self::enabled()) self::say('New VIP prediction', 'A new VIP prediction is up on '.TipsterDB::getSetting('site_name', 'Naval Stakes').'. Tap to see it.', 'vip-tips');
            self::finishResponse();
            if (self::enabled()) self::send(self::vipDevices());
            TipsterSms::newPrediction($alert);
        } catch (\Throwable $e) { error_log('[push] announce: '.$e->getMessage()); }
    }
}
