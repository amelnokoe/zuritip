<?php
if (!defined('TIPSTER_ROOT')) exit;

/**
 * VIP wins: remembers when each winning VIP slip was first marked, tells members once,
 * and gives the banner its numbers. Only real results: a lost VIP slip ends the run.
 */
class TipsterWins {
    const FRESH = 172800;   // the banner stays 48 hours after the latest win

    private static function p(): string { return TipsterConfig::get('db_prefix', 'tp_'); }

    private static function migrate(): void {
        static $done = false;
        if ($done) return;
        if (TipsterDB::getSetting('wins_db_version', '') !== '1') {
            TipsterDB::query("CREATE TABLE IF NOT EXISTS `".self::p()."wins` (`slip` varchar(40) NOT NULL, `won_at` datetime NOT NULL, PRIMARY KEY (`slip`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
            // Wins already on the site are recorded quietly, dated by their last kickoff.
            foreach (self::settled() as $s) if ($s['state'] === 'won') self::record($s['key'], min(time(), self::lastKickoff($s['key']) + 7200));
            TipsterDB::setSetting('wins_db_version', '1');
        }
        $done = true;
    }

    private static function record(string $slip, int $at): bool {
        return (bool)TipsterDB::query("INSERT IGNORE INTO `".self::p()."wins` (slip,won_at) VALUES (?,?)", [$slip, date('Y-m-d H:i:s', $at)])->rowCount();
    }

    /** VIP slips of the last 30 days that have a result, newest first. Unfinished and void slips are left out. */
    private static function settled(): array {
        return array_values(array_filter(TipsterSms::slips(30), static fn($s) => $s['vip'] && ($s['state'] === 'won' || $s['state'] === 'lost')));
    }

    private static function lastKickoff(string $key): int {
        // A slip key is built from its first tip; the other matches share its code and posting window.
        $s = TipsterSms::slips(30)[$key] ?? null;
        if (!$s) return time();
        $last = $s['code'][0] === '#'
            ? TipsterDB::val("SELECT MAX(kickoff) FROM `".self::p()."tips` WHERE published_at>=? AND published_at<=DATE_ADD(?, INTERVAL 15 MINUTE)", [$s['published'], $s['published']])
            : TipsterDB::val("SELECT MAX(kickoff) FROM `".self::p()."tips` WHERE UPPER(booking_code)=? AND published_at>=?", [$s['code'], $s['published']]);
        return $last ? (int)strtotime((string)$last) : time();
    }

    /** The current run of winning VIP slips, newest first, each with when it won. Empty after a loss. */
    public static function streak(): array {
        self::migrate();
        $run = [];
        foreach (self::settled() as $s) {
            if ($s['state'] !== 'won') break;
            $s['won_at'] = (string)TipsterDB::val("SELECT won_at FROM `".self::p()."wins` WHERE slip=?", [$s['key']]);
            $run[] = $s;
        }
        return $run;
    }

    /** What the banner shows, or null when there is no fresh win. */
    public static function banner(): ?array {
        if (!(int)TipsterDB::getSetting('win_banner', 1)) return null;
        $run = self::streak();
        $latest = max(array_merge([0], array_map(static fn($s) => (int)strtotime($s['won_at'] ?: '0'), $run)));
        return $run && $latest > time() - self::FRESH ? $run : null;
    }

    /** Runs after anything is changed on the site: records new wins and tells members about them once. */
    public static function check(): void {
        try {
            self::migrate();
            $new = [];
            foreach (self::settled() as $s) if ($s['state'] === 'won' && self::record($s['key'], time())) $new[] = $s;
            if (!$new) return;
            $run = self::streak();
            if (!$run || $run[0]['key'] !== $new[0]['key']) return;   // an old slip settled late, behind a loss or a newer result
            $code = $run[0]['code'][0] === '#' ? '' : ' '.$run[0]['code'];
            $n = count($run);
            TipsterPush::winner(
                $n > 1 ? "VIP has won $n in a row" : 'VIP slip WON',
                'VIP slip'.$code.' won at '.$run[0]['odds'].' odds. Tap to see it.'
            );
        } catch (\Throwable $e) { error_log('[wins] '.$e->getMessage()); }
    }
}
