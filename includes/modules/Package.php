<?php
if (!defined('TIPSTER_ROOT')) exit;

/**
 * Module packages (.zip):  module.json + module.php + files + module.sig
 * Security model:
 *  - module.sig is an Ed25519 signature (by the KSN Studio signing key) over slug+version+hash-of-every-file.
 *    Unsigned packages are refused unless this is localhost or config "allow_unsigned_modules" is true.
 *  - Zip-slip safe, extension whitelist, size/count limits; nothing is written until every check passed.
 *  - Updates keep a zip backup of the previous version (last 3) so a bad update can be rolled back.
 *  NOTE: DB changes made by a module's install.php are NOT undone by a file rollback.
 */
class TipsterModulePackage {
    const MAX_FILES = 600, MAX_TOTAL = 25000000, MAX_FILE = 8000000, KEEP_BACKUPS = 3;
    const EXT = ['php','json','css','js','svg','png','jpg','jpeg','gif','webp','woff2','txt','md','sql','html','ico','map'];

    /** storage/tmp, created on demand (it is not shipped in the zip). */
    public static function tmpDir(): string { $d = TIPSTER_STORAGE.'/tmp'; if (!is_dir($d)) @mkdir($d, 0755, true); return $d; }

    public static function allowUnsigned(): bool { return tp_is_local() || (bool)TipsterConfig::get('allow_unsigned_modules', false); }

    /** Canonical hash of a file map [path => bytes] (module.sig excluded). */
    public static function hashFiles(array $files): string {
        unset($files['module.sig']); ksort($files, SORT_STRING); $acc = '';
        foreach ($files as $p => $b) $acc .= $p."\0".hash('sha256', $b)."\n";
        return hash('sha256', $acc);
    }
    public static function sigMessage(string $slug, string $version, string $hash): string { return "tipster-module-v1\n{$slug}\n{$version}\n{$hash}"; }

    /** Read + validate a zip into a path=>bytes map. Returns [files, error]. */
    public static function readZip(string $zipPath): array {
        if (!class_exists('ZipArchive')) return [null, 'The PHP "zip" extension is required to install modules.'];
        $z = new ZipArchive();
        if ($z->open($zipPath) !== true) return [null, 'That file is not a valid zip archive.'];
        if ($z->numFiles < 2 || $z->numFiles > self::MAX_FILES) { $z->close(); return [null, 'Package has an unexpected number of files.']; }
        $raw = []; $total = 0;
        for ($i = 0; $i < $z->numFiles; $i++) {
            $st = $z->statIndex($i); $name = str_replace('\\','/',$st['name']);
            if (substr($name,-1) === '/') continue;
            if ($name === '' || $name[0] === '/' || strpos($name,"\0") !== false || preg_match('#(^|/)\.\.?(/|$)#',$name) || preg_match('#^[A-Za-z]:#',$name)) { $z->close(); return [null, 'Package contains an unsafe path: '.$name]; }
            if (preg_match('#(^|/)\.[^/]+$#',$name) && basename($name) !== '.htaccess') { $z->close(); return [null, 'Hidden files are not allowed: '.$name]; }
            if (basename($name) === '.htaccess') { $z->close(); return [null, '.htaccess files are not allowed in modules.']; }
            $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
            if ($name !== 'module.sig' && !in_array($ext, self::EXT, true)) { $z->close(); return [null, "File type .{$ext} is not allowed: {$name}"]; }
            if ($st['size'] > self::MAX_FILE) { $z->close(); return [null, 'File too large: '.$name]; }
            $total += $st['size']; if ($total > self::MAX_TOTAL) { $z->close(); return [null, 'Package is too large when unpacked.']; }
            $raw[$name] = $z->getFromIndex($i);
            if ($raw[$name] === false) { $z->close(); return [null, 'Could not read '.$name]; }
        }
        $z->close();
        // Allow a single wrapping folder: slug/module.json
        if (!isset($raw['module.json'])) {
            $tops = array_unique(array_map(fn($p) => explode('/',$p)[0], array_keys($raw)));
            if (count($tops) === 1 && isset($raw[$tops[0].'/module.json'])) {
                $pre = $tops[0].'/'; $n = [];
                foreach ($raw as $p => $b) { if (strpos($p,$pre) !== 0) return [null,'Mixed package layout.']; $n[substr($p,strlen($pre))] = $b; }
                $raw = $n;
            } else return [null, 'module.json not found at the package root.'];
        }
        return [$raw, null];
    }

    /** Validate manifest + signature. Returns [manifest, signed(bool), error]. */
    public static function inspect(array $files): array {
        $m = json_decode($files['module.json'] ?? '', true);
        if (!is_array($m)) return [null, false, 'module.json is not valid JSON.'];
        $slug = (string)($m['slug'] ?? ''); $ver = (string)($m['version'] ?? '');
        if (!TipsterModules::validSlug($slug)) return [null, false, 'Invalid module slug (lowercase letters, numbers, dashes).'];
        if (!preg_match('/^\d+(\.\d+){0,3}([-+][0-9A-Za-z.]+)?$/', $ver)) return [null, false, 'Invalid version number.'];
        if (trim((string)($m['name'] ?? '')) === '') return [null, false, 'Module name is missing.'];
        $entry = basename((string)($m['entry'] ?? 'module.php'));
        if (!isset($files[$entry])) return [null, false, "Entry file {$entry} is missing."];

        $signed = false;
        if (isset($files['module.sig'])) {
            $s = json_decode($files['module.sig'], true);
            $pub = base64_decode(TipsterLicense::publicKey(), true);
            if (!is_array($s) || !function_exists('sodium_crypto_sign_verify_detached') || !$pub || strlen($pub) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES) {
                if (!self::allowUnsigned()) return [null, false, 'Cannot verify the package signature (no KSN Studio public key configured).'];
            } else {
                $sig = base64_decode((string)($s['sig'] ?? ''), true);
                $msg = self::sigMessage($slug, $ver, self::hashFiles($files));
                if (!$sig || strlen($sig) !== SODIUM_CRYPTO_SIGN_BYTES || !sodium_crypto_sign_verify_detached($sig, $msg, $pub))
                    return [null, false, 'Signature check FAILED — the package was modified or was not issued by KSN Studio. Not installed.'];
                $signed = true;
            }
        }
        if (!$signed && !self::allowUnsigned()) return [null, false, 'This package is not signed by KSN Studio, so it cannot be installed on a production site.'];
        return [$m, $signed, null];
    }

    /** Full install / update from a local zip file. */
    public static function install(string $zipPath, string $source = 'upload'): array {
        [$files, $err] = self::readZip($zipPath);               if ($err) return ['success'=>false,'message'=>$err];
        [$m, $signed, $err] = self::inspect($files);            if ($err) return ['success'=>false,'message'=>$err];
        $slug = $m['slug']; $ver = (string)$m['version'];
        if ($e = self::compatibility($m)) return ['success'=>false,'message'=>"Cannot install: {$e}."];
        if (!empty($m['paid']) && !TipsterLicense::hasModule($slug)) return ['success'=>false,'message'=>'This is a paid module and your license does not include it. Buy or add it to your license in the KSN Studio portal.'];

        $existing = TipsterModules::get($slug); $dest = TipsterModules::dir($slug); $oldVer = $existing->version ?? null;
        if ($existing && version_compare($ver, $oldVer, '<') && $source !== 'rollback') return ['success'=>false,'message'=>"Installed version ({$oldVer}) is newer than this package ({$ver})."];

        if (!is_dir(TipsterModules::dir()) && !@mkdir(TipsterModules::dir(), 0755, true)) return ['success'=>false,'message'=>'The /modules folder is not writable.'];
        if (!is_file(TipsterModules::dir().'/.htaccess')) @file_put_contents(TipsterModules::dir().'/.htaccess', "<IfModule mod_authz_core.c>\n  Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n  Deny from all\n</IfModule>\n");
        if (!is_writable(TipsterModules::dir())) return ['success'=>false,'message'=>'The /modules folder is not writable. Fix its permissions (755/775) and try again.'];

        $stage = self::tmpDir().'/mod-'.bin2hex(random_bytes(6));
        try {
            foreach ($files as $p => $bytes) {
                if ($p === 'module.sig') $out = $stage.'/module.sig'; else $out = $stage.'/'.$p;
                if (!is_dir(dirname($out)) && !@mkdir(dirname($out), 0755, true)) throw new \RuntimeException('Cannot write to storage/tmp.');
                if (file_put_contents($out, $bytes) === false) throw new \RuntimeException('Disk write failed.');
            }
        } catch (\Throwable $e) { self::rrmdir($stage); return ['success'=>false,'message'=>$e->getMessage()]; }

        // Back up the current version, then swap in the new one.
        $old = null;
        if (is_dir($dest)) {
            self::backup($slug, (string)$oldVer);
            $old = $dest.'.old-'.bin2hex(random_bytes(3));
            if (!@rename($dest, $old)) { self::rrmdir($stage); return ['success'=>false,'message'=>'Could not replace the existing module folder (permissions?).']; }
        }
        if (!@rename($stage, $dest)) { if ($old) @rename($old, $dest); self::rrmdir($stage); return ['success'=>false,'message'=>'Could not move the new module into place.']; }

        // Run module's own installer (creates its tables etc.). On failure restore the old files.
        $lcErr = TipsterModules::lifecycle($slug, 'install.php', $oldVer);
        if ($lcErr) {
            self::rrmdir($dest); if ($old) @rename($old, $dest);
            return ['success'=>false,'message'=>"Install aborted — {$lcErr}"];
        }
        if ($old) self::rrmdir($old);

        $now = tp_now(); $p = TipsterModules::pfx();
        if ($existing) TipsterDB::query("UPDATE `{$p}modules` SET name=?, version=?, signed=?, source=?, status='enabled', last_error=NULL, updated_at=? WHERE slug=?", [$m['name'],$ver,$signed?1:0,$source,$now,$slug]);
        else TipsterDB::query("INSERT INTO `{$p}modules`(slug,name,version,status,signed,source,installed_at,updated_at) VALUES(?,?,?,?,?,?,?,?)", [$slug,$m['name'],$ver,'enabled',$signed?1:0,$source,$now,$now]);
        TipsterDB::audit($existing ? 'module.update' : 'module.install', "{$slug} {$oldVer}→{$ver} ".($signed?'(signed)':'(UNSIGNED)'));
        return ['success'=>true,'message'=>($existing ? "Updated {$m['name']} to {$ver}." : "Installed {$m['name']} {$ver}.").($signed ? '' : ' (unsigned — development mode)'),'slug'=>$slug,'version'=>$ver];
    }

    private static function compatibility(array $m): ?string { return TipsterModules::compatibility($m); }

    public static function backupDir(): string { $d = TIPSTER_STORAGE.'/module-backups'; if (!is_dir($d)) @mkdir($d, 0755, true); return $d; }

    public static function backups(string $slug): array {
        $out = [];
        foreach (glob(self::backupDir().'/'.$slug.'__*.zip') ?: [] as $f) {
            if (preg_match('/__([^_]+)__(\d+)\.zip$/', basename($f), $mm)) $out[] = ['file'=>basename($f),'version'=>$mm[1],'time'=>(int)$mm[2]];
        }
        usort($out, fn($a,$b)=>$b['time']<=>$a['time']); return $out;
    }

    private static function backup(string $slug, string $ver): void {
        $dir = TipsterModules::dir($slug); if (!is_dir($dir) || !class_exists('ZipArchive')) return;
        $zf = self::backupDir().'/'.$slug.'__'.preg_replace('/[^0-9A-Za-z.+-]/','',$ver).'__'.time().'.zip';
        $z = new ZipArchive(); if ($z->open($zf, ZipArchive::CREATE) !== true) return;
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
        foreach ($it as $f) if ($f->isFile()) $z->addFile($f->getPathname(), str_replace('\\','/',substr($f->getPathname(), strlen($dir)+1)));
        $z->close();
        $b = self::backups($slug); foreach (array_slice($b, self::KEEP_BACKUPS) as $x) @unlink(self::backupDir().'/'.$x['file']);
    }

    /** Restore a previous version from a local backup. */
    public static function rollback(string $slug, string $file): array {
        if (!TipsterModules::validSlug($slug) || !preg_match('/^'.preg_quote($slug,'/').'__[0-9A-Za-z.+-]+__\d+\.zip$/', $file)) return ['success'=>false,'message'=>'Invalid backup.'];
        $path = self::backupDir().'/'.$file; if (!is_file($path)) return ['success'=>false,'message'=>'Backup not found.'];
        [$files, $err] = self::readZip($path); if ($err) return ['success'=>false,'message'=>$err];
        $m = json_decode($files['module.json'] ?? '', true); if (!is_array($m) || ($m['slug'] ?? '') !== $slug) return ['success'=>false,'message'=>'Backup does not match this module.'];
        // Backups are our own earlier, already-verified installs; re-run only the safety layer (readZip) and swap.
        $dest = TipsterModules::dir($slug); self::backup($slug, (string)(TipsterModules::get($slug)->version ?? 'cur'));
        $tmp = $dest.'.rb-'.bin2hex(random_bytes(3));
        foreach ($files as $p => $b) { $o = $tmp.'/'.$p; if (!is_dir(dirname($o))) @mkdir(dirname($o), 0755, true); file_put_contents($o, $b); }
        $old = $dest.'.old-'.bin2hex(random_bytes(3));
        if (is_dir($dest) && !@rename($dest, $old)) { self::rrmdir($tmp); return ['success'=>false,'message'=>'Could not swap folders.']; }
        if (!@rename($tmp, $dest)) { if (is_dir($old)) @rename($old, $dest); return ['success'=>false,'message'=>'Rollback failed; previous files restored.']; }
        self::rrmdir($old);
        TipsterDB::query("UPDATE `".TipsterModules::pfx()."modules` SET version=?, status='enabled', last_error=NULL, updated_at=? WHERE slug=?", [(string)$m['version'], tp_now(), $slug]);
        TipsterDB::audit('module.rollback', "{$slug} → {$m['version']}");
        return ['success'=>true,'message'=>"Rolled back to {$m['version']}. Database changes made by newer versions are not reverted."];
    }

    public static function uninstall(string $slug, bool $purge): array {
        $r = TipsterModules::get($slug); if (!$r) return ['success'=>false,'message'=>'Not installed.'];
        foreach (TipsterModules::all() as $o) { $om = TipsterModules::manifest($o->slug); if ($o->slug !== $slug && $om && in_array($slug, $om['requires']['modules'] ?? [], true)) return ['success'=>false,'message'=>"“{$o->name}” depends on this module."]; }
        $err = null;
        if ($purge) $err = TipsterModules::lifecycle($slug, 'uninstall.php');     // module drops its own tables
        self::backup($slug, $r->version);
        self::rrmdir(TipsterModules::dir($slug));
        TipsterDB::query("DELETE FROM `".TipsterModules::pfx()."modules` WHERE slug=?", [$slug]);
        TipsterDB::audit('module.uninstall', $slug.($purge ? ' (data purged)' : ' (data kept)'));
        return ['success'=>true,'message'=>'Module removed'.($purge ? ' and its data purged.' : '. Its data was kept.').($err ? " Note: {$err}" : '')];
    }

    public static function rrmdir(string $d): void {
        if (!is_dir($d)) return;
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($d, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $f) $f->isDir() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
        @rmdir($d);
    }
}
