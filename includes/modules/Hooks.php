<?php
if (!defined('TIPSTER_ROOT')) exit;

/**
 * Tiny action/filter bus. A throwing callback never breaks the page: the error is logged,
 * attributed to the owning module, and execution continues with the next callback.
 */
class TipsterHooks {
    private static array $map = [];
    public static ?string $currentOwner = null;      // module slug currently executing (for crash attribution)

    public static function on(string $hook, callable $cb, int $prio = 10, ?string $owner = null): void {
        self::$map[$hook][$prio][] = [$cb, $owner];
    }
    public static function has(string $hook): bool { return !empty(self::$map[$hook]); }

    private static function each(string $hook): iterable {
        if (empty(self::$map[$hook])) return;
        $by = self::$map[$hook]; ksort($by);
        foreach ($by as $list) foreach ($list as $item) yield $item;
    }

    public static function action(string $hook, ...$args): void {
        foreach (self::each($hook) as [$cb, $owner]) {
            $prev = self::$currentOwner; self::$currentOwner = $owner;
            try { $cb(...$args); }
            catch (\Throwable $e) { TipsterModules::report($owner, $hook, $e); }
            self::$currentOwner = $prev;
        }
    }

    public static function filter(string $hook, $value, ...$args) {
        foreach (self::each($hook) as [$cb, $owner]) {
            $prev = self::$currentOwner; self::$currentOwner = $owner;
            try { $value = $cb($value, ...$args); }
            catch (\Throwable $e) { TipsterModules::report($owner, $hook, $e); }
            self::$currentOwner = $prev;
        }
        return $value;
    }

    /** Capture what an action prints (for head/footer injection). */
    public static function capture(string $hook, ...$args): string {
        if (!self::has($hook)) return '';
        ob_start();
        try { self::action($hook, ...$args); } finally { $out = ob_get_clean(); }
        return (string)$out;
    }
}
