<?php
if (!defined('TIPSTER_ROOT')) exit;

class TipsterDB {
    private static ?PDO $pdo = null;

    public static function connect(): PDO {
        if (self::$pdo) return self::$pdo;
        $c = TipsterConfig::all();
        $host = $c['db_host'] ?? 'localhost'; $port = '';
        if (strpos($host, ':') !== false && strpos($host, '/') === false) { [$host, $port] = explode(':', $host, 2); }
        $dsn = "mysql:host={$host};".($port !== '' ? "port={$port};" : '')."dbname={$c['db_name']};charset=utf8mb4";
        self::$pdo = new PDO($dsn, $c['db_user'], $c['db_pass'], [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_OBJ,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
        self::$pdo->exec("SET time_zone = '+00:00'");
        return self::$pdo;
    }

    public static function pdo(): PDO { return self::connect(); }

    public static function query(string $sql, array $params = []): PDOStatement {
        $st = self::pdo()->prepare($sql);
        $st->execute($params);
        return $st;
    }

    public static function row(string $sql, array $p = []): ?object {
        return self::query($sql, $p)->fetch() ?: null;
    }

    public static function rows(string $sql, array $p = []): array {
        return self::query($sql, $p)->fetchAll();
    }

    public static function val(string $sql, array $p = []) {
        return self::query($sql, $p)->fetchColumn();
    }

    public static function insert(string $table, array $data): int {
        $cols = implode(',', array_map(fn($k) => "`$k`", array_keys($data)));
        $phs  = implode(',', array_fill(0, count($data), '?'));
        self::query("INSERT INTO `$table` ($cols) VALUES ($phs)", array_values($data));
        return (int)self::pdo()->lastInsertId();
    }

    public static function update(string $table, array $data, array $where): int {
        $set   = implode(',', array_map(fn($k) => "`$k`=?", array_keys($data)));
        $cond  = implode(' AND ', array_map(fn($k) => "`$k`=?", array_keys($where)));
        $st = self::query("UPDATE `$table` SET $set WHERE $cond",
            [...array_values($data), ...array_values($where)]);
        return $st->rowCount();
    }

    public static function delete(string $table, array $where): int {
        $cond = implode(' AND ', array_map(fn($k) => "`$k`=?", array_keys($where)));
        $st = self::query("DELETE FROM `$table` WHERE $cond", array_values($where));
        return $st->rowCount();
    }

    /* ── Table creation (delegates to the versioned migrator) ── */
    public static function createTables(): void { TipsterMigrator::run(); }

    public static function audit(string $action, string $detail = ''): void {
        try {
            $p = TipsterConfig::get('db_prefix','tp_');
            $u = class_exists('TipsterAuth') ? TipsterAuth::currentUser() : null;
            self::insert("{$p}audit_log", ['user_id'=>$u ? $u->id : null, 'action'=>$action, 'detail'=>substr($detail,0,2000), 'ip'=>tp_client_ip(), 'created_at'=>tp_now()]);
        } catch (\Throwable $e) {}
    }

    /* ── Settings helpers ───────────────────────────── */
    public static function getSetting(string $key, $default = null) {
        $p = TipsterConfig::get('db_prefix', 'tp_');
        try {
            $r = self::row("SELECT `value` FROM `{$p}settings` WHERE `key`=?", [$key]);
            return $r ? $r->value : $default;
        } catch (\Exception $e) { return $default; }
    }

    public static function setSetting(string $key, $value): void {
        $p = TipsterConfig::get('db_prefix', 'tp_');
        self::query(
            "INSERT INTO `{$p}settings` (`key`,`value`) VALUES (?,?) ON DUPLICATE KEY UPDATE `value`=?",
            [$key, $value, $value]
        );
    }

    public static function getSettings(array $keys): array {
        $p = TipsterConfig::get('db_prefix', 'tp_');
        $phs = implode(',', array_fill(0, count($keys), '?'));
        $rows = self::rows("SELECT `key`,`value` FROM `{$p}settings` WHERE `key` IN ($phs)", $keys);
        $out = [];
        foreach ($rows as $r) $out[$r->key] = $r->value;
        return $out;
    }

    /* ── Seed leagues ───────────────────────────────── */
    public static function seedLeagues(): void {
        $p = TipsterConfig::get('db_prefix', 'tp_');
        $existing = (int)self::val("SELECT COUNT(*) FROM `{$p}leagues`");
        if ($existing > 0) return;

        $leagues = [
            ['Ghana Premier League','gpl','Africa','football'],
            ['Nigeria Pro League','npfl','Africa','football'],
            ['South Africa PSL','sa-psl','Africa','football'],
            ['Egypt Premier','egypt-pl','Africa','football'],
            ['Morocco Botola','botola','Africa','football'],
            ['CAF Champions','caf-cl','Africa','football'],
            ['AFCON','afcon','Africa','football'],
            ['Kenya Premier','kpl','Africa','football'],
            ['Tanzania Premier','tpl','Africa','football'],
            ['Ivory Coast L1','ivory-l1','Africa','football'],
            ['Premier League','premier-league','England','football'],
            ['Championship','championship','England','football'],
            ['FA Cup','fa-cup','England','football'],
            ['La Liga','la-liga','Spain','football'],
            ['Segunda','segunda','Spain','football'],
            ['Bundesliga','bundesliga','Germany','football'],
            ['Serie A','serie-a','Italy','football'],
            ['Ligue 1','ligue-1','France','football'],
            ['Primeira Liga','primeira-liga','Portugal','football'],
            ['Eredivisie','eredivisie','Netherlands','football'],
            ['Super Lig','super-lig','Turkey','football'],
            ['UEFA Champions League','ucl','Europe','football'],
            ['UEFA Europa League','uel','Europe','football'],
            ['Nations League','nations-league','World','football'],
            ['MLS','mls','Americas','football'],
            ['Copa Libertadores','libertadores','Americas','football'],
            ['Brazilian Serie A','brazil-a','Americas','football'],
            ['FIFA World Cup','world-cup','World','football'],
            ['NBA','nba','Basketball','basketball'],
            ['EuroLeague','euroleague','Basketball','basketball'],
            ['NCAA Basketball','ncaa-bball','Basketball','basketball'],
            ['NBL Australia','nbl','Basketball','basketball'],
            ['Ghana Basketball League','gbl','Basketball','basketball'],
            ['Nigeria Basketball League','nibl','Basketball','basketball'],
            ['BAL Africa','bal','Basketball','basketball'],
            ['FIBA World Cup','fiba-worldcup','Basketball','basketball'],
        ];
        $i = 0;
        foreach ($leagues as $l) {
            self::query(
                "INSERT IGNORE INTO `{$p}leagues` (`name`,`slug`,`region`,`sport`,`sort_order`) VALUES (?,?,?,?,?)",
                [$l[0],$l[1],$l[2],$l[3],$i++]
            );
        }
    }
}
