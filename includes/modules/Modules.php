<?php
if (!defined('TIPSTER_ROOT')) exit;

/**
 * Module registry + loader.
 *  - A module is a folder in /modules/<slug> with module.json and module.php.
 *  - Modules get only a TipsterModuleContext; routes are namespaced; a broken module is auto-disabled
 *    instead of taking the site down (exceptions, parse errors and fatal errors are all attributed).
 */
class TipsterModules {
    private static array $loaded = [];          // slug => manifest
    private static array $state  = [];          // slug => 'loaded'|'unlicensed'|'incompatible'|'error'|'disabled'
    private static array $adminPages = [];      // slug => [title, icon, cb]
    private static ?string $loading = null;
    private static bool $booted = false;

    public static function pfx(): string { return TipsterConfig::get('db_prefix','tp_'); }
    public static function dir(?string $slug = null): string { return TIPSTER_ROOT.'/modules'.($slug ? '/'.$slug : ''); }
    public static function validSlug(string $s): bool { return (bool)preg_match('/^[a-z0-9][a-z0-9-]{1,39}$/', $s); }

    public static function all(): array {
        try { return TipsterDB::rows("SELECT * FROM `".self::pfx()."modules` ORDER BY name"); } catch (\Throwable $e) { return []; }
    }
    public static function get(string $slug): ?object {
        try { return TipsterDB::row("SELECT * FROM `".self::pfx()."modules` WHERE slug=?", [$slug]); } catch (\Throwable $e) { return null; }
    }
    public static function stateOf(string $slug): string { return self::$state[$slug] ?? 'disabled'; }
    public static function isLoaded(string $slug): bool { return isset(self::$loaded[$slug]); }

    public static function manifest(string $slug): ?array {
        $f = self::dir($slug).'/module.json';
        if (!is_file($f)) return null;
        $j = json_decode((string)file_get_contents($f), true);
        return is_array($j) ? $j : null;
    }

    /** Is the running core new enough / are dependencies present? Returns an error string or null. */
    public static function compatibility(array $m): ?string {
        $req = $m['requires']['tipster'] ?? null;
        if ($req && preg_match('/^(>=|>|=)?\s*([0-9][0-9.]*)$/', trim($req), $mm)) {
            $op = $mm[1] ?: '>=';
            if (!version_compare(TIPSTER_VER, $mm[2], $op)) return "needs Naval Stakes {$op}{$mm[2]} (this is ".TIPSTER_VER.")";
        }
        if (!empty($m['requires']['php']) && version_compare(PHP_VERSION, (string)$m['requires']['php'], '<')) return 'needs PHP '.$m['requires']['php'].'+';
        foreach (($m['requires']['modules'] ?? []) as $dep) {
            $r = self::get((string)$dep);
            if (!$r || $r->status !== 'enabled') return "needs module “{$dep}” to be installed and enabled";
        }
        return null;
    }

    /** Called once per request after core routes exist. */
    public static function boot(): void {
        if (self::$booted || !TipsterConfig::isInstalled()) return;
        self::$booted = true;
        register_shutdown_function([self::class, 'onShutdown']);

        TipsterRouter::add('GET', '/module-assets/{slug}/{file}', [self::class, 'serveAsset']);
        TipsterRouter::add('GET', '/admin/module/{slug}', [self::class, 'renderAdminPage']);
        TipsterRouter::add('POST','/admin/module/{slug}', [self::class, 'renderAdminPage']);

        foreach (self::all() as $row) {
            if ($row->status !== 'enabled') { self::$state[$row->slug] = $row->status === 'error' ? 'error' : 'disabled'; continue; }
            self::load($row);
        }
        TipsterHooks::on('admin_nav', function(array $items) {
            foreach (self::$adminPages as $slug => [$title,$icon,]) $items[] = ['label'=>$title,'url'=>tp_url('admin/module/'.$slug),'icon'=>$icon,'key'=>'module/'.$slug];
            return $items;
        });
        // ZTL Central Deployment: one lightweight poll per installation every five minutes.
        TipsterDeploymentAgent::tick();
    }

    private static function load(object $row): void {
        $slug = $row->slug;
        $m = self::manifest($slug);
        if (!$m || ($m['slug'] ?? '') !== $slug) { self::fail($slug, 'module.json missing or slug mismatch'); return; }
        if ($e = self::compatibility($m)) { self::$state[$slug] = 'incompatible'; self::note($slug, ucfirst($e)); return; }
        if (!empty($m['paid']) && !TipsterLicense::hasModule($slug)) { self::$state[$slug] = 'unlicensed'; self::note($slug, 'Your license does not include this module.'); return; }
        $entry = self::dir($slug).'/'.basename((string)($m['entry'] ?? 'module.php'));
        if (!is_file($entry)) { self::fail($slug, 'entry file missing'); return; }

        $ctx = new TipsterModuleContext($slug, self::dir($slug), $m);
        self::$loading = $slug;
        try {
            (static function($m, $entry) { require $entry; })($ctx, $entry);
            self::$loaded[$slug] = $m; self::$state[$slug] = 'loaded';
            if ($row->last_error) { try { TipsterDB::query("UPDATE `".self::pfx()."modules` SET last_error=NULL WHERE slug=?", [$slug]); } catch (\Throwable $e) {} }
        } catch (\Throwable $e) {
            self::fail($slug, get_class($e).': '.$e->getMessage().' ('.basename($e->getFile()).':'.$e->getLine().')');
        }
        self::$loading = null;
    }

    /* ── Failure handling ─────────────────────────────── */
    public static function fail(string $slug, string $msg): void {
        self::$state[$slug] = 'error';
        error_log("[tipster] module {$slug} disabled: {$msg}");
        try {
            TipsterDB::query("UPDATE `".self::pfx()."modules` SET status='error', last_error=?, updated_at=? WHERE slug=?", [mb_substr($msg,0,900), tp_now(), $slug]);
            TipsterDB::audit('module.error', "{$slug}: {$msg}");
        } catch (\Throwable $e) {}
    }
    private static function note(string $slug, string $msg): void {
        try { TipsterDB::query("UPDATE `".self::pfx()."modules` SET last_error=? WHERE slug=?", [$msg, $slug]); } catch (\Throwable $e) {}
    }
    /** A hook callback of a module threw: log; disable it after the first fatal-class failure. */
    public static function report(?string $owner, string $hook, \Throwable $e): void {
        error_log('[tipster] hook '.$hook.($owner ? " ({$owner})" : '').': '.$e->getMessage());
        if ($owner) self::fail($owner, "hook “{$hook}” failed: ".$e->getMessage());
    }
    public static function onShutdown(): void {
        $err = error_get_last();
        if (!$err || !in_array($err['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_RECOVERABLE_ERROR], true)) return;
        $who = self::$loading ?? TipsterHooks::$currentOwner;
        if (!$who) {  // attribute by file path
            $p = str_replace('\\','/',$err['file'] ?? ''); $base = str_replace('\\','/',self::dir()).'/';
            if (strpos($p, $base) === 0) $who = explode('/', substr($p, strlen($base)))[0];
        }
        if ($who && self::validSlug($who)) self::fail($who, 'Fatal error: '.$err['message'].' ('.basename($err['file']).':'.$err['line'].')');
    }

    /* ── Registration APIs used by the context ─────────── */
    public static function addRoute(string $slug, string $method, string $pattern, callable $cb, bool $admin): void {
        TipsterRouter::add(strtoupper($method), $pattern, function(array $p = []) use ($slug, $cb, $admin) {
            TipsterHooks::$currentOwner = $slug;
            try { $cb($p); } catch (\Throwable $e) { self::report($slug, 'route', $e); if (strpos($_SERVER['REQUEST_URI'] ?? '', '/api/') !== false) tp_json(['success'=>false,'message'=>'Module error.'], 500); http_response_code(500); echo 'This module hit an error and was disabled.'; }
            TipsterHooks::$currentOwner = null;
        });
    }
    public static function addAdminPage(string $slug, string $title, string $icon, callable $cb): void { self::$adminPages[$slug] = [$title, $icon, $cb]; }

    public static function renderAdminPage(array $p = []): void {
        TipsterAuth::requirePerm('modules');
        $slug = $p['slug'] ?? '';
        if (!isset(self::$adminPages[$slug])) { http_response_code(404); require TIPSTER_ROOT.'/templates/404/index.php'; return; }
        [$title,,$cb] = self::$adminPages[$slug];
        $adminTitle = $title;
        require TIPSTER_ROOT.'/templates/admin/partials/admin_header.php';
        echo '<div class="adm-content"><div class="adm-page-title">'.tp_h($title).'</div>';
        TipsterHooks::$currentOwner = $slug;
        try { $cb(); } catch (\Throwable $e) { self::report($slug, 'admin_page', $e); echo '<div class="adm-alert error" style="display:block">This module hit an error and was disabled: '.tp_h($e->getMessage()).'</div>'; }
        TipsterHooks::$currentOwner = null;
        echo '</div>';
        require TIPSTER_ROOT.'/templates/admin/partials/admin_footer.php';
    }

    public static function serveAsset(array $p = []): void {
        $slug = $p['slug'] ?? ''; $file = basename((string)($p['file'] ?? ''));
        $types = ['css'=>'text/css','js'=>'application/javascript','png'=>'image/png','jpg'=>'image/jpeg','jpeg'=>'image/jpeg','webp'=>'image/webp','svg'=>'image/svg+xml','woff2'=>'font/woff2','gif'=>'image/gif'];
        $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
        $path = self::dir($slug).'/assets/'.$file;
        if (!self::validSlug($slug) || !isset(self::$loaded[$slug]) || !isset($types[$ext]) || !is_file($path)) { http_response_code(404); echo 'Not found'; return; }
        header('Content-Type: '.$types[$ext]); header('Cache-Control: public, max-age=3600'); header('X-Content-Type-Options: nosniff');
        if ($ext === 'svg') header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'");
        readfile($path);
    }

    /* ── Per-module settings (JSON in modules.settings) ── */
    public static function getSetting(string $slug, string $key, $default = null) {
        $r = self::get($slug); $a = $r && $r->settings ? json_decode($r->settings, true) : [];
        return is_array($a) && array_key_exists($key, $a) ? $a[$key] : $default;
    }
    public static function setSetting(string $slug, string $key, $value): void {
        $r = self::get($slug); if (!$r) return;
        $a = $r->settings ? (json_decode($r->settings, true) ?: []) : []; $a[$key] = $value;
        TipsterDB::query("UPDATE `".self::pfx()."modules` SET settings=? WHERE slug=?", [json_encode($a, JSON_UNESCAPED_UNICODE), $slug]);
    }

    /* ── Admin actions ─────────────────────────────────── */
    public static function setEnabled(string $slug, bool $on): array {
        $r = self::get($slug); if (!$r) return ['success'=>false,'message'=>'Module not installed.'];
        $m = self::manifest($slug); if (!$m) return ['success'=>false,'message'=>'module.json missing on disk.'];
        if ($on) {
            if ($e = self::compatibility($m)) return ['success'=>false,'message'=>"Cannot enable: {$e}."];
            if (!empty($m['paid']) && !TipsterLicense::hasModule($slug)) return ['success'=>false,'message'=>'Your license does not include this paid module.'];
        } else {
            foreach (self::all() as $o) if ($o->status === 'enabled') { $om = self::manifest($o->slug); if ($om && in_array($slug, $om['requires']['modules'] ?? [], true)) return ['success'=>false,'message'=>"“{$o->name}” depends on this module. Disable it first."]; }
        }
        TipsterDB::query("UPDATE `".self::pfx()."modules` SET status=?, last_error=NULL, updated_at=? WHERE slug=?", [$on ? 'enabled' : 'disabled', tp_now(), $slug]);
        if ($on)  self::lifecycle($slug, 'activate.php'); else self::lifecycle($slug, 'deactivate.php');
        TipsterDB::audit($on ? 'module.enable' : 'module.disable', $slug);
        return ['success'=>true,'message'=>$on ? 'Module enabled.' : 'Module disabled.'];
    }

    /** Run install.php / activate.php / deactivate.php / uninstall.php if the module ships one. */
    public static function lifecycle(string $slug, string $file, ?string $from = null): ?string {
        $f = self::dir($slug).'/'.$file;
        if (!is_file($f)) return null;
        try {
            $ctx = new TipsterModuleContext($slug, self::dir($slug), self::manifest($slug) ?: []);
            (static function($m, $f, $fromVersion) { require $f; })($ctx, $f, $from);
            return null;
        } catch (\Throwable $e) { return $file.' failed: '.$e->getMessage(); }
    }
}
