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

    /* The free plan allows 100 requests a day, so every one is counted, cached and capped. */
    public static function budget(): int { return TipsterAi::int('ai_match_budget', 80); }
    public static function used(): int {
        [$day, $n] = array_pad(explode('|', (string)TipsterDB::getSetting('ai_match_day','')), 2, 0);
        return $day === gmdate('Y-m-d') ? (int)$n : 0;
    }
    private static function spentUp(): bool {
        [$day, $left] = array_pad(explode('|', (string)TipsterDB::getSetting('ai_match_left','')), 2, 99);
        // The service's own count covers anything else using the same key.
        return self::used() >= self::budget() || ($day === gmdate('Y-m-d') && (int)$left <= 3);
    }

    private static function get(string $sport, string $path, array $query, int $ttl): ?array {
        self::$error = '';
        $cache = TIPSTER_STORAGE.'/tmp/ai-'.md5($sport.$path.http_build_query($query)).'.json';
        $saved = static fn(): ?array => is_file($cache) ? json_decode((string)file_get_contents($cache), true) : null;
        if ($ttl && is_file($cache) && time() - filemtime($cache) < $ttl) return $saved();
        // A refused or failed request is not asked again for a while either.
        $bad = $cache.'.err';
        if ($ttl && is_file($bad) && time() < filemtime($bad)) { self::$error = (string)file_get_contents($bad); return $saved(); }
        $counts = $path !== '/status';
        if ($counts) {
            if (self::spentUp()) { self::$error = 'Today’s match data requests are used up.'; return $saved(); }
            TipsterDB::setSetting('ai_match_day', gmdate('Y-m-d').'|'.(self::used() + 1));
        }
        $base = $sport === 'basketball'
            ? (string)TipsterConfig::get('basketball_base_url', 'https://v1.basketball.api-sports.io')
            : (string)TipsterConfig::get('feed_base_url', 'https://v3.football.api-sports.io');
        $left = null;
        $ch = curl_init(rtrim($base,'/').$path.($query ? '?'.http_build_query($query) : ''));
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER=>true, CURLOPT_TIMEOUT=>20, CURLOPT_CONNECTTIMEOUT=>6,
            CURLOPT_HTTPHEADER=>['x-apisports-key: '.trim((string)TipsterDB::getSetting('feed_api_key',''))],
            CURLOPT_HEADERFUNCTION=>static function ($c, $line) use (&$left) { if (stripos($line, 'x-ratelimit-requests-remaining:') === 0) $left = (int)trim(substr($line, 31)); return strlen($line); }]);
        $body = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
        if ($counts && $left !== null) TipsterDB::setSetting('ai_match_left', gmdate('Y-m-d').'|'.$left);
        $j = is_string($body) ? json_decode($body, true) : null;
        $refused = is_array($j) && !empty($j['errors']);
        if ($code !== 200 || !is_array($j) || $refused) {
            self::$error = $refused ? 'Match data service: '.implode(' ', array_map('strval', (array)$j['errors']))
                : ($code ? "The match data service answered with error $code." : 'The match data service could not be reached.');
            if ($ttl) { @mkdir(dirname($bad), 0755, true); @file_put_contents($bad, self::$error); @touch($bad, time() + ($refused ? 6 * 3600 : 600)); }
            return $saved();
        }
        $out = $j['response'] ?? [];
        @mkdir(dirname($cache), 0755, true); @file_put_contents($cache, json_encode($out)); @unlink($bad);
        return $out;
    }

    /** Old answers are only clutter. */
    public static function tidy(): void {
        foreach ((array)glob(TIPSTER_STORAGE.'/tmp/ai-*.json*') as $f) if (filemtime($f) < time() - 3 * 86400) @unlink($f);
    }

    public static function test(): array {
        $r = self::get('football', '/status', [], 0);
        return $r === null ? ['success'=>false, 'message'=>self::$error]
            : ['success'=>true, 'message'=>'Match data key works. Plan: '.($r['subscription']['plan'] ?? 'unknown').', '.($r['requests']['current'] ?? '?').' of '.($r['requests']['limit_day'] ?? '?').' requests used today.'];
    }

    /** Matches on a day, in one shape for both sports. */
    public static function fixtures(string $sport, string $date, int $ttl = 0): array {
        // Today's list barely changes through the day, and tomorrow's even less.
        $ttl = $ttl ?: ($date < date('Y-m-d') ? 3600 : ($date === date('Y-m-d') ? 4 * 3600 : 8 * 3600));
        $r = self::get($sport, $sport === 'basketball' ? '/games' : '/fixtures', ['date'=>$date, 'timezone'=>'Africa/Accra'], $ttl) ?? [];
        $out = [];
        foreach ($r as $f) {
            $bb = $sport === 'basketball';
            $g = $bb ? $f : ($f['fixture'] ?? []);
            $hs = $bb ? ($f['scores']['home']['total'] ?? null) : ($f['score']['fulltime']['home'] ?? null);
            $as = $bb ? ($f['scores']['away']['total'] ?? null) : ($f['score']['fulltime']['away'] ?? null);
            $status = (string)($g['status']['short'] ?? '');
            $periods = [];
            foreach ($bb ? ['q1'=>'quarter_1','q2'=>'quarter_2','q3'=>'quarter_3','q4'=>'quarter_4'] : ['ht'=>'halftime'] as $key => $from) {
                $ph = $bb ? ($f['scores']['home'][$from] ?? null) : ($f['score'][$from]['home'] ?? null);
                $pa = $bb ? ($f['scores']['away'][$from] ?? null) : ($f['score'][$from]['away'] ?? null);
                if ($ph !== null && $pa !== null) $periods[$key] = [(int)$ph, (int)$pa];
            }
            if (isset($periods['q1'], $periods['q2'])) $periods['ht'] = [$periods['q1'][0] + $periods['q2'][0], $periods['q1'][1] + $periods['q2'][1]];
            $out[] = [
                'id'=>(int)($g['id'] ?? 0), 'sport'=>$sport,
                'home'=>(string)($f['teams']['home']['name'] ?? ''), 'away'=>(string)($f['teams']['away']['name'] ?? ''),
                'homeId'=>(int)($f['teams']['home']['id'] ?? 0), 'awayId'=>(int)($f['teams']['away']['id'] ?? 0),
                'league'=>(string)($f['league']['name'] ?? ''), 'leagueId'=>(int)($f['league']['id'] ?? 0), 'season'=>$f['league']['season'] ?? null,
                'country'=>(string)($f['country']['name'] ?? $f['league']['country'] ?? ''),
                'homeLogo'=>(string)($f['teams']['home']['logo'] ?? ''), 'awayLogo'=>(string)($f['teams']['away']['logo'] ?? ''),
                'kickoff'=>(int)($g['timestamp'] ?? 0), 'status'=>$status,
                'periods'=>$periods,
                'score'=>in_array($status, ['FT','AET','PEN','AOT'], true) && $hs !== null && $as !== null ? [(int)$hs, (int)$as] : null,
            ];
        }
        return $out;
    }

    /** Teams matching a name, or null when the service could not be asked. */
    public static function teams(string $sport, string $search): ?array {
        $r = self::get($sport, '/teams', ['search'=>$search], 86400);
        if ($r === null) return null;
        return array_map(static function ($t) { $t = $t['team'] ?? $t; return ['id'=>(int)($t['id'] ?? 0), 'name'=>(string)($t['name'] ?? ''), 'logo'=>(string)($t['logo'] ?? '')]; }, $r);
    }

    /** Form and head to head for one match, trimmed so the AI gets facts and not clutter. Team news comes from web search. */
    public static function details(array $f): ?array {
        $line = static fn(array $g, string $h, string $a) => substr((string)($g['fixture']['date'] ?? $g['date'] ?? ''), 0, 10).' '.($g['teams']['home']['name'] ?? '').' '.$h.'-'.$a.' '.($g['teams']['away']['name'] ?? '');
        if ($f['sport'] === 'basketball') {
            $out = [];
            $h2h = self::get('basketball', '/games', ['h2h'=>$f['homeId'].'-'.$f['awayId']], 86400);
            foreach (array_slice(array_reverse((array)$h2h), 0, 8) as $g) if (isset($g['scores']['home']['total'])) $out['head_to_head'][] = $line($g, (string)$g['scores']['home']['total'], (string)$g['scores']['away']['total']);
            foreach (['home'=>$f['homeId'], 'away'=>$f['awayId']] as $side=>$team) {
                $games = $f['season'] ? self::get('basketball', '/games', ['team'=>$team, 'league'=>$f['leagueId'], 'season'=>$f['season']], 86400) : null;
                $done = array_values(array_filter((array)$games, static fn($g) => isset($g['scores']['home']['total'])));
                foreach (array_slice($done, -6) as $g) $out[$side.'_recent'][] = $line($g, (string)$g['scores']['home']['total'], (string)$g['scores']['away']['total']);
            }
            return $out ?: null;
        }
        $r = self::get('football', '/predictions', ['fixture'=>$f['id']], 86400);
        $p = $r[0] ?? null;
        if (!$p) return null;
        $out = ['comparison'=>$p['comparison'] ?? null];
        foreach (['home','away'] as $side) {
            $t = $p['teams'][$side] ?? [];
            $out[$side] = ['form'=>substr((string)($t['league']['form'] ?? ''), -10), 'last_5'=>$t['last_5'] ?? null,
                           'record'=>$t['league']['fixtures'] ?? null, 'goals'=>['for'=>$t['league']['goals']['for']['average'] ?? null, 'against'=>$t['league']['goals']['against']['average'] ?? null]];
        }
        foreach (array_slice((array)($p['h2h'] ?? []), 0, 8) as $g) $out['head_to_head'][] = $line($g, (string)($g['goals']['home'] ?? '?'), (string)($g['goals']['away'] ?? '?'));
        return $out;
    }

    public static function words(string $name): array {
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
