<?php
if (!defined('TIPSTER_ROOT')) exit;

/**
 * Zuri Tip licensing client — talks to the KSN Studio Control Panel licensing server.
 *
 * Security model
 *  - The server signs a license token with an Ed25519 PRIVATE key that never leaves KSN Studio.
 *  - This client only contains the matching PUBLIC key, so keys/tokens cannot be forged by reading the source
 *    (the old build shipped its HMAC signing secret inside the script, so anyone could mint keys).
 *  - A token is bound to (license key, domain, installation id) and has a short validity window. The
 *    installation re-validates with the server periodically (cron / admin) to renew the token.
 *  - Owner / developer licenses are ordinary licenses of category "owner", issued per-installation from the
 *    Control Panel. There is no universal activation key.
 *
 * Config (config/config.php, optional): 'zynkara_api' => 'https://control.example.com/api/v1',
 *                                       'zynkara_public_key' => '<base64 ed25519 public key>'
 */
class TipsterLicense {
    /** Default licence server — derived from TipsterDomains (one place to change the domain). */
    public static function defaultApi(): string { return TipsterDomains::api(); }
    const DEFAULT_PUBLIC_KEY = '';          // Set by the KSN Studio release build (tools/build-release.php)
    const TRIAL_DAYS         = 14;
    const REFRESH_EVERY      = 604800;      // 7 days

    /** Endpoint used for all KSN Studio calls. Order of preference: address chosen in Admin > address learned from a signed token (server moved) > config.php > the default from TipsterDomains. Retired hosts are re-pointed at the current server. */
    public static function api(): string { return self::endpoints()[0]; }
    /** Every address worth trying, best first. A license is bound to (key, domain, install id) and verified with the public key — NOT to the server's address — so moving the server never invalidates activations. */
    public static function endpoints(): array {
        $list = [];
        try { $learned = (string)TipsterDB::getSetting('zynkara_api_learned', ''); } catch (\Throwable $e) { $learned = ''; }
        try { $custom = (string)TipsterDB::getSetting('zynkara_api_custom', ''); } catch (\Throwable $e) { $custom = ''; }   // chosen in Admin → License → License server
        foreach ([$custom, $learned, (string)TipsterConfig::get('zynkara_api', ''), self::defaultApi()] as $u) {
            $u = TipsterDomains::modernise($u); if ($u !== '' && preg_match('#^https?://#i', $u) && !in_array($u, $list, true)) $list[] = $u;
        }
        return $list;
    }
    /** Remember a new server address announced inside a verified (signed) token. https only. */
    private static function learnApi(array $pl): void {
        $u = rtrim((string)($pl['api'] ?? ''), '/');
        if ($u !== '' && preg_match('#^https://[a-z0-9.-]+(:\d+)?(/[A-Za-z0-9._~/-]*)?$#i', $u) && $u !== (string)TipsterDB::getSetting('zynkara_api_learned', '')) TipsterDB::setSetting('zynkara_api_learned', $u);
    }
    public static function publicKey(): string {
        $k = (string)TipsterConfig::get('zynkara_public_key', self::DEFAULT_PUBLIC_KEY);
        if ($k === '') { try { $k = (string)TipsterDB::getSetting('zynkara_public_key_custom', ''); } catch (\Throwable $e) {} }   // set by 'Connect license server' when the build has no key
        return $k;
    }
    private static function pfx(): string { return TipsterConfig::get('db_prefix','tp_'); }

    /**
     * DEVELOPER TEST BUILD ONLY. If a file `dev-build.php` (returning ['until'=>'YYYY-MM-DD']) sits in the install root, licence checks are
     * waived until that date so the product can be tested on a live host before the licence server is online. It never overrides a real
     * activated licence, expires by itself, and a loud banner shows in Admin. Delete the file (or install the production build) to end it.
     */
    public static function devBuild(): ?array {
        static $c = false; if ($c !== false) return $c;
        $c = null; $f = TIPSTER_ROOT.'/dev-build.php';
        if (is_file($f)) { $d = (function() use ($f) { return include $f; })();
            if (is_array($d) && !empty($d['until']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$d['until']) && strtotime($d['until'].' 23:59:59 UTC') > time()) $c = ['until'=>(string)$d['until']]; }
        return $c;
    }

    /** Unique id of this installation (stable, random). */
    public static function installId(): string {
        $id = TipsterDB::getSetting('install_id', '');
        if (!$id) { $id = bin2hex(random_bytes(16)); TipsterDB::setSetting('install_id', $id); }
        return $id;
    }

    /** Accepts ZYN-XXXX-XXXX-XXXX-XXXX style keys (4 groups, optional category prefix groups). Real validation is server-side. */
    public static function validFormat(string $key): bool {
        return (bool)preg_match('/^[A-Z0-9]{3,6}(-[A-Z0-9]{3,8}){3,6}$/', strtoupper(trim($key)));
    }

    /* ── Token verification (offline, public-key crypto) ─────────── */
    public static function verifyToken(string $token): ?array {
        $pub = base64_decode(self::publicKey(), true);
        if (!$pub || strlen($pub) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES) return null;
        $parts = explode('.', $token);
        if (count($parts) !== 2) return null;
        $payloadJson = base64_decode(strtr($parts[0], '-_', '+/'), true);
        $sig         = base64_decode(strtr($parts[1], '-_', '+/'), true);
        if (!$payloadJson || !$sig || strlen($sig) !== SODIUM_CRYPTO_SIGN_BYTES) return null;
        if (!sodium_crypto_sign_verify_detached($sig, $payloadJson, $pub)) return null;
        $payload = json_decode($payloadJson, true);
        return is_array($payload) ? $payload : null;
    }

    /** Validates a payload belongs to THIS installation and is still in date. Returns null if fine, else a reason. */
    private static function payloadProblem(array $pl): ?string {
        if (($pl['product'] ?? '') !== 'tipster-pro')                       return 'This license is for a different product.';
        if (($pl['install_id'] ?? '') !== self::installId())                return 'This license is bound to another installation.';
        if (!empty($pl['domains']) && !self::domainAllowed(TIPSTER_HOST, (array)$pl['domains'])) return 'This license is not valid for '.TIPSTER_HOST.'.';
        if (!empty($pl['license_expires']) && strtotime($pl['license_expires']) < time()) return 'License expired on '.substr($pl['license_expires'],0,10).'.';
        if (empty($pl['valid_until']) || strtotime($pl['valid_until']) < time()) return 'License needs to re-validate with the KSN Studio server.';
        return null;
    }

    public static function domainAllowed(string $host, array $allowed): bool {
        $host = strtolower(preg_replace('/:\d+$/','',$host));
        foreach ($allowed as $d) {
            $d = strtolower(trim($d));
            if ($d === '*') return true;
            if ($d === $host) return true;
            if (strpos($d, '*.') === 0 && substr($host, -strlen(substr($d,1))) === substr($d,1)) return true;
        }
        return false;
    }

    /* ── Current license record + status ─────────────────────────── */
    public static function current(): array {
        static $cache = null;
        if ($cache !== null) return $cache;
        $out = ['state'=>'unlicensed','message'=>'No license activated.','type'=>null,'category'=>null,'key'=>null,'expires'=>null,'modules'=>[],'features'=>[],'trial_days_left'=>null,'valid_until'=>null,'last_check'=>null];
        try {
            $r = TipsterDB::row("SELECT * FROM `".self::pfx()."license` WHERE status='active' ORDER BY id DESC LIMIT 1");
            if ($r && $r->token) {
                $pl = self::verifyToken($r->token);
                if (!$pl) { $out['state']='invalid'; $out['message']='Stored license could not be verified.'; }
                else {
                    $prob = self::payloadProblem($pl);
                    $out = array_merge($out, [
                        'key'=>$r->key,'type'=>$pl['type'] ?? null,'category'=>$pl['category'] ?? null,'expires'=>$pl['license_expires'] ?? null,
                        'modules'=>$pl['modules'] ?? [],'features'=>$pl['features'] ?? [],'valid_until'=>$pl['valid_until'] ?? null,'last_check'=>$r->last_check,
                    ]);
                    if (!$prob) { $out['state']='active'; $out['message']='License active.'; $out['notice'] = self::subNotice($pl['sub'] ?? null); $out['sub'] = $pl['sub'] ?? null; }
                    elseif (strpos($prob,'re-validate') !== false) { $out['state']='stale'; $out['message']=$prob; }
                    else { $out['state']='invalid'; $out['message']=$prob; }
                }
            }
            elseif ($r && !$r->token) { $out['state']='locked'; $out['key']=$r->key; $out['message']=(string)TipsterDB::getSetting('license_lapsed_msg','Your license is not active.').' Pay your invoice, then open Admin → License → Re-validate now. Your data is safe.'; }
        } catch (\Throwable $e) {}

        if ($out['state'] !== 'active' && $out['state'] !== 'stale' && ($dev = self::devBuild())) {   // a real activated licence always wins
            return $cache = array_merge($out, ['state'=>'active','type'=>'developer-test','category'=>'owner','modules'=>['*'],'features'=>[],'message'=>'DEVELOPER TEST BUILD — licence verification is waived until '.$dev['until'].'. Install the production build to activate a real licence.','expires'=>$dev['until'],'dev'=>true]);
        }
        if ($out['state'] === 'unlicensed') {
            $started = TipsterDB::getSetting('installed_at', '');
            $left = $started ? self::TRIAL_DAYS - (int)floor((time() - strtotime($started)) / 86400) : self::TRIAL_DAYS;
            if (tp_is_local()) { $out['state']='trial'; $out['message']='Local development mode — activate a license before going live.'; $out['trial_days_left']=null; }
            elseif ($left > 0) { $out['state']='trial'; $out['message']="Trial: {$left} day(s) left. Activate a license to continue."; $out['trial_days_left']=$left; }
            else { $out['state']='locked'; $out['message']='Trial ended. Activate a license in Admin → License.'; }
        }
        return $cache = $out;
    }

    /** Banner text for a subscription-linked licence (free trial countdown, renewal, grace period). Null when nothing to say. */
    private static function subNotice(?array $sub): ?array {
        if (!$sub || empty($sub['ends'])) return null;
        $end = strtotime($sub['ends']); if (!$end) return null;
        $grace = max(0, (int)($sub['grace_days'] ?? 0)) * 86400; $now = time(); $left = (int)ceil(($end - $now) / 86400); $trial = !empty($sub['trial']);
        if ($now > $end) { $until = gmdate('j M Y', $end + $grace); return ['level'=>'bad', 'text'=>($trial ? 'Your free trial has ended. ' : 'Your subscription has expired. ').'Your site keeps working until '.$until.' (UTC) — pay before then to avoid suspension. Your data is never deleted.']; }
        if ($trial) return ['level'=>$left <= 7 ? 'warn' : 'info', 'text'=>'Free trial: '.$left.' day'.($left === 1 ? '' : 's').' left (ends '.gmdate('j M Y', $end).' UTC). Choose a plan before then to keep your site running.'];
        if ($left <= 14) return ['level'=>'warn', 'text'=>'Your subscription is paid until '.gmdate('j M Y', $end).' UTC ('.$left.' day'.($left === 1 ? '' : 's').' left). Pay your renewal invoice to avoid interruption.'];
        return null;
    }

    /** True when the platform may do its paid work (post tips, take payments). */
    public static function isOperational(): bool {
        return in_array(self::current()['state'], ['active','stale','trial'], true);
    }
    /** Convenience for modules: is a module entitled by the license? */
    public static function hasModule(string $slug): bool {
        $c = self::current();
        return in_array($c['state'], ['active','stale'], true) && (in_array('*', $c['modules'], true) || in_array($slug, $c['modules'], true));
    }

    /* ── Activate against the KSN Studio server ──────────────────────── */
    public static function activate(string $key, string $domain): array {
        $key = strtoupper(trim($key));
        if (!self::validFormat($key)) return ['success'=>false,'message'=>'That does not look like a valid license key.'];
        if (!self::publicKey())       return ['success'=>false,'message'=>'This build has no KSN Studio public key configured. Contact KSN Studio support.'];
        if (!function_exists('sodium_crypto_sign_verify_detached')) return ['success'=>false,'message'=>'The PHP "sodium" extension is required for license verification.'];

        $resp = self::call('/license/activate', ['key'=>$key,'domain'=>$domain,'install_id'=>self::installId(),'version'=>TIPSTER_VER]);
        if (!$resp['ok']) return ['success'=>false,'message'=>$resp['error']];
        $d = $resp['data'];
        if (empty($d['success']) || empty($d['token'])) return ['success'=>false,'message'=>$d['message'] ?? 'Activation was refused by the license server.'];

        $pl = self::verifyToken($d['token']);
        if (!$pl)                          return ['success'=>false,'message'=>'The license server response failed signature verification.'];
        if ($prob = self::payloadProblem($pl)) return ['success'=>false,'message'=>$prob];

        self::store($key, $d['token'], $pl); self::learnApi($pl);
        return ['success'=>true,'message'=>'License activated: '.($pl['type'] ?? 'license').'.','type'=>$pl['type'] ?? null];
    }

    public static function deactivate(): array {
        $r = TipsterDB::row("SELECT * FROM `".self::pfx()."license` WHERE status='active' ORDER BY id DESC LIMIT 1");
        if (!$r) return ['success'=>false,'message'=>'No active license.'];
        $resp = self::call('/license/deactivate', ['key'=>$r->key,'domain'=>TIPSTER_HOST,'install_id'=>self::installId()]);
        TipsterDB::update(self::pfx().'license', ['status'=>'inactive','token'=>null], ['id'=>$r->id]);
        return ['success'=>true,'message'=>$resp['ok'] ? 'License deactivated and released on the server.' : 'License removed locally; the server could not be reached to release the seat ('.$resp['error'].').'];
    }

    /** Re-validate with the server and renew the token. Called weekly by cron, or manually. */
    public static function refresh(bool $force = false): array {
        $r = TipsterDB::row("SELECT * FROM `".self::pfx()."license` WHERE status='active' ORDER BY id DESC LIMIT 1");
        if (!$r) return ['success'=>false,'message'=>'No active license.'];
        $pl0 = $r->token ? self::verifyToken($r->token) : null; $every = ($pl0 && !self::subNotice($pl0['sub'] ?? null)) ? self::REFRESH_EVERY : 21600;   // lapsed / trial / renewal-window installs re-check every 6 h so a payment takes effect quickly
        if (!$force && $r->last_check && (time() - strtotime($r->last_check)) < $every) return ['success'=>true,'message'=>'Recently checked.'];

        $resp = self::call('/license/verify', ['key'=>$r->key,'domain'=>TIPSTER_HOST,'install_id'=>self::installId(),'version'=>TIPSTER_VER]);
        if (!$resp['ok']) return ['success'=>false,'message'=>$resp['error'].' (the current token stays valid until '.(self::current()['valid_until'] ?? 'it expires').')'];
        $d = $resp['data'];
        if (empty($d['success'])) {
            if (in_array($d['status'] ?? '', ['suspended','expired'], true)) {   // kept (token dropped) so the next successful check — e.g. after payment — restores it
                TipsterDB::update(self::pfx().'license', ['token'=>null,'last_check'=>tp_now()], ['id'=>$r->id]);
                TipsterDB::setSetting('license_lapsed_msg', (string)($d['message'] ?? 'Your license has expired.'));
            } elseif (($d['status'] ?? '') === 'revoked') {
                TipsterDB::update(self::pfx().'license', ['status'=>'inactive','token'=>null,'last_check'=>tp_now()], ['id'=>$r->id]);
            }
            return ['success'=>false,'message'=>$d['message'] ?? 'License is no longer valid.'];
        }
        $pl = self::verifyToken($d['token'] ?? '');
        if (!$pl || self::payloadProblem($pl)) return ['success'=>false,'message'=>'Server returned an invalid token.'];
        self::store($r->key, $d['token'], $pl); self::learnApi($pl);
        return ['success'=>true,'message'=>'License refreshed.'];
    }

    private static function store(string $key, string $token, array $pl): void {
        $p = self::pfx();
        TipsterDB::query("UPDATE `{$p}license` SET status='inactive' WHERE `key`<>?", [$key]);
        TipsterDB::query(
            "INSERT INTO `{$p}license` (`key`,`type`,`domain`,`activated_at`,`expires_at`,`status`,`token`,`install_id`,`last_check`)
             VALUES (?,?,?,NOW(),?,'active',?,?,NOW())
             ON DUPLICATE KEY UPDATE `type`=VALUES(`type`),`domain`=VALUES(`domain`),`expires_at`=VALUES(`expires_at`),`status`='active',`token`=VALUES(`token`),`install_id`=VALUES(`install_id`),`last_check`=NOW()",
            [$key, $pl['type'] ?? 'standard', TIPSTER_HOST, $pl['license_expires'] ?? null, $token, self::installId()]
        );
    }

    /** Admin → License → "License server": check a server's /ping and (when $save) remember it. */
    public static function connectServer(string $url, bool $save): array {
        $url = rtrim(trim($url), '/');
        if ($url === '') {
            if ($save) { TipsterDB::setSetting('zynkara_api_custom', ''); return ['success'=>true,'message'=>'Custom server removed — using the built-in address.']; }
            return ['success'=>false,'message'=>'Enter the license server address first.'];
        }
        $local = (bool)preg_match('#^http://(localhost|127\.0\.0\.1)([:/]|$)#i', $url);
        if (!$local && !preg_match('#^https://[a-z0-9.-]+(:\d+)?(/[A-Za-z0-9._~/-]*)?$#i', $url)) return ['success'=>false,'message'=>'Use a full https:// address, for example '.TipsterDomains::api().''];
        if (!function_exists('curl_init')) return ['success'=>false,'message'=>'The PHP cURL extension is required.'];
        $ch = curl_init($url.'/ping');
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER=>true, CURLOPT_POST=>true, CURLOPT_POSTFIELDS=>'{}', CURLOPT_TIMEOUT=>12, CURLOPT_CONNECTTIMEOUT=>6, CURLOPT_HTTPHEADER=>['Content-Type: application/json','Accept: application/json','X-Product: tipster-pro'], CURLOPT_SSL_VERIFYPEER=>!$local]);
        $raw = curl_exec($ch); $err = curl_error($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
        if ($raw === false) return ['success'=>false,'message'=>'Could not reach that address ('.($err ?: 'no response').'). Check the URL, that the panel is online and that its SSL certificate is valid.'];
        $j = json_decode((string)$raw, true);
        if (!is_array($j) || ($j['service'] ?? '') !== 'zynkara-licensing') return ['success'=>false,'message'=>'That address answered (HTTP '.$code.') but it is not a KSN Studio licensing server. The URL normally ends in /api/v1.'];
        $srvKey = (string)($j['public_key'] ?? ''); $have = (string)TipsterConfig::get('zynkara_public_key', self::DEFAULT_PUBLIC_KEY);
        $kb = base64_decode($srvKey, true);
        if (!$kb || strlen($kb) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES) return ['success'=>false,'message'=>'The server did not return a valid signing key.'];
        $fp = substr(hash('sha256', $kb), 0, 16);
        if ($have !== '' && !hash_equals($have, $srvKey)) return ['success'=>false,'message'=>'Connected to KSN Studio server v'.($j['version'] ?? '?').', but its signing key does not match the key built into this install, so its licenses would not verify. Use the matching build or server.'];
        $msg = 'Connected: KSN Studio licensing server v'.($j['version'] ?? '?').' (signing key fingerprint '.$fp.').';
        if (!$save) return ['success'=>true,'message'=>$msg.($have === '' ? ' Saving will also trust this server\'s signing key for this install.' : '')];
        TipsterDB::setSetting('zynkara_api_custom', $url);
        if ($have === '') TipsterDB::setSetting('zynkara_public_key_custom', $srvKey);
        try { TipsterDB::setSetting('zynkara_api_learned', ''); } catch (\Throwable $e) {}
        return ['success'=>true,'message'=>$msg.' Saved — you can activate a license now.'];
    }

    /* ── HTTP ─────────────────────────────────────────────────────── */
    private static function call(string $path, array $body): array {
        if (!function_exists('curl_init')) return ['ok'=>false,'error'=>'The PHP cURL extension is required to reach the license server.'];
        $last = 'no server address configured';
        foreach (self::endpoints() as $base) {
            $url = $base.$path;
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER=>true, CURLOPT_POST=>true, CURLOPT_POSTFIELDS=>json_encode($body),
                CURLOPT_HTTPHEADER=>['Content-Type: application/json','Accept: application/json','X-Product: tipster-pro'],
                CURLOPT_TIMEOUT=>12, CURLOPT_CONNECTTIMEOUT=>6, CURLOPT_SSL_VERIFYPEER=>strpos($url,'https://localhost')!==0 && strpos($url,'https://127.')!==0,
            ]);
            $raw = curl_exec($ch); $err = curl_error($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            if ($raw === false) { $last = 'Could not reach the KSN Studio license server ('.($err ?: 'unknown error').')'; continue; }   // unreachable → try the next address
            $j = json_decode($raw, true);
            if (!is_array($j)) { $last = 'The license server sent an unreadable response (HTTP '.$code.').'; continue; }
            return ['ok'=>true,'data'=>$j];
        }
        return ['ok'=>false,'error'=>$last.'.'];
    }
}
