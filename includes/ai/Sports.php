<?php
if (!defined('TIPSTER_ROOT')) exit;

/**
 * Verified match data from API-Sports (football and basketball share one key).
 * The AI is only ever given what comes back from here.
 */
class TipsterAiSports {
    private static string $error = '';
    public static function configured(): bool { return trim((string)TipsterDB::getSetting('feed_api_key','')) !== ''; }
    public static function lastError(): string { return self::$error; }

    private static function get(string $sport, string $path, array $query, int $ttl): ?array {
        self::$error = '';
        $cache = TIPSTER_STORAGE.'/tmp/ai-'.md5($sport.$path.http_build_query($query)).'.json';
        if ($ttl && is_file($cache) && time() - filemtime($cache) < $ttl) return json_decode((string)file_get_contents($cache), true);
        $base = $sport === 'basketball'
            ? (string)TipsterConfig::get('basketball_base_url', 'https://v1.basketball.api-sports.io')
            : (string)TipsterConfig::get('feed_base_url', 'https://v3.football.api-sports.io');
        $ch = curl_init(rtrim($base,'/').$path.($query ? '?'.http_build_query($query) : ''));
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER=>true, CURLOPT_TIMEOUT=>20, CURLOPT_CONNECTTIMEOUT=>6,
            CURLOPT_HTTPHEADER=>['x-apisports-key: '.trim((string)TipsterDB::getSetting('feed_api_key',''))]]);
        $body = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
        $j = is_string($body) ? json_decode($body, true) : null;
        if ($code !== 200 || !is_array($j)) { self::$error = $code ? "The match data service answered with error $code." : 'The match data service could not be reached.'; return null; }
        if (!empty($j['errors'])) { self::$error = 'Match data service: '.implode(' ', array_map('strval', (array)$j['errors'])); return null; }
        $out = $j['response'] ?? [];
        @mkdir(dirname($cache), 0755, true); @file_put_contents($cache, json_encode($out));
        return $out;
    }

    public static function test(): array {
        $r = self::get('football', '/status', [], 0);
        return $r === null ? ['success'=>false, 'message'=>self::$error] : ['success'=>true, 'message'=>'Match data key works. Plan: '.($r['subscription']['plan'] ?? 'unknown').'.'];
    }

    /** Matches on a day, in one shape for both sports. */
    public static function fixtures(string $sport, string $date, int $ttl = 1800): array {
        $r = self::get($sport, $sport === 'basketball' ? '/games' : '/fixtures', ['date'=>$date, 'timezone'=>'Africa/Accra'], $ttl) ?? [];
        $out = [];
        foreach ($r as $f) {
            $bb = $sport === 'basketball';
            $g = $bb ? $f : ($f['fixture'] ?? []);
            $hs = $bb ? ($f['scores']['home']['total'] ?? null) : ($f['score']['fulltime']['home'] ?? null);
            $as = $bb ? ($f['scores']['away']['total'] ?? null) : ($f['score']['fulltime']['away'] ?? null);
            $status = (string)($g['status']['short'] ?? '');
            $out[] = [
                'id'=>(int)($g['id'] ?? 0), 'sport'=>$sport,
                'home'=>(string)($f['teams']['home']['name'] ?? ''), 'away'=>(string)($f['teams']['away']['name'] ?? ''),
                'homeId'=>(int)($f['teams']['home']['id'] ?? 0), 'awayId'=>(int)($f['teams']['away']['id'] ?? 0),
                'league'=>(string)($f['league']['name'] ?? ''), 'leagueId'=>(int)($f['league']['id'] ?? 0), 'season'=>$f['league']['season'] ?? null,
                'country'=>(string)($f['country']['name'] ?? $f['league']['country'] ?? ''),
                'kickoff'=>(int)($g['timestamp'] ?? 0), 'status'=>$status,
                'score'=>in_array($status, ['FT','AET','PEN','AOT'], true) && $hs !== null && $as !== null ? [(int)$hs, (int)$as] : null,
            ];
        }
        return $out;
    }

    /** Form, head to head and injuries for one match, trimmed so the AI gets facts and not clutter. */
    public static function details(array $f): ?array {
        $line = static fn(array $g, string $h, string $a) => substr((string)($g['fixture']['date'] ?? $g['date'] ?? ''), 0, 10).' '.($g['teams']['home']['name'] ?? '').' '.$h.'-'.$a.' '.($g['teams']['away']['name'] ?? '');
        if ($f['sport'] === 'basketball') {
            $out = [];
            $h2h = self::get('basketball', '/games', ['h2h'=>$f['homeId'].'-'.$f['awayId']], 21600);
            foreach (array_slice(array_reverse((array)$h2h), 0, 8) as $g) if (isset($g['scores']['home']['total'])) $out['head_to_head'][] = $line($g, (string)$g['scores']['home']['total'], (string)$g['scores']['away']['total']);
            foreach (['home'=>$f['homeId'], 'away'=>$f['awayId']] as $side=>$team) {
                $games = $f['season'] ? self::get('basketball', '/games', ['team'=>$team, 'league'=>$f['leagueId'], 'season'=>$f['season']], 21600) : null;
                $done = array_values(array_filter((array)$games, static fn($g) => isset($g['scores']['home']['total'])));
                foreach (array_slice($done, -6) as $g) $out[$side.'_recent'][] = $line($g, (string)$g['scores']['home']['total'], (string)$g['scores']['away']['total']);
            }
            return $out ?: null;
        }
        $r = self::get('football', '/predictions', ['fixture'=>$f['id']], 21600);
        $p = $r[0] ?? null;
        if (!$p) return null;
        $out = ['comparison'=>$p['comparison'] ?? null];
        foreach (['home','away'] as $side) {
            $t = $p['teams'][$side] ?? [];
            $out[$side] = ['form'=>substr((string)($t['league']['form'] ?? ''), -10), 'last_5'=>$t['last_5'] ?? null,
                           'record'=>$t['league']['fixtures'] ?? null, 'goals'=>['for'=>$t['league']['goals']['for']['average'] ?? null, 'against'=>$t['league']['goals']['against']['average'] ?? null]];
        }
        foreach (array_slice((array)($p['h2h'] ?? []), 0, 8) as $g) $out['head_to_head'][] = $line($g, (string)($g['goals']['home'] ?? '?'), (string)($g['goals']['away'] ?? '?'));
        foreach (array_slice((array)self::get('football', '/injuries', ['fixture'=>$f['id']], 21600), 0, 20) as $i) $out['unavailable'][] = ($i['team']['name'] ?? '').': '.($i['player']['name'] ?? '').' ('.($i['player']['reason'] ?? '').')';
        return $out;
    }

    private static function words(string $name): array {
        $n = strtolower((string)(function_exists('iconv') ? @iconv('UTF-8', 'ASCII//TRANSLIT', $name) : $name));
        $w = preg_split('/[^a-z0-9]+/', $n, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        return array_values(array_diff($w, ['fc','cf','afc','sc','ac','the','club']));
    }
    public static function sameTeam(string $a, string $b): bool {
        $x = implode(' ', self::words($a)); $y = implode(' ', self::words($b));
        if ($x === '' || $y === '') return false;
        if ($x === $y) return true;
        similar_text($x, $y, $pct);
        return $pct >= 80 || (strlen(min($x,$y)) >= 4 && (strpos(" $x ", " $y ") !== false || strpos(" $y ", " $x ") !== false));
    }
    /** True when a sentence names this team. */
    public static function mentions(string $text, string $team): bool {
        $t = ' '.implode(' ', self::words($text)).' '; $w = self::words($team);
        if (!$w) return false;
        if (strpos($t, ' '.implode(' ', $w).' ') !== false) return true;
        return strlen($w[0]) >= 5 && !in_array($w[0], ['united','city','real','athletic','sporting'], true) && strpos($t, ' '.$w[0].' ') !== false;
    }

    public static function find(string $sport, string $home, string $away, int $kickoff): ?array {
        foreach (self::fixtures($sport, date('Y-m-d', $kickoff)) as $f) if (self::sameTeam($f['home'], $home) && self::sameTeam($f['away'], $away)) return $f;
        return null;
    }
}
