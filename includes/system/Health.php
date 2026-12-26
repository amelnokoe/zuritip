<?php
if (!defined('TIPSTER_ROOT')) exit;

/** Installation health checks. Each item: [status ok|warn|fail, label, detail]. */
class TipsterHealth {
    public static function run(): array {
        $r = []; $add = function(string $s, string $l, string $d = '') use (&$r) { $r[] = ['status'=>$s,'label'=>$l,'detail'=>$d]; };

        $add(version_compare(PHP_VERSION,'8.0.0','>=') ? 'ok':'fail', 'PHP version', PHP_VERSION.(version_compare(PHP_VERSION,'8.1.0','<') ? ' (8.1+ recommended)' : ''));
        foreach (['pdo_mysql','mbstring','curl','openssl','sodium','zip','fileinfo','json'] as $e) $add(extension_loaded($e) ? 'ok':($e==='zip'||$e==='fileinfo' ? 'warn':'fail'), 'Extension: '.$e, extension_loaded($e) ? 'loaded' : 'missing');

        try { $t = microtime(true); TipsterDB::val('SELECT 1'); $ms = round((microtime(true)-$t)*1000); $add($ms < 300 ? 'ok':'warn', 'Database connection', $ms.' ms'); }
        catch (\Throwable $e) { $add('fail', 'Database connection', $e->getMessage()); }
        $dv = (int)TipsterDB::getSetting('db_version', 0);
        $add($dv >= TipsterMigrator::LATEST ? 'ok':'fail', 'Database schema', "v{$dv} of v".TipsterMigrator::LATEST);

        foreach (['storage','storage/backups','storage/logs','storage/sessions','uploads','modules'] as $d) {
            $p = TIPSTER_ROOT.'/'.$d; $add(is_dir($p) && is_writable($p) ? 'ok' : (is_dir($p) ? 'fail' : 'warn'), 'Writable: '.$d.'/', is_dir($p) ? (is_writable($p) ? 'yes' : 'NOT writable — fix permissions (755/775)') : 'folder missing (created on first use)');
        }
        $free = @disk_free_space(TIPSTER_ROOT); if ($free !== false) $add($free > 500e6 ? 'ok' : ($free > 100e6 ? 'warn':'fail'), 'Free disk space', round($free/1048576).' MB');
        $mem = ini_get('memory_limit'); $add('ok', 'PHP limits', "memory {$mem}, upload ".ini_get('upload_max_filesize').", post ".ini_get('post_max_size').", max_exec ".ini_get('max_execution_time').'s');

        $cron = TipsterDB::getSetting('cron_last_run', '');
        if (!$cron) $add('warn', 'Cron job', 'Never ran. Add the cron URL from the installer’s final screen (every 5 minutes).');
        else { $age = time() - strtotime($cron); $add($age < 3600 ? 'ok' : ($age < 86400 ? 'warn':'fail'), 'Cron job', 'last run '.$cron.' ('.round($age/60).' min ago)'); }

        $bk = TipsterBackup::all(); $latest = $bk[0] ?? null;
        if (!$latest) $add('warn', 'Backups', 'No backups yet. Create one now.');
        else { $age = time() - strtotime($latest['created']); $add($age < 3*86400 ? 'ok' : ($age < 14*86400 ? 'warn':'fail'), 'Latest backup', $latest['created'].' · '.count($bk).' stored'); }

        $lic = TipsterLicense::current(); $add(in_array($lic['state'], ['active'],true) ? 'ok' : (in_array($lic['state'],['trial','stale'],true) ? 'warn':'fail'), 'License', $lic['state'].' — '.$lic['message']);
        $add(TIPSTER_HTTPS || tp_is_local() ? 'ok':'warn', 'HTTPS', TIPSTER_HTTPS ? 'enabled' : (tp_is_local() ? 'not needed on localhost' : 'Site is served over HTTP. Enable SSL (AutoSSL / Let’s Encrypt).'));

        // Is config.php reachable from the web? (it must not be)
        $c = self::probe('config/config.php'); if ($c !== null) $add($c ? 'fail':'ok', 'Config file protected', $c ? 'config/config.php is PUBLICLY readable — fix .htaccess immediately' : 'not reachable from the web');

        $log = TIPSTER_STORAGE.'/logs/php-error.log'; if (is_file($log)) { $sz = filesize($log); $add($sz > 20e6 ? 'warn':'ok', 'Error log', round($sz/1024).' KB'.($sz > 20e6 ? ' — consider truncating' : '')); }
        $bad = array_filter(TipsterModules::all(), fn($m)=>$m->status === 'error'); $add($bad ? 'warn':'ok', 'Modules', $bad ? count($bad).' module(s) crashed and were disabled' : 'no problems');
        return $r;
    }

    /** true = reachable (bad), false = blocked (good), null = could not test */
    private static function probe(string $path): ?bool {
        if (!function_exists('curl_init')) return null;
        $ch = curl_init(tp_url($path)); curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER=>true, CURLOPT_TIMEOUT=>4, CURLOPT_CONNECTTIMEOUT=>2, CURLOPT_SSL_VERIFYPEER=>false, CURLOPT_SSL_VERIFYHOST=>0, CURLOPT_NOBODY=>true]);
        curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); $err = curl_errno($ch); curl_close($ch);
        if ($err || !$code) return null; return $code === 200;
    }

    public static function summary(array $items): string {
        $f = count(array_filter($items, fn($i)=>$i['status']==='fail')); $w = count(array_filter($items, fn($i)=>$i['status']==='warn'));
        return $f ? 'fail' : ($w ? 'warn' : 'ok');
    }
}
