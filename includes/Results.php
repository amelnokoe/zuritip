<?php
if (!defined('TIPSTER_ROOT')) exit;

/** Records, fixed markets and automatic marking. */
class TipsterResults {
    private static function pfx(): string { return TipsterConfig::get('db_prefix','tp_'); }

    /* ── Record, counted from real results ───────────── */

    /** Percentage of tips won over the last 30 days (void and pending left out); null when none are settled. */
    public static function winRate(int $days = 30): ?int {
        $p = self::pfx();
        $r = TipsterDB::row("SELECT SUM(result='won') AS won, SUM(result IN ('won','lost')) AS settled FROM `{$p}tips` WHERE kickoff>=?",
            [date('Y-m-d 00:00:00', time() - $days * 86400)]);
        return $r && (int)$r->settled ? (int)round(100 * (int)$r->won / (int)$r->settled) : null;
    }

    /** Wins in a row, newest match first, until the first loss. */
    public static function streak(): int {
        $p = self::pfx(); $n = 0;
        foreach (TipsterDB::rows("SELECT result FROM `{$p}tips` WHERE result IN ('won','lost') ORDER BY kickoff DESC, id DESC LIMIT 200") as $r) {
            if ($r->result !== 'won') break;
            $n++;
        }
        return $n;
    }

    /* ── Fixed markets ───────────────────────────────── */

    /** key => [label, sides, needs a line]. "stat" markets need statistics from the provider. */
    public static function markets(): array {
        $ou = ['over'=>'Over', 'under'=>'Under'];
        return [
            'result'        => ['label'=>'Match result (90 min)', 'sides'=>['home'=>'Home win', 'draw'=>'Draw', 'away'=>'Away win'], 'line'=>false],
            'double_chance' => ['label'=>'Double chance', 'sides'=>['1x'=>'Home or draw', '12'=>'Home or away', 'x2'=>'Draw or away'], 'line'=>false],
            'goals_ou'      => ['label'=>'Total goals', 'sides'=>$ou, 'line'=>true],
            'btts'          => ['label'=>'Both teams to score', 'sides'=>['yes'=>'Yes', 'no'=>'No'], 'line'=>false],
            'fh_goals_ou'   => ['label'=>'1st half goals', 'sides'=>$ou, 'line'=>true],
            'corners_ou'    => ['label'=>'Total corners', 'sides'=>$ou, 'line'=>true],
            'cards_ou'      => ['label'=>'Total cards', 'sides'=>$ou, 'line'=>true],
            'fouls_ou'      => ['label'=>'Total fouls', 'sides'=>$ou, 'line'=>true],
            'fh_corners_ou' => ['label'=>'1st half corners', 'sides'=>$ou, 'line'=>true],
            'fh_cards_ou'   => ['label'=>'1st half cards', 'sides'=>$ou, 'line'=>true],
            'fh_fouls_ou'   => ['label'=>'1st half fouls', 'sides'=>$ou, 'line'=>true],
        ];
    }

    /** The wording shown to members, e.g. "Total goals: Over 2.5". */
    public static function label(string $market, string $side, ?float $line): string {
        $m = self::markets()[$market] ?? null;
        if (!$m || !isset($m['sides'][$side])) return '';
        return $m['label'].': '.$m['sides'][$side].($m['line'] && $line !== null ? ' '.rtrim(rtrim(number_format($line, 2, '.', ''), '0'), '.') : '');
    }

    private static function overUnder(?float $total, string $side, ?float $line): ?string {
        if ($total === null || $line === null) return null;
        if (abs($total - $line) < 0.001) return 'void';
        return (($total > $line) === ($side === 'over')) ? 'won' : 'lost';
    }

    /**
     * won, lost, void, or null when the data needed is missing (the tip then stays pending).
     * $d: ft=[home,away] and ht=[home,away] goals; stats and stats1h = ['corners'=>n,'cards'=>n,'fouls'=>n] match totals.
     */
    public static function settle(string $market, string $side, ?float $line, array $d): ?string {
        $ft = $d['ft'] ?? null; $ht = $d['ht'] ?? null;
        switch ($market) {
            case 'result':
            case 'double_chance':
            case 'btts':
                if (!$ft) return null;
                [$h, $a] = $ft;
                $won = $h > $a ? 'home' : ($h < $a ? 'away' : 'draw');
                if ($market === 'result') return $side === $won ? 'won' : 'lost';
                if ($market === 'btts') return (($h > 0 && $a > 0) === ($side === 'yes')) ? 'won' : 'lost';
                $ok = ['1x'=>['home','draw'], '12'=>['home','away'], 'x2'=>['draw','away']][$side] ?? null;
                return $ok ? (in_array($won, $ok, true) ? 'won' : 'lost') : null;
            case 'goals_ou':    return self::overUnder($ft ? $ft[0] + $ft[1] : null, $side, $line);
            case 'fh_goals_ou': return self::overUnder($ht ? $ht[0] + $ht[1] : null, $side, $line);
        }
        if (preg_match('/^(fh_)?(corners|cards|fouls)_ou$/', $market, $m)) {
            $v = ($d[$m[1] ? 'stats1h' : 'stats'] ?? [])[$m[2]] ?? null;
            return self::overUnder($v === null ? null : (float)$v, $side, $line);
        }
        return null;
    }

    /* ── Automatic marking ───────────────────────────── */

    /** Mark pending tips whose match has finished. Returns a short line for the log. */
    public static function run(): string {
        if (!TipsterFeed::configured()) return 'No score provider key saved.';
        $p = self::pfx();
        $rows = TipsterDB::rows("SELECT * FROM `{$p}tips` WHERE result='pending' AND fixture_id IS NOT NULL AND kickoff<? AND kickoff>? ORDER BY kickoff LIMIT 200",
            [date('Y-m-d H:i:s', time() - 100 * 60), date('Y-m-d H:i:s', time() - 7 * 86400)]);
        if (!$rows) return 'Nothing to mark.';
        $byFixture = [];
        foreach ($rows as $t) $byFixture[(int)$t->fixture_id][] = $t;
        $marked = 0; $left = 0;
        foreach (array_chunk(array_keys($byFixture), 20) as $ids) {
            foreach (TipsterFeed::byIds($ids) as $fx) {
                $tips = $byFixture[$fx['id']] ?? [];
                $void = in_array($fx['status'], ['CANC', 'ABD'], true);
                if (!$void && !in_array($fx['status'], ['FT', 'AET', 'PEN'], true)) continue;   // not finished (postponed stays pending)
                $data = ['ft'=>$fx['ft'], 'ht'=>$fx['ht']];
                foreach ($tips as $t) {
                    $stat = preg_match('/^(fh_)?(corners|cards|fouls)_ou$/', (string)$t->market);
                    if ($stat && !$void && !array_key_exists('stats', $data)) $data += TipsterFeed::statistics($fx['id']);
                    $result = $void ? 'void' : self::settle((string)$t->market, (string)$t->pick_side, $t->line === null ? null : (float)$t->line, $data);
                    if ($result === null) { $left++; continue; }
                    $set = ['result'=>$result, 'settled_by'=>'auto'];
                    if (!$void && $fx['ft']) { $set['home_score'] = $fx['ft'][0]; $set['away_score'] = $fx['ft'][1]; }
                    TipsterDB::update("{$p}tips", $set, ['id'=>$t->id, 'result'=>'pending']);   // never overwrite a result entered by hand
                    TipsterDB::audit('tip.auto_result', "tip #{$t->id} {$result}");
                    $marked++;
                }
            }
        }
        return "Marked {$marked} tip(s)".($left ? ", {$left} need marking by hand" : '').'.';
    }
}
