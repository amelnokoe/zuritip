<?php
if (!defined('TIPSTER_ROOT')) exit;

/** AI tables, switches, limits and who may see what. Keeps its own schema version so it never clashes with the site's upgrades. */
class TipsterAi {
    const SCHEMA = 1;

    public static function p(): string { return TipsterConfig::get('db_prefix','tp_'); }

    public static function migrate(): void {
        static $done = false;
        if ($done) return;
        $done = true;
        if ((int)TipsterDB::getSetting('ai_db_version', 0) >= self::SCHEMA) return;
        $p = self::p(); $e = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4';
        TipsterDB::query("CREATE TABLE IF NOT EXISTS `{$p}ai_picks` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT, `kind` varchar(10) NOT NULL, `tip_id` bigint(20) DEFAULT NULL, `owner_id` bigint(20) NOT NULL DEFAULT 0,
  `sport` varchar(20) NOT NULL DEFAULT 'football', `fixture_id` bigint(20) NOT NULL DEFAULT 0, `home` varchar(120) NOT NULL, `away` varchar(120) NOT NULL, `league` varchar(120) NOT NULL DEFAULT '',
  `kickoff` datetime NOT NULL, `market` varchar(20) NOT NULL DEFAULT '', `line` decimal(6,2) NOT NULL DEFAULT 0, `pick` varchar(160) NOT NULL DEFAULT '',
  `probability` int(11) NOT NULL DEFAULT 0, `reason` text, `model` varchar(60) NOT NULL DEFAULT '', `hidden` tinyint(1) NOT NULL DEFAULT 0, `edited` tinyint(1) NOT NULL DEFAULT 0,
  `result` varchar(10) NOT NULL DEFAULT 'pending', `created_at` datetime NOT NULL, PRIMARY KEY (`id`), KEY `kind` (`kind`,`owner_id`,`kickoff`), KEY `tip_id` (`tip_id`)) $e");
        TipsterDB::query("CREATE TABLE IF NOT EXISTS `{$p}ai_usage` (`id` bigint(20) NOT NULL AUTO_INCREMENT, `user_id` bigint(20) NOT NULL, `kind` varchar(10) NOT NULL,
  `tokens_in` int(11) NOT NULL DEFAULT 0, `tokens_out` int(11) NOT NULL DEFAULT 0, `created_at` datetime NOT NULL, PRIMARY KEY (`id`), KEY `user_id` (`user_id`,`kind`,`created_at`)) $e");
        TipsterDB::query("CREATE TABLE IF NOT EXISTS `{$p}ai_messages` (`id` bigint(20) NOT NULL AUTO_INCREMENT, `user_id` bigint(20) NOT NULL, `role` varchar(10) NOT NULL,
  `content` text NOT NULL, `created_at` datetime NOT NULL, PRIMARY KEY (`id`), KEY `user_id` (`user_id`,`id`)) $e");
        TipsterDB::setSetting('ai_db_version', self::SCHEMA);
    }

    /* ── Settings ─────────────────────────────────────── */
    public static function int(string $key, int $default): int { $v = TipsterDB::getSetting($key, ''); return $v === '' || $v === null ? $default : max(0, (int)$v); }
    public static function period(string $key): string { $v = (string)TipsterDB::getSetting($key, 'day'); return in_array($v, ['week','month'], true) ? $v : 'day'; }
    public static function on(): bool { return TipsterDB::getSetting('ai_enabled','0') === '1'; }
    public static function ready(): bool { return self::on() && TipsterAiClient::key() !== '' && TipsterAiSports::configured(); }
    public static function sports(): array { return TipsterDB::getSetting('ai_basketball','0') === '1' ? ['football','basketball'] : ['football']; }
    /** League numbers from the data service, most important first. */
    public static function leagues(string $sport): array {
        $v = (string)TipsterDB::getSetting($sport === 'basketball' ? 'ai_basketball_leagues' : 'ai_leagues', '');
        if ($v === '') $v = $sport === 'basketball' ? '12' : '39,2,140,135,78,61,3,570';
        return array_values(array_filter(array_map('intval', explode(',', $v))));
    }

    /* ── Limits ───────────────────────────────────────── */
    private static function since(string $period): string {
        if ($period === 'month') return date('Y-m-01 00:00:00');
        if ($period === 'week') return date('Y-m-d 00:00:00', strtotime('monday this week'));
        return date('Y-m-d 00:00:00');
    }
    /** @return array{used:int,limit:int,period:string} $kind is 'generate' or 'chat' */
    public static function allowance(int $uid, string $kind): array {
        self::migrate();
        $period = self::period($kind === 'chat' ? 'ai_chat_period' : 'ai_gen_period');
        $limit = self::int($kind === 'chat' ? 'ai_chat_limit' : 'ai_gen_limit', $kind === 'chat' ? 20 : 5);
        $used = (int)TipsterDB::val("SELECT COUNT(*) FROM `".self::p()."ai_usage` WHERE user_id=? AND kind=? AND created_at>=?", [$uid, $kind, self::since($period)]);
        return ['used'=>min($used, $limit), 'limit'=>$limit, 'period'=>$period];
    }
    public static function monthUsed(): int { self::migrate(); return (int)TipsterDB::val("SELECT COUNT(*) FROM `".self::p()."ai_usage` WHERE created_at>=?", [self::since('month')]); }

    /**
     * Takes one use before the AI is called, so many requests at once cannot get past a limit.
     * Returns the row id, or a sentence saying why not. $uid 0 is the automation.
     */
    public static function take(int $uid, string $kind) {
        self::migrate();
        $p = self::p();
        $id = TipsterDB::insert("{$p}ai_usage", ['user_id'=>$uid, 'kind'=>$kind, 'created_at'=>tp_now()]);
        $why = '';
        if ((int)TipsterDB::val("SELECT COUNT(*) FROM `{$p}ai_usage` WHERE created_at>=? AND id<=?", [self::since('month'), $id]) > self::int('ai_month_cap', 2000)) $why = 'The AI has reached its limit for this month.';
        elseif ($uid) {
            $period = self::period($kind === 'chat' ? 'ai_chat_period' : 'ai_gen_period');
            $limit = self::int($kind === 'chat' ? 'ai_chat_limit' : 'ai_gen_limit', $kind === 'chat' ? 20 : 5);
            if ((int)TipsterDB::val("SELECT COUNT(*) FROM `{$p}ai_usage` WHERE user_id=? AND kind=? AND created_at>=? AND id<=?", [$uid, $kind, self::since($period), $id]) > $limit)
                $why = 'You have used all '.$limit.($kind === 'chat' ? ' messages' : ' generations').' for this '.$period.'.';
        }
        if ($why !== '') { self::giveBack($id); return $why; }
        return $id;
    }
    public static function giveBack(int $id): void { TipsterDB::delete(self::p().'ai_usage', ['id'=>$id]); }
    public static function spent(int $id, int $in, int $out): void { TipsterDB::update(self::p().'ai_usage', ['tokens_in'=>$in, 'tokens_out'=>$out], ['id'=>$id]); }

    /* ── Reading ──────────────────────────────────────── */
    public static function shape(object $r): array {
        return ['id'=>(string)$r->id, 'sport'=>$r->sport, 'league'=>$r->league, 'kickoff'=>date('c', strtotime($r->kickoff)),
                'home'=>$r->home, 'away'=>$r->away, 'homeBadge'=>TipsterBadges::url($r->sport, $r->home), 'awayBadge'=>TipsterBadges::url($r->sport, $r->away), 'pick'=>$r->pick, 'probability'=>(int)$r->probability, 'reason'=>(string)$r->reason,
                'edited'=>(bool)$r->edited, 'status'=>$r->result];
    }
    private static function locked(object $r): array { return ['id'=>(string)$r->id, 'sport'=>$r->sport, 'league'=>$r->league, 'kickoff'=>date('c', strtotime($r->kickoff)), 'locked'=>true]; }

    /**
     * The AI's own picks from yesterday on. VIP members see all of them; everyone else sees the
     * first few of today (one by default) and only the league and time of the rest.
     */
    public static function picks(bool $member): array {
        self::migrate();
        $rows = TipsterDB::rows("SELECT * FROM `".self::p()."ai_picks` WHERE kind='pick' AND owner_id=0 AND hidden=0 AND kickoff>=? ORDER BY kickoff, id LIMIT 80", [date('Y-m-d 00:00:00', time() - 86400)]);
        $free = self::int('ai_free_count', 1); $today = date('Y-m-d'); $out = [];
        foreach ($rows as $r) {
            $open = $member || (substr($r->kickoff, 0, 10) === $today && $free-- > 0);
            $out[] = $open ? self::shape($r) : self::locked($r);
        }
        return $out;
    }

    /** AI ratings of the tipster's own picks, keyed by tip. A VIP tip's rating is never sent to a non-member. */
    public static function ratings(bool $member): array {
        self::migrate();
        $p = self::p();
        $rows = TipsterDB::rows("SELECT a.*, t.access FROM `{$p}ai_picks` a JOIN `{$p}tips` t ON t.id=a.tip_id WHERE a.kind='rating' AND a.owner_id=0 AND a.hidden=0 AND a.kickoff>=? ORDER BY a.probability DESC, a.id LIMIT 120", [date('Y-m-d 00:00:00', time() - 86400)]);
        $free = self::int('ai_free_count', 1); $out = [];
        foreach ($rows as $r) {
            if (!$member && ($r->access === 'vip' || $free-- <= 0)) continue;
            $out[] = ['tipId'=>(string)$r->tip_id, 'probability'=>(int)$r->probability, 'reason'=>(string)$r->reason, 'edited'=>(bool)$r->edited];
        }
        return $out;
    }

    /** What a member generated for themselves. */
    public static function mine(int $uid): array {
        self::migrate();
        return array_map([self::class, 'shape'], TipsterDB::rows("SELECT * FROM `".self::p()."ai_picks` WHERE owner_id=? AND created_at>=? ORDER BY id DESC LIMIT 30", [$uid, date('Y-m-d 00:00:00', time() - 86400)]));
    }
    public static function messages(int $uid, int $limit = 30): array {
        self::migrate();
        $rows = TipsterDB::rows("SELECT role, content FROM `".self::p()."ai_messages` WHERE user_id=? ORDER BY id DESC LIMIT ".(int)$limit, [$uid]);
        return array_map(static fn($r) => ['role'=>$r->role, 'text'=>$r->content], array_reverse($rows));
    }
    public static function forget(int $uid): void {
        if ((int)TipsterDB::getSetting('ai_db_version', 0) < 1) return;
        TipsterDB::delete(self::p().'ai_messages', ['user_id'=>$uid]);
        TipsterDB::delete(self::p().'ai_picks', ['owner_id'=>$uid]);
    }
}
