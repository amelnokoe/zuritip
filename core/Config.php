<?php
if (!defined('TIPSTER_ROOT')) exit;

class TipsterConfig {
    private static array $data = [];

    public static function load(): void {
        $file = TIPSTER_ROOT.'/config/config.php';
        if (is_file($file)) {
            $d = require $file;
            if (is_array($d)) self::$data = $d;
        }
    }
    public static function get(string $key, $default = null) { return self::$data[$key] ?? $default; }
    public static function set(string $key, $value): void { self::$data[$key] = $value; }
    public static function all(): array { return self::$data; }

    public static function isInstalled(): bool {
        return is_file(TIPSTER_ROOT.'/config/config.php') && is_file(TIPSTER_ROOT.'/storage/.installed');
    }
}
