<?php
if (!defined('TIPSTER_ROOT')) exit;

/** The only object a module's code receives. Everything a module may do goes through here. */
final class TipsterModuleContext {
    public function __construct(public readonly string $slug, public readonly string $path, public readonly array $manifest) {}

    public function version(): string { return (string)($this->manifest['version'] ?? '0'); }

    /** Subscribe to an action/filter. See docs: head, footer, admin_head, admin_nav (filter), admin_dashboard, cron, tip_posted, payment_completed. */
    public function on(string $hook, callable $cb, int $prio = 10): void { TipsterHooks::on($hook, $cb, $prio, $this->slug); }

    /** Public page at /m/<slug>/<path> (path may contain {params}). */
    public function route(string $method, string $path, callable $cb): void {
        TipsterModules::addRoute($this->slug, $method, '/m/'.$this->slug.($path === '' || $path === '/' ? '' : '/'.ltrim($path,'/')), $cb, false);
    }
    /** JSON/AJAX endpoint at /api/m/<slug>/<path>. Call TipsterCSRF::verify() yourself on POST. */
    public function api(string $method, string $path, callable $cb): void {
        TipsterModules::addRoute($this->slug, $method, '/api/m/'.$this->slug.'/'.ltrim($path,'/'), $cb, false);
    }
    /** Admin page at /admin/module/<slug>, rendered inside the admin layout, with a sidebar link. Admin-only automatically. */
    public function adminPage(string $title, string $icon, callable $cb): void { TipsterModules::addAdminPage($this->slug, $title, $icon, $cb); }

    public function setting(string $key, $default = null) { return TipsterModules::getSetting($this->slug, $key, $default); }
    public function setSetting(string $key, $value): void { TipsterModules::setSetting($this->slug, $key, $value); }

    /** Table name reserved for this module: {prefix}m_{slug}_{name}. */
    public function table(string $name): string {
        return TipsterConfig::get('db_prefix','tp_').'m_'.str_replace('-','_',$this->slug).'_'.preg_replace('/[^a-z0-9_]/i','',$name);
    }
    public function db(): PDO { return TipsterDB::pdo(); }

    public function asset(string $file): string { return tp_url('module-assets/'.$this->slug.'/'.rawurlencode(basename($file))); }
    public function license(): bool { return TipsterLicense::hasModule($this->slug); }
    public function log(string $msg): void { TipsterDB::audit('module.'.$this->slug, $msg); }
}
