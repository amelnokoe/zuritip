<?php
if (!defined('TIPSTER_ROOT')) exit;

/**
 * Core updater: signed package from the KSN Studio Control Panel → verified → pre-update backups →
 * apply → loopback health check → automatic rollback of the code if the new version does not boot.
 * Never touches config/, storage/, uploads/ or modules/.
 */
class TipsterUpdater {
    const ITEMS = ['admin','core','cron','includes','installer','templates','public','vendor','docs','lang','index.php','.htaccess','README.md'];
    const EXT = ['php','json','css','js','svg','png','jpg','jpeg','gif','webp','woff2','woff','txt','md','html','ico','map','webmanifest','sql'];
    const MAX_FILES = 3000, MAX_TOTAL = 60000000;

    public static function lockFile(): string { return TIPSTER_STORAGE.'/.updating'; }

    /** Is an update in progress and this request not the updater's own health ping? (called from index.php before bootstrap) */
    public static function maintenanceBlocks(): bool {
        $f = self::lockFile(); if (!is_file($f) || time() - filemtime($f) > 300) return false;
        $tok = trim((string)@file_get_contents($f)); $given = $_SERVER['HTTP_X_TIPSTER_UPDATE'] ?? '';
        return !($tok !== '' && hash_equals($tok, $given));
    }

    private static function auth(): array { $c = TipsterLicense::current(); return ['license_key'=>$c['key'] ?? '','install_id'=>TipsterLicense::installId(),'domain'=>TIPSTER_HOST,'tipster_version'=>TIPSTER_VER]; }

    private static function post(string $path, array $body, ?string $saveTo = null): array {
        if (!function_exists('curl_init')) return ['ok'=>false,'error'=>'The PHP cURL extension is required.'];
        $url = TipsterLicense::api().$path; $ch = curl_init($url); $fh = $saveTo ? @fopen($saveTo, 'wb') : null;
        if ($saveTo && !$fh) return ['ok'=>false,'error'=>'storage/tmp is not writable.'];
        $o = [CURLOPT_POST=>true, CURLOPT_POSTFIELDS=>json_encode($body), CURLOPT_HTTPHEADER=>['Content-Type: application/json','X-Product: tipster-pro'], CURLOPT_TIMEOUT=>$saveTo ? 120 : 12, CURLOPT_CONNECTTIMEOUT=>6, CURLOPT_SSL_VERIFYPEER=>strpos($url,'https://localhost')!==0 && strpos($url,'https://127.')!==0];
        if ($fh) $o[CURLOPT_FILE] = $fh; else $o[CURLOPT_RETURNTRANSFER] = true;
        curl_setopt_array($ch, $o); $raw = curl_exec($ch); $err = curl_error($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); $ct = (string)curl_getinfo($ch, CURLINFO_CONTENT_TYPE); curl_close($ch); if ($fh) fclose($fh);
        if ($raw === false) return ['ok'=>false,'error'=>'Could not reach the KSN Studio update server ('.($err ?: 'network error').').'];
        return ['ok'=>true,'code'=>$code,'ctype'=>$ct,'raw'=>$fh ? null : $raw];
    }

    public static function check(): array {
        if (empty(TipsterLicense::current()['key'])) return ['success'=>false,'message'=>'Activate a license first — updates are delivered to licensed installations.'];
        $r = self::post('/updates/check', self::auth()); if (!$r['ok']) return ['success'=>false,'message'=>$r['error']];
        $j = json_decode((string)$r['raw'], true); if (!is_array($j) || empty($j['success'])) return ['success'=>false,'message'=>$j['message'] ?? 'Unreadable response from the update server.'];
        $j['current'] = TIPSTER_VER; $j['available'] = !empty($j['latest']) && version_compare($j['latest'], TIPSTER_VER, '>');
        TipsterDB::setSetting('update_latest', $j['available'] ? $j['latest'] : ''); TipsterDB::setSetting('update_checked_at', tp_now());
        return $j;
    }

    /* ── Package reading + verification ─────────────────── */
    public static function hashFiles(array $files): string { unset($files['update.sig']); ksort($files, SORT_STRING); $a = ''; foreach ($files as $p=>$b) $a .= $p."\0".hash('sha256',$b)."\n"; return hash('sha256', $a); }

    /** @return array [files, meta, error] */
    public static function readPackage(string $zipPath): array {
        $z = new ZipArchive(); if ($z->open($zipPath) !== true) return [null,null,'The update file is not a valid zip.'];
        if ($z->numFiles < 3 || $z->numFiles > self::MAX_FILES) { $z->close(); return [null,null,'Unexpected number of files in the update.']; }
        $files = []; $total = 0;
        for ($i = 0; $i < $z->numFiles; $i++) {
            $st = $z->statIndex($i); $n = str_replace('\\','/',$st['name']); if (substr($n,-1) === '/') continue;
            if ($n[0] === '/' || preg_match('#(^|/)\.\.?(/|$)#',$n) || strpos($n,"\0") !== false || preg_match('#^[A-Za-z]:#',$n)) { $z->close(); return [null,null,'Unsafe path in update: '.$n]; }
            if ($n !== 'update.json' && $n !== 'update.sig' && !in_array(explode('/',$n)[0], self::ITEMS, true)) { $z->close(); return [null,null,'Update contains a path it may not touch: '.$n]; }
            if ($n !== 'update.sig' && $n !== '.htaccess') { $ext = strtolower(pathinfo($n, PATHINFO_EXTENSION)); if (!in_array($ext, self::EXT, true)) { $z->close(); return [null,null,"File type .{$ext} not allowed in an update: {$n}"]; } }
            $total += $st['size']; if ($total > self::MAX_TOTAL) { $z->close(); return [null,null,'Update is too large.']; }
            $files[$n] = $z->getFromIndex($i);
        }
        $z->close();
        $meta = json_decode($files['update.json'] ?? '', true);
        if (!is_array($meta) || !preg_match('/^\d+\.\d+\.\d+$/', (string)($meta['version'] ?? ''))) return [null,null,'update.json is missing or has an invalid version.'];
        if (!isset($files['index.php'])) return [null,null,'The update has no index.php.'];
        // Signature (mandatory, no dev bypass for core code)
        $pub = base64_decode(TipsterLicense::publicKey(), true); $s = json_decode($files['update.sig'] ?? '', true);
        if (!$pub || strlen($pub) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES || !is_array($s)) return [null,null,'Cannot verify the update signature (no KSN Studio public key configured or update.sig missing).'];
        $sig = base64_decode((string)($s['sig'] ?? ''), true);
        if (!$sig || !sodium_crypto_sign_verify_detached($sig, "tipster-core-v1\n{$meta['version']}\n".self::hashFiles($files), $pub)) return [null,null,'Signature check FAILED — this update was not issued by KSN Studio or was modified. Nothing was changed.'];
        return [$files, $meta, null];
    }

    /* ── Apply ──────────────────────────────────────────── */
    public static function apply(): array {
        // Load everything we need BEFORE files change, so this request never mixes old and new class versions.
        foreach (['TipsterBackup','TipsterLicense','TipsterDB','TipsterMigrator','TipsterConfig','TipsterModules'] as $c) class_exists($c);
        @set_time_limit(300); @ignore_user_abort(true);
        if (empty(TipsterLicense::current()['key'])) return ['success'=>false,'message'=>'Activate a license first.'];
        if (is_file(self::lockFile()) && time() - filemtime(self::lockFile()) < 300) return ['success'=>false,'message'=>'Another update is already running.'];
        $chk = self::check(); if (empty($chk['success'])) return $chk; if (!$chk['available']) return ['success'=>false,'message'=>'You are already on the latest version ('.TIPSTER_VER.').'];
        $free = @disk_free_space(TIPSTER_ROOT); if ($free !== false && $free < 200e6) return ['success'=>false,'message'=>'Not enough free disk space (need ~200 MB for the backup and update).'];
        foreach (['','storage'] as $d) if (!is_writable(TIPSTER_ROOT.($d ? '/'.$d : ''))) return ['success'=>false,'message'=>'The site folder is not writable by PHP, so it cannot update itself. Fix permissions or update manually.'];

        $tmp = TipsterModulePackage::tmpDir().'/core-'.bin2hex(random_bytes(6)).'.zip';
        $d = self::post('/updates/download', self::auth() + ['version'=>$chk['latest']], $tmp);
        if (!$d['ok']) { @unlink($tmp); return ['success'=>false,'message'=>$d['error']]; }
        if ($d['code'] !== 200 || stripos($d['ctype'],'zip') === false) { $j = is_file($tmp) ? json_decode((string)file_get_contents($tmp), true) : null; @unlink($tmp); return ['success'=>false,'message'=>$j['message'] ?? 'Download refused (HTTP '.$d['code'].').']; }
        [$files, $meta, $err] = self::readPackage($tmp); @unlink($tmp); if ($err) return ['success'=>false,'message'=>$err];
        if (version_compare($meta['version'], TIPSTER_VER, '<=')) return ['success'=>false,'message'=>'The package is not newer than the installed version.'];
        if (!empty($meta['requires_php']) && version_compare(PHP_VERSION, $meta['requires_php'], '<')) return ['success'=>false,'message'=>'This update needs PHP '.$meta['requires_php'].'+ (you have '.PHP_VERSION.').'];

        $code = TipsterBackup::create('code', 'pre-update'); if (!$code['success']) return ['success'=>false,'message'=>'Safety backup of the current code failed, nothing changed: '.$code['message']];
        $db   = TipsterBackup::create('db', 'pre-update');   if (!$db['success'])   return ['success'=>false,'message'=>'Safety backup of the database failed, nothing changed: '.$db['message']];

        $token = bin2hex(random_bytes(16)); file_put_contents(self::lockFile(), $token);
        $written = 0;
        try {
            foreach ($files as $p => $bytes) {
                if ($p === 'update.json' || $p === 'update.sig') continue;
                $dest = TIPSTER_ROOT.'/'.$p; if (!is_dir(dirname($dest)) && !@mkdir(dirname($dest), 0755, true)) throw new \RuntimeException('Cannot create '.dirname($p));
                $t = $dest.'.tpnew'; if (file_put_contents($t, $bytes) === false) throw new \RuntimeException('Cannot write '.$p);
                if (!@rename($t, $dest)) { @unlink($t); throw new \RuntimeException('Cannot replace '.$p); } $written++;
            }
            if (function_exists('opcache_reset')) @opcache_reset();
        } catch (\Throwable $e) {
            $rb = TipsterBackup::restoreCode($code['name']); @unlink(self::lockFile());
            TipsterDB::audit('update.failed', 'write: '.$e->getMessage());
            return ['success'=>false,'message'=>'Update failed while writing files ('.$e->getMessage().'). The previous version was restored.','rolled_back'=>$rb['success']];
        }

        // Health check of the NEW code in a fresh request (it also runs the DB migrations).
        $h = self::healthPing($token);
        if ($h['status'] === 'ok' && ($h['version'] ?? '') === $meta['version']) {
            @unlink(self::lockFile());
            TipsterDB::setSetting('update_latest',''); TipsterDB::audit('update.ok', TIPSTER_VER.' → '.$meta['version'].' ('.$written.' files)');
            return ['success'=>true,'message'=>"Updated to {$meta['version']} ({$written} files). Backups taken first: {$code['name']}, {$db['name']}.",'version'=>$meta['version'],'code_backup'=>$code['name'],'db_backup'=>$db['name']];
        }
        if ($h['status'] === 'unverified') {
            @unlink(self::lockFile()); TipsterDB::audit('update.unverified', $meta['version']);
            return ['success'=>true,'message'=>"Updated to {$meta['version']}, but this server blocks loopback requests so the automatic health check could not run. Open the site and the admin to confirm. If anything is broken use Roll back ({$code['name']}).",'version'=>$meta['version'],'code_backup'=>$code['name'],'unverified'=>true];
        }
        // New code is broken → restore the old code automatically.
        $rb = TipsterBackup::restoreCode($code['name']); if (function_exists('opcache_reset')) @opcache_reset(); @unlink(self::lockFile());
        TipsterDB::audit('update.rolled_back', "{$meta['version']}: ".($h['detail'] ?? ''));
        return ['success'=>false,'message'=>"The new version {$meta['version']} did not pass the health check (".($h['detail'] ?? 'unknown').'). '.($rb['success'] ? 'The previous version was restored automatically — your site is back as it was.' : 'AUTOMATIC ROLLBACK FAILED: '.$rb['message'].' Restore '.$code['name'].' manually.'),'rolled_back'=>$rb['success']];
    }

    private static function healthPing(string $token): array {
        $ch = curl_init(tp_url('health-ping')); curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER=>true, CURLOPT_TIMEOUT=>40, CURLOPT_CONNECTTIMEOUT=>5, CURLOPT_SSL_VERIFYPEER=>false, CURLOPT_SSL_VERIFYHOST=>0, CURLOPT_HTTPHEADER=>['X-Tipster-Update: '.$token]]);
        $raw = curl_exec($ch); $errno = curl_errno($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
        if ($errno || !$code) return ['status'=>'unverified','detail'=>'loopback unavailable'];
        $j = json_decode((string)$raw, true);
        if ($code === 200 && is_array($j) && !empty($j['ok'])) return ['status'=>'ok','version'=>$j['version'] ?? ''];
        return ['status'=>'fail','detail'=>'HTTP '.$code.(is_array($j) && !empty($j['error']) ? ': '.$j['error'] : '')];
    }

    /** Route handler: GET /health-ping (only while an update lock exists, and only with the lock's token). */
    public static function pingRoute(): void {
        header('Content-Type: application/json'); header('Cache-Control: no-store');
        $f = self::lockFile(); $tok = is_file($f) ? trim((string)file_get_contents($f)) : '';
        if ($tok === '' || !hash_equals($tok, $_SERVER['HTTP_X_TIPSTER_UPDATE'] ?? '')) { http_response_code(403); echo json_encode(['ok'=>false]); return; }
        try {
            TipsterMigrator::run();
            TipsterDB::val('SELECT 1');
            foreach (['TipsterApp','TipsterRouter','TipsterAuth','TipsterAccess','TipsterPayment','TipsterAdmin','TipsterTips','TipsterMailer','TipsterCms','TipsterSupport','TipsterModules','TipsterBackup','TipsterHealth','TipsterUpdater','TipsterLicense','TipsterPwa'] as $c) if (!class_exists($c)) throw new \RuntimeException("class {$c} missing");
            echo json_encode(['ok'=>true,'version'=>TIPSTER_VER,'db_version'=>(int)TipsterDB::getSetting('db_version',0)]);
        } catch (\Throwable $e) { http_response_code(500); echo json_encode(['ok'=>false,'error'=>substr($e->getMessage(),0,200)]); }
    }

    /** Manual rollback: restore a pre-update code snapshot. */
    public static function rollback(string $name): array {
        $r = TipsterBackup::restoreCode($name); if (function_exists('opcache_reset')) @opcache_reset();
        TipsterDB::audit($r['success'] ? 'update.rollback' : 'update.rollback_failed', $name); return $r;
    }
}
