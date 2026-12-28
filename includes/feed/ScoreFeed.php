<?php
if (!defined('TIPSTER_ROOT')) exit;

/** API-Football (v3) client. The key is entered by the site owner in Settings and is never sent to a browser. */
class TipsterFeed {
    private static string $error = '';

    public static function configured(): bool { return trim((string)TipsterDB::getSetting('feed_api_key','')) !== ''; }
    public static function lastError(): string { return self::$error; }

    private static function get(string $path, array $query = []): ?array {
        self::$error = '';
        $base = rtrim((string)TipsterConfig::get('feed_base_url', 'https://v3.football.api-sports.io'), '/');   // overridable for tests only
        if (!function_exists('curl_init')) { self::$error = 'The PHP curl extension is missing.'; return null; }
        $ch = curl_init($base.$path.($query ? '?'.http_build_query($query) : ''));
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER=>true, CURLOPT_TIMEOUT=>20, CURLOPT_CONNECTTIMEOUT=>6,
            CURLOPT_HTTPHEADER=>['x-apisports-key: '.trim((string)TipsterDB::getSetting('feed_api_key',''))]]);
        $body = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
        $json = is_string($body) ? json_decode($body, true) : null;
        if ($code !== 200 || !is_array($json)) { self::$error = $code ? "The score provider answered with error {$code}." : 'The score provider could not be reached.'; return null; }
        if (!empty($json['errors'])) { self::$error = 'Score provider: '.implode(' ', array_map('strval', (array)$json['errors'])); return null; }
        return $json['response'] ?? null;
    }

    /** Checks the key; returns a sentence for the settings screen. */
    public static function test(): array {
        $r = self::get('/status');
        if ($r === null) return ['success'=>false, 'message'=>self::$error];
        $plan = $r['subscription']['plan'] ?? 'unknown';
        $used = $r['requests']['current'] ?? 0; $max = $r['requests']['limit_day'] ?? 0;
        return ['success'=>true, 'message'=>"Connected. Plan: {$plan}. Requests used today: {$used} of {$max}."];
    }

    private static function fixture(array $f): array {
        $pair = static fn($s) => isset($s['home'], $s['away']) ? [(int)$s['home'], (int)$s['away']] : null;
        return [
            'id'     => (int)($f['fixture']['id'] ?? 0),
            'home'   => (string)($f['teams']['home']['name'] ?? ''),
            'away'   => (string)($f['teams']['away']['name'] ?? ''),
            'league' => (string)($f['league']['name'] ?? ''),
            'country'=> (string)($f['league']['country'] ?? ''),
            'kickoff'=> (int)($f['fixture']['timestamp'] ?? 0),
            'status' => (string)($f['fixture']['status']['short'] ?? ''),
            'ft'     => $pair($f['score']['fulltime'] ?? []),     // 90 minutes, without extra time
            'ht'     => $pair($f['score']['halftime'] ?? []),
        ];
    }

    /** All matches on a day (Y-m-d, GMT), kept for 10 minutes to spare the daily request allowance. */
    public static function byDate(string $date): ?array {
        $cache = TIPSTER_STORAGE.'/tmp/fixtures-'.$date.'.json';
        if (is_file($cache) && time() - filemtime($cache) < 600) return json_decode((string)file_get_contents($cache), true);
        $r = self::get('/fixtures', ['date'=>$date, 'timezone'=>'Africa/Accra']);
        if ($r === null) return null;
        $out = array_map([self::class, 'fixture'], $r);
        @mkdir(dirname($cache), 0755, true); @file_put_contents($cache, json_encode($out));
        return $out;
    }

    public static function byIds(array $ids): array {
        $r = self::get('/fixtures', ['ids'=>implode('-', array_map('intval', $ids))]);
        return $r === null ? [] : array_map([self::class, 'fixture'], $r);
    }

    /** Match totals of corners, cards and fouls, and first-half totals when the provider sends them. */
    public static function statistics(int $id): array {
        $r = self::get('/fixtures/statistics', ['fixture'=>$id, 'half'=>'true']) ?? self::get('/fixtures/statistics', ['fixture'=>$id]);
        $sum = static function (string $field) use ($r): array {
            $out = []; $seen = [];
            foreach ((array)$r as $team) {
                $vals = [];
                foreach ((array)($team[$field] ?? []) as $s) $vals[(string)($s['type'] ?? '')] = $s['value'] ?? null;
                if (!$vals) continue;
                $row = [
                    'corners' => array_key_exists('Corner Kicks', $vals) ? (int)$vals['Corner Kicks'] : null,
                    'fouls'   => array_key_exists('Fouls', $vals) ? (int)$vals['Fouls'] : null,
                    'cards'   => array_key_exists('Yellow Cards', $vals) ? (int)$vals['Yellow Cards'] + (int)($vals['Red Cards'] ?? 0) : null,
                ];
                foreach ($row as $k => $v) if ($v !== null) { $out[$k] = ($out[$k] ?? 0) + $v; $seen[$k] = ($seen[$k] ?? 0) + 1; }
            }
            return array_filter($out, static fn($k) => $seen[$k] === 2, ARRAY_FILTER_USE_KEY);   // only when both teams reported it
        };
        return ['stats'=>$sum('statistics'), 'stats1h'=>$sum('statistics_1h')];
    }
}
