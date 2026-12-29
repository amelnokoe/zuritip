<?php
if (!defined('TIPSTER_ROOT')) exit;

/**
 * Backups (DB dump + user files + code snapshots), restore, retention.
 * Pure PHP (no mysqldump/exec), works on shared hosting. Backups live in storage/backups (web access denied).
 * Backup zips never contain config.php (it holds DB credentials) — restoring never overwrites config either.
 */
class TipsterBackup {
    const SEP = '-- @@';
    const FILE_DIRS = ['uploads','modules'];
    const CODE_ITEMS = ['admin','core','cron','includes','installer','templates','public','vendor','docs','lang','index.php','.htaccess','README.md'];
    const SKIP_DATA = ['sessions','login_attempts'];

    public static function dir(): string {
        $d = TIPSTER_STORAGE.'/backups';
        if (!is_dir($d)) @mkdir($d, 0755, true);
        if (!is_file($d.'/.htaccess')) @file_put_contents($d.'/.htaccess', "<IfModule mod_authz_core.c>\n  Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n  Deny from all\n</IfModule>\n");
        return $d;
    }
    private static function pfx(): string { return TipsterConfig::get('db_prefix','tp_'); }
    public static function validName(string $n): bool { return (bool)preg_match('/^(db|full|code)-\d{8}-\d{6}-[a-f0-9]{6}\.zip$/', $n); }
    public static function path(string $n): ?string { return self::validName($n) && is_file(self::dir().'/'.$n) ? self::dir().'/'.$n : null; }

    /* ── Create ─────────────────────────────────────── */
    /** @param string $type db|full|code   @param string $label manual|scheduled|pre-update|pre-restore|pre-migration */
    public static function create(string $type, string $label = 'manual'): array {
        if (!class_exists('ZipArchive')) return ['success'=>false,'message'=>'The PHP zip extension is required for backups.'];
        if (!in_array($type, ['db','full','code'], true)) return ['success'=>false,'message'=>'Unknown backup type.'];
        @set_time_limit(300);
        $name = $type.'-'.date('Ymd-His').'-'.bin2hex(random_bytes(3)).'.zip';
        $path = self::dir().'/'.$name; $tmpSql = null;
        $z = new ZipArchive();
        if ($z->open($path, ZipArchive::CREATE) !== true) return ['success'=>false,'message'=>'Cannot write to storage/backups (permissions).'];
        $manifest = ['app'=>'tipster-pro','version'=>TIPSTER_VER,'db_version'=>(int)TipsterDB::getSetting('db_version',0),'prefix'=>self::pfx(),'type'=>$type,'label'=>$label,'created'=>gmdate('c'),'host'=>TIPSTER_HOST,'tables'=>[],'files'=>0];
        try {
            if ($type !== 'code') { $tmpSql = tempnam(sys_get_temp_dir(), 'tpdump'); $manifest['tables'] = self::dump($tmpSql); $z->addFile($tmpSql, 'dump.sql'); }
            if ($type === 'full') foreach (self::FILE_DIRS as $d) $manifest['files'] += self::addDir($z, TIPSTER_ROOT.'/'.$d, 'files/'.$d);
            if ($type === 'code')  foreach (self::CODE_ITEMS as $i) $manifest['files'] += self::addItem($z, $i);
            $z->addFromString('manifest.json', json_encode($manifest, JSON_PRETTY_PRINT));
            if (!$z->close()) throw new \RuntimeException('Could not finalise the zip (disk full?).');
        } catch (\Throwable $e) {
            @$z->close(); @unlink($path); if ($tmpSql) @unlink($tmpSql);
            return ['success'=>false,'message'=>'Backup failed: '.$e->getMessage()];
        }
        if ($tmpSql) @unlink($tmpSql);
        TipsterDB::audit('backup.create', "{$name} ({$label})");
        if ($label === 'scheduled') self::prune();
        return ['success'=>true,'message'=>'Backup created.','name'=>$name,'size'=>filesize($path)];
    }

    private static function addItem(ZipArchive $z, string $item): int {
        $p = TIPSTER_ROOT.'/'.$item;
        if (is_file($p)) { $z->addFile($p, 'code/'.$item); return 1; }
        return is_dir($p) ? self::addDir($z, $p, 'code/'.$item) : 0;
    }
    private static function addDir(ZipArchive $z, string $dir, string $as): int {
        if (!is_dir($dir)) return 0; $n = 0;
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS)) as $f) {
            if (!$f->isFile()) continue;
            $z->addFile($f->getPathname(), $as.'/'.str_replace('\\','/',substr($f->getPathname(), strlen($dir)+1))); $n++;
        }
        return $n;
    }

    /** Write a full SQL dump (own tables only) to $file. Returns list of tables. */
    private static function dump(string $file): array {
        $pdo = TipsterDB::pdo(); $p = self::pfx(); $fh = fopen($file, 'wb');
        $w = fn(string $s) => fwrite($fh, $s."\n".self::SEP."\n");
        $w('SET FOREIGN_KEY_CHECKS=0;'); $w("SET NAMES utf8mb4;");
        $tables = [];
        foreach ($pdo->query("SHOW TABLES LIKE ".$pdo->quote(str_replace(['_','%'],['\_','\%'],$p).'%'))->fetchAll(PDO::FETCH_COLUMN) as $t) $tables[] = $t;
        foreach ($tables as $t) {
            $short = substr($t, strlen($p));
            $create = $pdo->query("SHOW CREATE TABLE `{$t}`")->fetch(PDO::FETCH_NUM)[1];
            $w("DROP TABLE IF EXISTS `{$t}`;"); $w($create.';');
            if (in_array($short, self::SKIP_DATA, true)) continue;
            $total = (int)$pdo->query("SELECT COUNT(*) FROM `{$t}`")->fetchColumn(); if (!$total) continue;
            $cols = $pdo->query("SHOW COLUMNS FROM `{$t}`")->fetchAll(PDO::FETCH_COLUMN);
            $colList = implode(',', array_map(fn($c)=>"`$c`", $cols)); $chunk = 250;
            for ($off = 0; $off < $total; $off += $chunk) {
                $rows = $pdo->query("SELECT * FROM `{$t}` LIMIT {$chunk} OFFSET {$off}")->fetchAll(PDO::FETCH_NUM); $vals = [];
                foreach ($rows as $r) $vals[] = '('.implode(',', array_map(fn($v)=>$v === null ? 'NULL' : $pdo->quote((string)$v), $r)).')';
                if ($vals) $w("INSERT INTO `{$t}` ({$colList}) VALUES ".implode(',', $vals).';');
            }
        }
        $w('SET FOREIGN_KEY_CHECKS=1;');
        fclose($fh); return array_map(fn($t)=>substr($t, strlen($p)), $tables);
    }

    /* ── List / read ────────────────────────────────── */
    public static function manifest(string $path): ?array {
        $z = new ZipArchive(); if ($z->open($path) !== true) return null;
        $j = $z->getFromName('manifest.json'); $z->close();
        $m = $j ? json_decode($j, true) : null; return is_array($m) && ($m['app'] ?? '') === 'tipster-pro' ? $m : null;
    }
    public static function all(): array {
        $out = [];
        foreach (glob(self::dir().'/*.zip') ?: [] as $f) {
            $n = basename($f); if (!self::validName($n)) continue;
            $m = self::manifest($f); if (!$m) continue;
            $out[] = ['name'=>$n,'type'=>$m['type'],'label'=>$m['label'] ?? '','version'=>$m['version'] ?? '?','created'=>$m['created'] ?? '','size'=>filesize($f),'db_version'=>$m['db_version'] ?? 0,'prefix'=>$m['prefix'] ?? ''];
        }
        usort($out, fn($a,$b)=>strcmp($b['created'],$a['created'])); return $out;
    }
    public static function prune(): void {
        $keep = max(1, (int)TipsterDB::getSetting('backup_keep', 7));
        $sched = array_values(array_filter(self::all(), fn($b)=>$b['label'] === 'scheduled'));
        foreach (array_slice($sched, $keep) as $b) @unlink(self::dir().'/'.$b['name']);
    }
    public static function delete(string $name): array {
        $p = self::path($name); if (!$p) return ['success'=>false,'message'=>'Backup not found.'];
        @unlink($p); TipsterDB::audit('backup.delete', $name); return ['success'=>true,'message'=>'Backup deleted.'];
    }

    /* ── Restore ────────────────────────────────────── */
    public static function restoreDb(string $name): array {
        $path = self::path($name); if (!$path) return ['success'=>false,'message'=>'Backup not found.'];
        $m = self::manifest($path); if (!$m) return ['success'=>false,'message'=>'Not a valid Naval Stakes backup.'];
        if (($m['type'] ?? '') === 'code') return ['success'=>false,'message'=>'This is a code snapshot; it has no database.'];
        if (($m['prefix'] ?? '') !== self::pfx()) return ['success'=>false,'message'=>'This backup uses table prefix “'.($m['prefix'] ?? '?').'”, but this install uses “'.self::pfx().'”. Restore refused to avoid mixing data.'];
        if ((int)($m['db_version'] ?? 0) > TipsterMigrator::LATEST) return ['success'=>false,'message'=>'This backup comes from a newer version of Naval Stakes than the code installed. Update the code first.'];
        $z = new ZipArchive(); if ($z->open($path) !== true) return ['success'=>false,'message'=>'Cannot open the backup.'];
        $in = $z->getStream('dump.sql'); if (!$in) { $z->close(); return ['success'=>false,'message'=>'dump.sql missing in the backup.']; }

        $safety = self::create('db', 'pre-restore');
        if (!$safety['success']) { fclose($in); $z->close(); return ['success'=>false,'message'=>'Could not create the safety backup first, so nothing was changed: '.$safety['message']]; }

        $pdo = TipsterDB::pdo(); $buf = ''; $n = 0; $p = self::pfx();
        try {
            while (($line = fgets($in)) !== false) {
                if (rtrim($line, "\r\n") === self::SEP) { $n += self::execStmt($pdo, $buf, $p); $buf = ''; continue; }
                $buf .= $line;
            }
            $n += self::execStmt($pdo, $buf, $p);
        } catch (\Throwable $e) {
            fclose($in); $z->close();
            TipsterDB::audit('backup.restore_failed', $name.': '.$e->getMessage());
            return ['success'=>false,'message'=>'Restore stopped at statement '.$n.': '.$e->getMessage().' — the database may be partly restored. Restore the safety backup “'.$safety['name'].'” to return to the state before.','safety'=>$safety['name']];
        }
        fclose($in); $z->close();
        try { TipsterMigrator::run(); } catch (\Throwable $e) {}
        TipsterDB::audit('backup.restore', $name);
        return ['success'=>true,'message'=>"Database restored ({$n} statements). A safety copy of the previous state was saved as {$safety['name']}. You will need to sign in again.",'safety'=>$safety['name']];
    }
    /** Only statements on our own tables are allowed. */
    private static function execStmt(PDO $pdo, string $sql, string $p): int {
        $sql = trim($sql); if ($sql === '') return 0;
        if (!preg_match('/^(SET FOREIGN_KEY_CHECKS=[01]|SET NAMES utf8mb4|DROP TABLE IF EXISTS `'.preg_quote($p,'/').'[^`]+`|CREATE TABLE `'.preg_quote($p,'/').'[^`]+`|INSERT INTO `'.preg_quote($p,'/').'[^`]+`)/', $sql))
            throw new \RuntimeException('unexpected statement in backup: '.substr($sql, 0, 60));
        $pdo->exec($sql); return 1;
    }

    public static function restoreFiles(string $name): array {
        $path = self::path($name); if (!$path) return ['success'=>false,'message'=>'Backup not found.'];
        $z = new ZipArchive(); if ($z->open($path) !== true) return ['success'=>false,'message'=>'Cannot open the backup.'];
        $n = 0;
        for ($i = 0; $i < $z->numFiles; $i++) {
            $e = str_replace('\\','/',$z->getNameIndex($i));
            if (substr($e,-1) === '/' || strpos($e,'files/') !== 0 || strpos($e,'..') !== false) continue;
            $rel = substr($e, 6); $root = explode('/', $rel)[0];
            if (!in_array($root, self::FILE_DIRS, true) || strpos($rel, "\0") !== false) continue;
            if (preg_match('/\.(php[0-9]?|phtml|phar)$/i', $rel) && $root === 'uploads') continue;     // never restore executable code into uploads
            $dest = TIPSTER_ROOT.'/'.$rel; if (!is_dir(dirname($dest))) @mkdir(dirname($dest), 0755, true);
            $s = $z->getStream($e); if (!$s) continue; $o = fopen($dest, 'wb'); stream_copy_to_stream($s, $o); fclose($o); fclose($s); $n++;
        }
        $z->close(); TipsterDB::audit('backup.restore_files', "{$name} ({$n} files)");
        return ['success'=>true,'message'=>"Restored {$n} file(s) to uploads/ and modules/."];
    }

    /** Restore code from a 'code' snapshot (used by rollback). */
    public static function restoreCode(string $name): array {
        $path = self::path($name); if (!$path) return ['success'=>false,'message'=>'Snapshot not found.'];
        $m = self::manifest($path); if (!$m || ($m['type'] ?? '') !== 'code') return ['success'=>false,'message'=>'That is not a code snapshot.'];
        $z = new ZipArchive(); if ($z->open($path) !== true) return ['success'=>false,'message'=>'Cannot open the snapshot.'];
        $n = 0; $items = self::CODE_ITEMS;
        for ($i = 0; $i < $z->numFiles; $i++) {
            $e = str_replace('\\','/',$z->getNameIndex($i));
            if (substr($e,-1) === '/' || strpos($e,'code/') !== 0 || strpos($e,'..') !== false) continue;
            $rel = substr($e, 5); if (!in_array(explode('/',$rel)[0], $items, true)) continue;
            $dest = TIPSTER_ROOT.'/'.$rel; if (!is_dir(dirname($dest))) @mkdir(dirname($dest), 0755, true);
            $s = $z->getStream($e); if (!$s) continue; $o = @fopen($dest, 'wb'); if (!$o) { $z->close(); return ['success'=>false,'message'=>'Cannot write '.$rel.' (permissions).']; }
            stream_copy_to_stream($s, $o); fclose($o); fclose($s); $n++;
        }
        $z->close(); return ['success'=>true,'message'=>"Restored {$n} code file(s) to v".($m['version'] ?? '?').'.','version'=>$m['version'] ?? null];
    }

    public static function stream(string $name): void {
        $p = self::path($name); if (!$p) { http_response_code(404); exit('Not found'); }
        header('Content-Type: application/zip'); header('Content-Length: '.filesize($p)); header('Content-Disposition: attachment; filename="tipster-'.$name.'"'); header('X-Content-Type-Options: nosniff'); header('Cache-Control: no-store');
        readfile($p); exit;
    }

    /** Cron: daily DB backup, weekly full backup. */
    public static function scheduled(): string {
        if (TipsterDB::getSetting('backup_auto', '1') === '0') return 'Scheduled backups: off';
        $last = null; foreach (self::all() as $b) if ($b['label'] === 'scheduled') { $last = $b; break; }
        $hrs = max(1, (int)TipsterDB::getSetting('backup_interval_hours', 24));
        if ($last && time() - strtotime($last['created']) < $hrs * 3600 - 300) return 'Scheduled backups: not due';
        $lastFull = null; foreach (self::all() as $b) if ($b['label'] === 'scheduled' && $b['type'] === 'full') { $lastFull = $b; break; }
        $type = (!$lastFull || time() - strtotime($lastFull['created']) > 7*86400) ? 'full' : 'db';
        $r = self::create($type, 'scheduled'); return 'Scheduled '.$type.' backup: '.($r['success'] ? $r['name'] : $r['message']);
    }
}
