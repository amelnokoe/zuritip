<?php
if (!defined('TIPSTER_ROOT')) exit;

/**
 * Naval Banger: a weekly add-on for VIP members, with its own higher-value slips.
 *
 * Bangers live in their own table, not in `tips`, so no free or VIP page, app feed,
 * share card or assistant list can show one by mistake.
 */
class TipsterBanger {
    const DAYS = 7;
    const FRESH = 172800;   // a win is celebrated for 48 hours
    const RESULTS = ['pending', 'won', 'lost', 'void'];

    private static $announce = [];

    private static function p(): string { return TipsterConfig::get('db_prefix', 'tp_'); }

    private static function migrate(): void {
        static $done = false;
        if ($done) return;
        if (TipsterDB::getSetting('banger_db_version', '') !== '1') {
            $p = self::p();
            TipsterDB::query("CREATE TABLE IF NOT EXISTS `{$p}bangers` (`id` bigint(20) NOT NULL AUTO_INCREMENT, `booking_code` varchar(60) NOT NULL DEFAULT '', `note` varchar(300) NOT NULL DEFAULT '',
                `games` mediumtext NOT NULL, `won_at` datetime DEFAULT NULL, `announced` tinyint(1) NOT NULL DEFAULT 0, `posted_by` bigint(20) NOT NULL DEFAULT 0, `published_at` datetime NOT NULL,
                PRIMARY KEY (`id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
            TipsterDB::query("CREATE TABLE IF NOT EXISTS `{$p}banger_subs` (`user_id` bigint(20) NOT NULL, `expires_at` datetime NOT NULL, PRIMARY KEY (`user_id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
            TipsterDB::setSetting('banger_db_version', '1');
        }
        $done = true;
    }

    /* ── The offer ────────────────────────────────────── */
    public static function enabled(): bool { return (bool)(int)TipsterDB::getSetting('banger_enabled', 1); }
    public static function price(): float { $n = (float)TipsterDB::getSetting('banger_price', 2000); return $n > 0 ? $n : 2000.0; }
    public static function money(): string { return TipsterAccess::symbol().number_format(self::price(), 0); }
    /** 0 means no limit. */
    public static function slots(): int { return max(0, (int)TipsterDB::getSetting('banger_slots', 0)); }
    public static function plan(): array { return ['id'=>'banger', 'name'=>'Naval Banger', 'price'=>self::price(), 'days'=>self::DAYS]; }

    public static function expiry(?int $uid = null): ?string {
        $uid = $uid ?? TipsterAccess::uid();
        if (!$uid) return null;
        self::migrate();
        return TipsterDB::val("SELECT expires_at FROM `".self::p()."banger_subs` WHERE user_id=?", [$uid]) ?: null;
    }
    public static function active(?int $uid = null): bool { $e = self::expiry($uid); return $e !== null && strtotime($e) > time(); }

    /** Subscribers see the slips; so does staff who publishes them. */
    public static function canView(): bool {
        $u = TipsterAuth::currentUser();
        return $u && (TipsterRoles::can((string)$u->role, 'tips') || self::active((int)$u->id));
    }

    public static function taken(): int {
        self::migrate();
        return (int)TipsterDB::val("SELECT COUNT(*) FROM `".self::p()."banger_subs` WHERE expires_at>?", [tp_now()]);
    }

    /** '' when this member may buy now, otherwise the reason. */
    public static function canJoin(int $uid): string {
        if (!self::enabled()) return 'Naval Banger is not open right now.';
        if (!TipsterAccess::isVip($uid)) return 'Naval Banger is for VIP members. Get VIP first.';
        if (self::slots() && !self::active($uid) && self::taken() >= self::slots()) return 'All Naval Banger places are taken for now.';
        return '';
    }

    public static function grant(int $uid, int $days = self::DAYS): void {
        self::migrate();
        $had = self::expiry($uid);
        $base = $had && strtotime($had) > time() ? strtotime($had) : time();
        $until = date('Y-m-d H:i:s', $base + $days * 86400);
        TipsterDB::query("INSERT INTO `".self::p()."banger_subs` (user_id,expires_at) VALUES (?,?) ON DUPLICATE KEY UPDATE expires_at=VALUES(expires_at)", [$uid, $until]);
    }

    public static function revoke(int $uid): void {
        self::migrate();
        TipsterDB::query("DELETE FROM `".self::p()."banger_subs` WHERE user_id=?", [$uid]);
    }

    /** Charges the wallet and opens the week. */
    public static function purchase(int $uid, string $method = 'wallet', ?string $ref = null): bool {
        if (self::canJoin($uid) !== '' || !TipsterAccess::deduct($uid, self::price())) return false;
        self::grant($uid);
        TipsterDB::insert(self::p().'transactions', ['user_id'=>$uid, 'type'=>'subscription', 'plan_id'=>'banger', 'amount'=>self::price(),
            'method'=>$method, 'reference'=>$ref, 'status'=>'completed', 'created_at'=>tp_now()]);
        TipsterSms::notify($uid, 'banger_welcome', ['expiry'=>date('d M Y', strtotime((string)self::expiry($uid))), 'amount'=>number_format(self::price(), 2)]);
        return true;
    }

    /* ── Slips ────────────────────────────────────────── */

    /** @return array{0:array,1:string[]} the cleaned match and what is wrong with it */
    private static function game(array $g): array {
        $text = static fn(string $k, int $max) => mb_substr(trim(preg_replace('/\s+/', ' ', is_scalar($g[$k] ?? '') ? (string)($g[$k] ?? '') : '')), 0, $max);
        $when = strtotime($text('kickoff', 30));
        $out = ['home'=>$text('home', 100), 'away'=>$text('away', 100), 'league'=>$text('league', 100), 'tip'=>$text('tip', 150),
            'odds'=>round((float)($g['odds'] ?? 0), 2), 'kickoff'=>$when ? date('Y-m-d H:i:s', $when) : '',
            'sport'=>($g['sport'] ?? '') === 'basketball' ? 'basketball' : 'football',
            'result'=>in_array($g['result'] ?? '', self::RESULTS, true) ? $g['result'] : 'pending'];
        $bad = [];
        if ($out['home'] === '' || $out['away'] === '') $bad[] = 'both teams';
        if ($out['tip'] === '') $bad[] = 'the pick';
        if ($out['odds'] < 1.01 || $out['odds'] > 10000) $bad[] = 'the odds';
        if (!$when) $bad[] = 'the kickoff time';
        return [$out, $bad];
    }

    /** Total odds and outcome, worked out from the matches. */
    private static function shape(object $row): object {
        $row->games = json_decode((string)$row->games, true) ?: [];
        $count = ['won'=>0, 'lost'=>0, 'void'=>0, 'pending'=>0]; $odds = 1.0;
        foreach ($row->games as $g) { $count[$g['result']]++; if ($g['result'] !== 'void') $odds *= $g['odds']; }
        $row->odds = number_format($odds, 2);
        $row->state = $count['pending'] ? 'pending' : ($count['lost'] ? 'lost' : ($count['won'] ? 'won' : 'void'));
        return $row;
    }

    public static function find(int $id): ?object {
        self::migrate();
        $r = TipsterDB::row("SELECT * FROM `".self::p()."bangers` WHERE id=?", [$id]);
        return $r ? self::shape($r) : null;
    }

    public static function recent(int $limit = 20): array {
        self::migrate();
        return array_map([self::class, 'shape'], TipsterDB::rows("SELECT * FROM `".self::p()."bangers` ORDER BY published_at DESC, id DESC LIMIT ".max(1, min(100, $limit))));
    }

    /** Publishes a new Banger, or changes one when $id is given. @return array{ok:bool,message:string,id?:int} */
    public static function save(int $id, string $code, string $note, array $games, int $by): array {
        self::migrate(); $p = self::p();
        $old = $id ? self::find($id) : null;
        if ($id && !$old) return ['ok'=>false, 'message'=>'That Banger is no longer there.'];
        if (!$games || count($games) > 40) return ['ok'=>false, 'message'=>'Add between 1 and 40 matches.'];
        $clean = [];
        foreach (array_values($games) as $i => $raw) {
            [$g, $bad] = self::game((array)$raw);
            if ($bad) return ['ok'=>false, 'message'=>'Match '.($i + 1).' needs '.implode(', ', $bad).'.'];
            $clean[] = $g;
        }
        $data = ['booking_code'=>strtoupper(mb_substr(trim($code), 0, 60)), 'note'=>mb_substr(trim($note), 0, 300), 'games'=>json_encode($clean, JSON_UNESCAPED_UNICODE)];
        if ($id) TipsterDB::update("{$p}bangers", $data, ['id'=>$id]);
        else $id = (int)TipsterDB::insert("{$p}bangers", $data + ['posted_by'=>$by, 'published_at'=>tp_now()]);
        $now = self::find($id);
        TipsterDB::audit($old ? 'banger.update' : 'banger.publish', "banger #{$id} {$now->state}");
        if (!$old && $now->state === 'pending') self::later('new', $id);
        if ($now->state === 'won') {
            // The first time only: won_at is kept even if a result is corrected and set again.
            $first = TipsterDB::query("UPDATE `{$p}bangers` SET won_at=? WHERE id=? AND won_at IS NULL", [tp_now(), $id])->rowCount();
            if ($first) self::later('won', $id);
        }
        return ['ok'=>true, 'message'=>$old ? 'Banger updated.' : 'Banger published.', 'id'=>$id];
    }

    public static function delete(int $id): void {
        self::migrate();
        TipsterDB::query("DELETE FROM `".self::p()."bangers` WHERE id=?", [$id]);
        TipsterDB::audit('banger.delete', "banger #{$id}");
    }

    /* ── Alerts (after the publisher has had their answer) ── */
    private static function later(string $what, int $id): void {
        if (!self::$announce) register_shutdown_function([self::class, 'announce']);
        self::$announce[] = [$what, $id];
    }

    private static function subscriberIds(): array {
        return array_map(static fn($r) => (int)$r->user_id, TipsterDB::rows("SELECT user_id FROM `".self::p()."banger_subs` WHERE expires_at>?", [tp_now()]));
    }

    public static function announce(): void {
        try {
            $jobs = self::$announce; self::$announce = [];
            TipsterPush::finishResponse();
            foreach ($jobs as [$what, $id]) {
                $b = self::find($id);
                if (!$b) continue;
                if ($what === 'new') {
                    TipsterPush::notifyMembers('New Naval Banger', 'A new Naval Banger is up. Tap to see it.', 'naval-banger', self::subscriberIds(), false);
                    TipsterSms::newBanger($id, self::subscriberIds());
                } elseif ($b->state === 'won') {
                    TipsterPush::notifyMembers('Naval Banger WON', 'The Banger landed at '.$b->odds.' odds. Tap to see it.', 'naval-banger', self::subscriberIds(), true);
                }
            }
        } catch (\Throwable $e) { error_log('[banger] '.$e->getMessage()); }
    }

    /** The latest win, for the banner: only while fresh. */
    public static function freshWin(): ?object {
        if (!self::enabled() || !(int)TipsterDB::getSetting('win_banner', 1)) return null;
        self::migrate();
        $rows = TipsterDB::rows("SELECT * FROM `".self::p()."bangers` WHERE won_at>? ORDER BY won_at DESC LIMIT 5", [date('Y-m-d H:i:s', strtotime(tp_now()) - self::FRESH)]);
        foreach ($rows as $r) { $b = self::shape($r); if ($b->state === 'won') return $b; }
        return null;
    }

    /* ── Admin ────────────────────────────────────────── */
    public static function admin(): void {
        self::migrate(); $p = self::p();
        $list = self::recent(30);
        $edit = ($id = (int)tp_get('edit')) ? self::find($id) : null;
        $subs = TipsterDB::rows("SELECT s.user_id, s.expires_at, u.username, u.name, u.phone FROM `{$p}banger_subs` s JOIN `{$p}users` u ON u.id=s.user_id WHERE s.expires_at>? ORDER BY s.expires_at", [tp_now()]);
        require TIPSTER_ROOT.'/templates/admin/banger.php';
    }

    public static function ajax(array $params = []): void {
        TipsterCSRF::verify();
        $action = $params['action'] ?? '';
        TipsterAuth::requirePerm(['save'=>'tips', 'delete'=>'tips', 'grant'=>'members', 'revoke'=>'members'][$action] ?? 'settings');
        self::migrate();
        switch ($action) {
            case 'save':
                $games = json_decode((string)($_POST['games'] ?? ''), true);
                $r = self::save((int)($_POST['id'] ?? 0), tp_post('booking_code'), tp_post('note'), is_array($games) ? $games : [], TipsterAccess::uid());
                tp_json(['success'=>$r['ok'], 'message'=>$r['message']]);
            case 'delete':
                self::delete((int)($_POST['id'] ?? 0));
                tp_json(['success'=>true, 'message'=>'Banger removed.']);
            case 'grant':
                $who = trim(tp_post('who'));
                $u = TipsterDB::row("SELECT id FROM `".self::p()."users` WHERE status='active' AND (username=? OR email=?)", [$who, $who]);
                if (!$u) tp_json(['success'=>false, 'message'=>'No member with that username or email.']);
                if (!TipsterAccess::isVip((int)$u->id)) tp_json(['success'=>false, 'message'=>'That member is not VIP. Grant VIP first.']);
                self::grant((int)$u->id);
                TipsterDB::audit('banger.grant', "user #{$u->id}");
                tp_json(['success'=>true, 'message'=>'Naval Banger is on for 7 days.']);
            case 'revoke':
                self::revoke((int)($_POST['user_id'] ?? 0));
                TipsterDB::audit('banger.revoke', 'user #'.(int)($_POST['user_id'] ?? 0));
                tp_json(['success'=>true, 'message'=>'Removed.']);
            case 'settings':
                $price = round((float)($_POST['price'] ?? 0), 2);
                if ($price <= 0) tp_json(['success'=>false, 'message'=>'Enter a price.']);
                TipsterDB::setSetting('banger_price', (string)$price);
                TipsterDB::setSetting('banger_slots', (string)max(0, (int)($_POST['slots'] ?? 0)));
                TipsterDB::setSetting('banger_enabled', empty($_POST['enabled']) ? '0' : '1');
                TipsterDB::audit('banger.settings');
                tp_json(['success'=>true, 'message'=>'Saved.']);
        }
        tp_json(['success'=>false, 'message'=>'Unknown action.'], 404);
    }

    /* ── Assistant (both connections) ─────────────────── */
    public static function tools(): array {
        $obj = static fn(array $props, array $need = []) => ['type'=>'object', 'properties'=>$props ?: new stdClass, 'required'=>$need];
        $s = static fn(string $d) => ['type'=>'string', 'description'=>$d];
        $game = $obj(['home'=>$s('Home team'), 'away'=>$s('Away team'), 'league'=>$s('League'), 'tip'=>$s('The pick'), 'odds'=>['type'=>'number'], 'kickoff'=>$s('YYYY-MM-DD HH:MM in GMT'),
            'sport'=>['type'=>'string', 'enum'=>['football','basketball']], 'result'=>['type'=>'string', 'enum'=>self::RESULTS]], ['home','away','tip','odds','kickoff']);
        $tool = static fn(string $n, string $d, array $schema, bool $reads) => ['name'=>$n, 'description'=>$d, 'inputSchema'=>$schema, 'annotations'=>['readOnlyHint'=>$reads, 'destructiveHint'=>false, 'openWorldHint'=>false]];
        return [
            $tool('list_bangers', 'Naval Banger slips (the paid add-on above VIP) with their banger_id, matches and results. Bangers are separate from free and VIP tips.', $obj([]), true),
            $tool('publish_banger', 'Publishes a Naval Banger slip to its subscribers and alerts them. Never use draft_tips for a Banger. First show every match back as a table and get a clear yes.',
                $obj(['matches'=>['type'=>'array', 'items'=>$game, 'minItems'=>1, 'maxItems'=>40], 'booking_code'=>$s('Booking code'), 'note'=>$s('Short note to subscribers'), 'person_said'=>$s('The person\'s own words saying yes')], ['matches','person_said']), false),
            $tool('update_banger', 'Corrects a Banger or marks its results. Send the full list of matches, each with its result, as it should now be (get it from list_bangers). Show the change and get a clear yes first.',
                $obj(['banger_id'=>['type'=>'integer'], 'matches'=>['type'=>'array', 'items'=>$game, 'minItems'=>1, 'maxItems'=>40], 'booking_code'=>$s('Booking code'), 'note'=>$s('Short note'), 'person_said'=>$s('The person\'s own words saying yes')], ['banger_id','matches','person_said']), false),
        ];
    }

    /** @return array{0:string,1:bool}|null null when the tool is not one of these */
    public static function call(string $name, array $a, object $user): ?array {
        if (!in_array($name, ['list_bangers','publish_banger','update_banger'], true)) return null;
        if (!TipsterRoles::can((string)$user->role, 'tips')) return ['This account is not allowed to do that.', true];
        if ($name === 'list_bangers') {
            $out = [];
            foreach (self::recent(10) as $b) {
                $out[] = "banger_id {$b->id} | published {$b->published_at} | code ".($b->booking_code ?: '(none)')." | {$b->odds} odds | {$b->state}".($b->note !== '' ? " | note: {$b->note}" : '');
                foreach ($b->games as $g) $out[] = "   {$g['kickoff']} | {$g['home']} v {$g['away']} | {$g['tip']} @ {$g['odds']} | {$g['sport']} | {$g['league']} | {$g['result']}";
            }
            return [$out ? implode("\n", $out) : 'No Bangers yet.', false];
        }
        if (TipsterDB::getSetting('mcp_publish', 'chat') === 'admin') return ['The owner has set publishing to the admin only. Ask them to use Admin, Naval Banger.', true];
        $said = trim(mb_substr((string)($a['person_said'] ?? ''), 0, 200));
        if ($said === '') return ['Show the matches and ask the person to confirm first.', true];
        $id = $name === 'update_banger' ? (int)($a['banger_id'] ?? 0) : 0;
        if ($name === 'update_banger' && !$id) return ['Give the banger_id from list_bangers.', true];
        $old = $id ? self::find($id) : null;
        TipsterDB::audit('mcp.confirm', $name.($id ? " #$id" : '').' person said: '.$said);
        $r = self::save($id, (string)($a['booking_code'] ?? ($old->booking_code ?? '')), (string)($a['note'] ?? ($old->note ?? '')), (array)($a['matches'] ?? []), (int)$user->id);
        return [$r['message'].($r['ok'] ? " banger_id {$r['id']}." : ''), !$r['ok']];
    }
}
