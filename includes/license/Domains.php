<?php
/**
 * Zuri Tip — the ONE place that knows the KSN Studio domain layout.
 *
 *   website : https://{base}              portal  : https://portal.{base}
 *   control : https://control.{base}      licence : https://control.{base}/api/v1
 *
 * Moving from zuritip.online to zuritip.com / getzuritip.com / zuritip.africa is CONFIGURATION ONLY — in config/config.php set
 *     'base_domain'   => 'zuritip.com',
 *     'retired_hosts' => ['control.zuritip.online'],      // the address you are leaving
 * (or change BASE_DOMAIN below for fresh installs). Installs that are already activated keep working: a licence is bound to
 * (key, domain, install id) and checked against the signing key — never to the server's address — and the Control Panel
 * announces its new address inside signed tokens, which every install learns automatically (see TipsterLicense::learnApi).
 */
class TipsterDomains {
    const BASE_DOMAIN = 'zuritip.online';
    /** Retired licence-server hosts. An address saved by an older version that points at one of these is transparently re-pointed at the current server. */
    const RETIRED = ['control.zynkaratech.online', 'control.zynkara.com', 'control.tipsterpro.online'];

    /** Built-in retired hosts plus any listed in config 'retired_hosts' (lower-case host names). */
    public static function retired(): array {
        $extra = [];
        if (class_exists('TipsterConfig')) { try { $x = TipsterConfig::get('retired_hosts', []); if (is_array($x)) $extra = array_map(fn($h) => strtolower(trim((string)$h)), $x); } catch (\Throwable $e) {} }
        return array_values(array_filter(array_unique(array_merge(self::RETIRED, $extra))));
    }

    public static function base(): string {
        $b = '';
        if (class_exists('TipsterConfig')) { try { $b = (string)TipsterConfig::get('base_domain', ''); } catch (\Throwable $e) {} }
        $b = strtolower(trim($b)); if ($b === '' || !preg_match('/^([a-z0-9]([a-z0-9-]*[a-z0-9])?\.)+[a-z]{2,}$/', $b)) $b = self::BASE_DOMAIN;
        return $b;
    }
    public static function website(): string { return 'https://'.self::base(); }
    public static function portal(): string  { return 'https://portal.'.self::base(); }
    public static function control(): string { return 'https://control.'.self::base(); }
    /** Licence server API root (no trailing slash). */
    public static function api(): string     { return self::control().'/api/v1'; }

    /** Re-point an address that uses a retired host at the current server; anything else is returned untouched. */
    public static function modernise(string $url): string {
        $url = rtrim(trim($url), '/'); if ($url === '') return '';
        $host = strtolower((string)parse_url($url, PHP_URL_HOST));
        return in_array($host, self::retired(), true) ? self::api() : $url;
    }
}
