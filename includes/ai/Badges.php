<?php
if (!defined('TIPSTER_ROOT')) exit;

/**
 * Team badges from the match data service, copied to this site once and served from here.
 * The badges belong to the clubs; they are shown only to identify the team, and can be switched off.
 */
class TipsterBadges {
    const DIR = 'public/img/teams';
    /** How the tipster might write a name the data service spells differently. */
    const ALIASES = ['man united'=>'manchester united', 'man utd'=>'manchester united', 'man city'=>'manchester city', 'psg'=>'paris saint germain', 'spurs'=>'tottenham', 'bayern'=>'bayern munchen', 'bayern munich'=>'bayern munchen', 'atletico'=>'atletico madrid', 'newcastle utd'=>'newcastle', 'nottm forest'=>'nottingham forest'];
    private static ?array $map = null;

    public static function on(): bool { return TipsterDB::getSetting('ai_badges','1') !== '0'; }
    private static function table(): string { return TipsterAi::p().'team_badges'; }
    private static function migrate(): void {
        if (TipsterDB::getSetting('badge_db_version','') === '1') return;
        TipsterDB::query("CREATE TABLE IF NOT EXISTS `".self::table()."` (sport VARCHAR(12) NOT NULL, name_key VARCHAR(120) NOT NULL, team_id INT NOT NULL DEFAULT 0, checked_at DATETIME NOT NULL, PRIMARY KEY (sport, name_key)) DEFAULT CHARSET=utf8mb4");
        TipsterDB::setSetting('badge_db_version', '1');
    }

    private static function key(string $name): string {
        $k = implode(' ', TipsterAiSports::words($name));
        return mb_substr(self::ALIASES[$k] ?? $k, 0, 120);
    }

    /** Address of a team's badge on this site, or null. Never makes a request. */
    public static function url(string $sport, string $team): ?string {
        if (!self::on()) return null;
        $sport = $sport === 'basketball' ? 'basketball' : 'football';
        if (self::$map === null) {
            self::$map = [];
            if (TipsterDB::getSetting('badge_db_version','') === '1')
                foreach (TipsterDB::rows("SELECT sport, name_key, team_id FROM `".self::table()."` WHERE team_id>0") as $r) self::$map[$r->sport.'|'.$r->name_key] = (int)$r->team_id;
        }
        $id = self::$map[$sport.'|'.self::key($team)] ?? 0;
        return $id && is_file(TIPSTER_ROOT.'/'.self::DIR."/$sport-$id.png") ? tp_url(self::DIR."/$sport-$id.png") : null;
    }

    /** A small badge to sit beside a team's name on the website. */
    public static function img(string $sport, string $team, int $size = 20): string {
        $u = self::url($sport, $team);
        return $u ? '<img src="'.htmlspecialchars($u, ENT_QUOTES).'" alt="" width="'.$size.'" height="'.$size.'" loading="lazy" style="display:inline-block;object-fit:contain;vertical-align:middle;margin-right:5px">' : '';
    }

    /** Finds badges for teams on recent picks. A few at a time, each looked up only once. */
    public static function sync(int $most = 8): int {
        if (!self::on() || !TipsterAiSports::configured()) return 0;
        self::migrate(); TipsterAi::migrate();
        $p = TipsterAi::p();
        $rows = TipsterDB::rows("SELECT sport, home, away, kickoff FROM `{$p}tips` WHERE kickoff>? ORDER BY kickoff DESC LIMIT 120", [date('Y-m-d H:i:s', time() - 14 * 86400)]);
        $rows = array_merge($rows, TipsterDB::rows("SELECT sport, home, away, kickoff FROM `{$p}ai_picks` WHERE kind='pick' AND kickoff>? ORDER BY kickoff DESC LIMIT 60", [date('Y-m-d H:i:s', time() - 3 * 86400)]));
        $done = []; $found = 0;
        foreach ($rows as $r) foreach (['home','away'] as $side) {
            $sport = $r->sport === 'basketball' ? 'basketball' : 'football';
            $key = self::key((string)$r->$side);
            if (strlen($key) < 3 || isset($done[$sport.'|'.$key])) continue;
            $done[$sport.'|'.$key] = 1;
            $had = TipsterDB::row("SELECT team_id, checked_at FROM `".self::table()."` WHERE sport=? AND name_key=?", [$sport, $key]);
            // A team that was not found is tried again a week later.
            if ($had && ($had->team_id > 0 || strtotime($had->checked_at) > time() - 7 * 86400)) continue;
            if ($most-- <= 0) return $found;
            $team = null;
            $when = (int)strtotime((string)$r->kickoff);
            if ($when && abs($when - time()) < 2 * 86400) {
                $f = TipsterAiSports::find($sport, (string)$r->home, (string)$r->away, $when);
                if ($f) $team = ['id'=>$f[$side.'Id'], 'logo'=>$f[$side.'Logo']];
            }
            if (!$team) {
                $results = TipsterAiSports::teams($sport, $key);
                // Not being able to ask is different from not finding the team.
                if ($results === null) continue;
                $team = self::best($results, $key);
            }
            $id = $team && self::keep($sport, (int)$team['id'], (string)$team['logo']) ? (int)$team['id'] : 0;
            TipsterDB::query("REPLACE INTO `".self::table()."` (sport, name_key, team_id, checked_at) VALUES (?,?,?,?)", [$sport, $key, $id, tp_now()]);
            if ($id) $found++;
        }
        self::$map = null;
        return $found;
    }

    /** The exact name wins (oldest entry first), otherwise the closest one that reads as the same team. */
    private static function best(array $results, string $key): ?array {
        usort($results, static fn($a, $b) => [strlen($a['name']), $a['id']] <=> [strlen($b['name']), $b['id']]);
        foreach ($results as $t) if (self::key($t['name']) === $key) return $t;
        foreach ($results as $t) if (!preg_match('/\b(w|women|u\d\d|ii|b)$/i', $t['name']) && TipsterAiSports::sameTeam($t['name'], $key)) return $t;
        return null;
    }

    /** Copies a badge here. Badge downloads do not count against the daily requests. */
    private static function keep(string $sport, int $id, string $url): bool {
        if ($id <= 0) return false;
        $file = TIPSTER_ROOT.'/'.self::DIR."/$sport-$id.png";
        if (is_file($file)) return true;
        $from = (string)TipsterConfig::get('badge_host', 'https://media.api-sports.io/');
        if (strpos($url, $from) !== 0 || !function_exists('curl_init')) return false;
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER=>true, CURLOPT_TIMEOUT=>15, CURLOPT_CONNECTTIMEOUT=>6]);
        $body = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
        if ($code !== 200 || !is_string($body) || strlen($body) > 500000 || strncmp($body, "\x89PNG", 4) !== 0) return false;
        @mkdir(dirname($file), 0755, true);
        return @file_put_contents($file, $body) !== false;
    }
}
