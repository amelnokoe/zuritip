<?php
if (!defined('TIPSTER_ROOT')) exit;

/**
 * What the assistant can do beyond posting tips: read totals, and change basic site details and pages.
 * A change is first saved as a proposal and shown; it is applied only after a yes, and can be undone.
 * A tip can be corrected, or a wrong one taken off, the same way until its match kicks off.
 * Never: member details, staff, payments, keys, code, or deleting anything else. A removed tip can be put back.
 */
class TipsterMcpTools {
    const SOCIAL = ['facebook','whatsapp','telegram','tiktok','instagram','youtube','x','linkedin','snapchat','threads'];
    /** setting => [label, longest] */
    const FIELDS = ['site_name'=>['Site name',60], 'site_tagline'=>['Tagline',160], 'seo_title'=>['Home page search title',120], 'seo_description'=>['Home page search description',300],
        'seo_org_name'=>['Organisation name (schema)',120], 'seo_twitter'=>['X (Twitter) handle',16]];

    private static function t(string $n): string { return TipsterAi::p().$n; }
    private static function migrate(): void {
        if (TipsterDB::getSetting('mcp_changes_db','') === '1') return;
        TipsterDB::query("CREATE TABLE IF NOT EXISTS `".self::t('mcp_changes')."` (id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY, kind VARCHAR(10) NOT NULL, summary TEXT NOT NULL, payload LONGTEXT NOT NULL, before_data LONGTEXT NULL, status VARCHAR(8) NOT NULL DEFAULT 'proposed', user_id BIGINT NOT NULL, created_at DATETIME NOT NULL, applied_at DATETIME NULL) DEFAULT CHARSET=utf8mb4");
        TipsterDB::setSetting('mcp_changes_db','1');
    }

    /** The tools for a connection that only handles tips (Quick Post from ChatGPT). */
    const EDITOR = ['list_pending_tips','propose_tip_edit','propose_tip_removal','apply_change','undo_change','list_changes','get_results','propose_results','mark_results','undo_results','list_bangers','publish_banger','update_banger'];
    const TIP_KINDS = ['tip', 'remove'];
    const EDITOR_HOW = ' To change tips already posted: call list_pending_tips for the tip_id, then propose_tip_edit (or propose_tip_removal for a pick that should not be there), show the change, and only after a clear yes call apply_change. Never post a tip again to correct it. To add a match to a slip, post it with the same booking code. A tip locks when its match kicks off; after that only its result can change. Naval Banger slips are a separate paid product: use list_bangers, publish_banger and update_banger for them, never the tip tools.';

    public static function editorTools(object $user): array {
        return array_values(array_filter(array_merge(TipsterResults::tools(), TipsterBanger::tools(), self::tools($user)), static fn($t) => in_array($t['name'], self::EDITOR, true)));
    }

    /** @return array{0:string,1:bool}|null null when the tool is not one of these */
    public static function editorCall(string $name, array $a, object $user): ?array {
        if (!in_array($name, self::EDITOR, true)) return null;
        if (!TipsterRoles::can((string)$user->role, 'tips')) return ['This account is not allowed to do that.', true];
        self::migrate();
        // This connection was approved for tips, so it cannot apply or undo a change to the site or its pages.
        if ($name === 'apply_change' || $name === 'undo_change') {
            $kind = (string)TipsterDB::val("SELECT kind FROM `".self::t('mcp_changes')."` WHERE id=?", [(int)($a['change_id'] ?? 0)]);
            if (!in_array($kind, self::TIP_KINDS, true)) return ['There is no tip change with that id.', true];
        }
        if ($name === 'list_changes') {
            $rows = array_filter(self::recent(), static fn($r) => in_array($r->kind, self::TIP_KINDS, true));
            return [$rows ? implode("\n", array_map(static fn($r) => "change {$r->id} | {$r->status} | {$r->summary}", $rows)) : 'No changes yet.', false];
        }
        return TipsterBanger::call($name, $a, $user) ?? TipsterResults::call($name, $a, $user) ?? self::call($name, $a, $user);
    }

    /** Permission each tool needs, matching the admin page that does the same thing. */
    const NEEDS = ['get_numbers'=>'members', 'get_site_settings'=>'settings', 'list_pages'=>'cms', 'get_page'=>'cms', 'list_images'=>'cms',
        'propose_site_details'=>'settings', 'propose_logo'=>'settings', 'propose_page'=>'cms', 'propose_tip_edit'=>'tips', 'propose_tip_removal'=>'tips', 'apply_change'=>'', 'undo_change'=>'', 'list_changes'=>''];

    public static function tools(object $user): array {
        $obj = static fn(array $props, array $need = []) => ['type'=>'object', 'properties'=>$props ?: new stdClass, 'required'=>$need];
        $s = static fn(string $d) => ['type'=>'string', 'description'=>$d];
        $int = ['type'=>'integer'];
        $details = []; foreach (self::FIELDS as $k => [$label]) $details[$k] = $s($label);
        $social = []; foreach (self::SOCIAL as $k) $social[$k] = $s("Full https link to the $k page or channel; empty to remove");
        $all = [
            'get_numbers'          => ['Totals: members, new sign-ups, VIPs, expiring soon, payments, income, tip results. No names or contacts.', $obj([]), true],
            'get_site_settings'    => ['Site name, search and schema details, social links and logo as they are now.', $obj([]), true],
            'list_pages'           => ['Pages and blog posts.', $obj([]), true],
            'get_page'             => ['One page or post with its full text (Markdown).', $obj(['id'=>$int], ['id']), true],
            'list_images'          => ['Latest images in the media library, usable as a logo.', $obj([]), true],
            'propose_site_details' => ['Prepares a change to site details and social links (these also fill the site schema). Send only what changes. Nothing changes until apply_change.', $obj($details + ['social'=>['type'=>'object', 'properties'=>$social]]), false],
            'propose_logo'         => ['Prepares a new logo from a media library image (image_id) or a PNG/JPEG/WebP sent as base64. Nothing changes until apply_change.', $obj(['image_id'=>$int, 'image_base64'=>$s('The image file, base64')]), false],
            'propose_page'         => ['Prepares a new page or post, or an edit (give id). Text is Markdown. New ones stay drafts unless status is published. Layout and design cannot be changed, only content.',
                $obj(['id'=>$int, 'type'=>['type'=>'string','enum'=>['page','post']], 'title'=>$s('Title'), 'body'=>$s('Full text in Markdown; replaces the old text'), 'excerpt'=>$s('Short summary'), 'status'=>['type'=>'string','enum'=>['draft','published']],
                    'seo_title'=>$s('Search title'), 'seo_description'=>$s('Search description'), 'focus_keyword'=>$s('Main search phrase'), 'in_nav'=>['type'=>'boolean'], 'in_footer'=>['type'=>'boolean']]), false],
            'propose_tip_edit'     => ['Prepares a correction to tips already posted, only before kickoff. Get tip ids from list_pending_tips. Team names, pick, odds and kickoff can be changed for one tip at a time; sport, booking code, free or VIP, league, stake, confidence and banker for several (the whole slip). Nothing changes until apply_change.',
                $obj(['tip_ids'=>['type'=>'array','items'=>$int,'minItems'=>1], 'home'=>$s('Home team'), 'away'=>$s('Away team'), 'tip'=>$s('The pick'), 'odds'=>['type'=>'number'], 'kickoff'=>$s('YYYY-MM-DD HH:MM in GMT'),
                    'league'=>$s('League'), 'sport'=>['type'=>'string','enum'=>['football','basketball']], 'access'=>['type'=>'string','enum'=>['free','vip']], 'booking_code'=>$s('Booking code; empty to remove'), 'stake'=>['type'=>'string','enum'=>['low','medium','high']], 'confidence'=>['type'=>'integer','minimum'=>0,'maximum'=>100], 'banker'=>['type'=>'boolean']], ['tip_ids']), false],
            'propose_tip_removal'  => ['Prepares taking posted tips off the site: a wrong match, or a whole slip posted by mistake. Only before kickoff, and undo_change puts them back. To correct a tip use propose_tip_edit instead. Nothing changes until apply_change.',
                $obj(['tip_ids'=>['type'=>'array','items'=>$int,'minItems'=>1]], ['tip_ids']), false],
            'apply_change'         => ['Makes a proposed change live. Only after showing it and getting a clear yes.', $obj(['change_id'=>$int, 'person_said'=>$s('The person\'s own words saying yes')], ['change_id','person_said']), false],
            'undo_change'          => ['Puts things back to how they were before an applied change.', $obj(['change_id'=>$int], ['change_id']), false],
            'list_changes'         => ['Recent changes made or proposed by the assistant.', $obj([]), true],
        ];
        $out = [];
        foreach ($all as $name => [$desc, $schema, $reads]) {
            if (self::NEEDS[$name] !== '' && !TipsterRoles::can((string)$user->role, self::NEEDS[$name])) continue;
            $out[] = ['name'=>$name, 'description'=>$desc, 'inputSchema'=>$schema, 'annotations'=>['readOnlyHint'=>$reads, 'destructiveHint'=>false, 'openWorldHint'=>false]];
        }
        return $out;
    }

    /** @return array{0:string,1:bool}|null null when the tool is not one of these */
    public static function call(string $name, array $a, object $user): ?array {
        if (!isset(self::NEEDS[$name])) return null;
        if (self::NEEDS[$name] !== '' && !TipsterRoles::can((string)$user->role, self::NEEDS[$name])) return ['This account is not allowed to do that.', true];
        self::migrate();
        switch ($name) {
            case 'get_numbers': return [self::numbers($user), false];
            case 'get_site_settings':
                $now = self::current(array_keys(self::FIELDS)); $lines = [];
                foreach (self::FIELDS as $k => [$label]) $lines[] = "$label: ".($now[$k] !== '' ? $now[$k] : '(empty)');
                foreach (self::links() as $k => $v) $lines[] = "$k link: $v";
                $lines[] = 'Logo: '.(TipsterDB::getSetting('logo_url','') ?: '(none)');
                return [implode("\n", $lines), false];
            case 'list_pages':
                $rows = TipsterDB::rows("SELECT id,type,slug,title,status FROM `".self::t('cms_pages')."` ORDER BY updated_at DESC LIMIT 100");
                return [$rows ? implode("\n", array_map(static fn($r) => "id {$r->id} | {$r->type} | {$r->status} | {$r->title} | /".($r->type === 'post' ? 'blog/' : '').$r->slug, $rows)) : 'No pages yet.', false];
            case 'get_page':
                $p = TipsterCms::byId((int)($a['id'] ?? 0));
                return $p ? ["Title: {$p->title}\nStatus: {$p->status}\nSearch title: {$p->seo_title}\nSearch description: {$p->seo_description}\n\n{$p->body}", false] : ['No such page.', true];
            case 'list_images':
                $rows = TipsterDB::rows("SELECT id,orig_name,width,height FROM `".self::t('cms_media')."` ORDER BY id DESC LIMIT 20");
                return [$rows ? implode("\n", array_map(static fn($r) => "image_id {$r->id} | {$r->orig_name} | {$r->width}x{$r->height}", $rows)) : 'No images yet. Upload one in the admin under Media.', false];
            case 'propose_site_details': return self::proposeDetails($a, $user);
            case 'propose_logo': return self::proposeLogo($a, $user);
            case 'propose_page': return self::proposePage($a, $user);
            case 'propose_tip_edit': return self::proposeTips($a, $user);
            case 'propose_tip_removal': return self::proposeRemoval($a, $user);
            case 'apply_change':
                if (TipsterDB::getSetting('mcp_publish','chat') === 'admin') return ['The owner has set changes to be made from the admin only. Ask them to press Apply under Post with AI.', true];
                $said = trim(mb_substr((string)($a['person_said'] ?? ''), 0, 200));
                if ($said === '') return ['Ask the person to confirm first.', true];
                TipsterDB::audit('mcp.confirm', 'change #'.(int)($a['change_id'] ?? 0).' person said: '.$said);
                [$ok, $msg] = self::apply((int)($a['change_id'] ?? 0), $user);
                return [$msg, !$ok];
            case 'undo_change': [$ok, $msg] = self::undo((int)($a['change_id'] ?? 0), $user); return [$msg, !$ok];
            case 'list_changes':
                $rows = self::recent();
                return [$rows ? implode("\n", array_map(static fn($r) => "change {$r->id} | {$r->status} | {$r->summary}", $rows)) : 'No changes yet.', false];
        }
        return ['No such tool.', true];
    }

    private static function numbers(object $user): string {
        $u = self::t('users'); $now = tp_now(); $v = static fn(string $sql, array $p = []) => (int)TipsterDB::val($sql, $p);
        $ago = static fn(int $d) => date('Y-m-d H:i:s', time() - $d * 86400); $in = static fn(int $d) => date('Y-m-d H:i:s', time() + $d * 86400);
        $members = "SELECT COUNT(*) FROM `$u` WHERE role='member'";
        $L = ['As of '.date('j F Y, H:i').' GMT.',
            'Members: '.$v($members).' (new: '.$v("$members AND created_at>=?", [$ago(7)]).' in 7 days, '.$v("$members AND created_at>=?", [$ago(30)]).' in 30 days)',
            'VIP active now: '.$v("$members AND vip_expiry>?", [$now]),
            'VIP expiring: '.$v("$members AND vip_expiry>? AND vip_expiry<=?", [$now, $in(3)]).' in 3 days, '.$v("$members AND vip_expiry>? AND vip_expiry<=?", [$now, $in(7)]).' in 7 days, '.$v("$members AND vip_expiry>? AND vip_expiry<=?", [$now, $in(30)]).' in 30 days',
            'VIP lapsed in the last 30 days: '.$v("$members AND vip_expiry<=? AND vip_expiry>=?", [$now, $ago(30)])];
        if (TipsterRoles::can((string)$user->role, 'transactions')) {
            $x = self::t('transactions');
            foreach (TipsterDB::rows("SELECT status, COUNT(*) n, COALESCE(SUM(amount),0) s FROM `$x` WHERE created_at>=? GROUP BY status", [$ago(30)]) as $r) $L[] = "Payments {$r->status} in 30 days: {$r->n}, total ".number_format((float)$r->s, 2);
            foreach (TipsterDB::rows("SELECT type, COUNT(*) n, COALESCE(SUM(amount),0) s FROM `$x` WHERE status='completed' AND created_at>=? GROUP BY type", [date('Y-m-01 00:00:00')]) as $r) $L[] = "Completed {$r->type} this month: {$r->n}, total ".number_format((float)$r->s, 2);
            $L[] = 'Payments waiting for approval: '.$v("SELECT COUNT(*) FROM `$x` WHERE status='pending'").'. Currency: '.TipsterDB::getSetting('currency','GHS').'.';
        }
        $tips = self::t('tips'); $res = [];
        foreach (TipsterDB::rows("SELECT result, COUNT(*) n FROM `$tips` WHERE kickoff>=? AND kickoff<=? GROUP BY result", [$ago(30), $now]) as $r) $res[] = "{$r->n} {$r->result}";
        $L[] = 'Tips with kickoff in the last 30 days: '.($res ? implode(', ', $res) : 'none');
        $L[] = 'Tips still to be played: '.$v("SELECT COUNT(*) FROM `$tips` WHERE kickoff>?", [$now]);
        return implode("\n", $L);
    }

    private static function current(array $keys): array { $o = []; foreach ($keys as $k) $o[$k] = (string)TipsterDB::getSetting($k, ''); return $o; }
    /** The floating social buttons (Social Connect module), if it is installed. */
    private static function socialModule(): ?array {
        try { $j = TipsterDB::val("SELECT settings FROM `".self::t('modules')."` WHERE slug='zuri-social-connect'"); } catch (\Throwable $e) { return null; }
        return $j === false || $j === null ? null : ((array)json_decode((string)$j, true));
    }
    private static function links(): array {
        $m = self::socialModule(); $out = [];
        foreach ((array)($m['links'] ?? []) as $k => $v) if ($v !== '') $out[$k] = $v;
        return $out;
    }

    private static function save(string $kind, string $summary, array $payload, object $user): array {
        if ((int)TipsterDB::val("SELECT COUNT(*) FROM `".self::t('mcp_changes')."` WHERE created_at>=?", [date('Y-m-d 00:00:00')]) >= 60) return ['Too many changes today.', true];
        $id = (int)TipsterDB::insert(self::t('mcp_changes'), ['kind'=>$kind, 'summary'=>mb_substr($summary, 0, 4000), 'payload'=>json_encode($payload), 'status'=>'proposed', 'user_id'=>(int)$user->id, 'created_at'=>tp_now()]);
        $next = TipsterDB::getSetting('mcp_publish','chat') === 'admin' ? 'Tell the person to press Apply in the site admin under Post with AI.' : "Show this and ask: make this change? Only on a clear yes call apply_change with change_id $id.";
        return ["Change $id prepared, NOT applied.\n$summary\n$next", false];
    }

    private static function proposeDetails(array $a, object $user): array {
        $set = []; $lines = []; $now = self::current(array_keys(self::FIELDS));
        foreach (self::FIELDS as $k => [$label, $max]) {
            if (!isset($a[$k]) || !is_string($a[$k])) continue;
            $v = mb_substr(trim((string)preg_replace('/\s+/', ' ', strip_tags($a[$k]))), 0, $max);
            if ($k === 'seo_twitter') { $v = ltrim($v, '@'); if ($v !== '' && !preg_match('/^\w{1,15}$/', $v)) return ['The X handle looks wrong.', true]; }
            if ($k === 'site_name' && $v === '') return ['The site name cannot be empty.', true];
            if ($v !== $now[$k]) { $set[$k] = $v; $lines[] = "$label: \"{$now[$k]}\" -> \"$v\""; }
        }
        $social = []; $have = self::links();
        foreach ((array)($a['social'] ?? []) as $k => $v) {
            if (!in_array($k, self::SOCIAL, true) || !is_string($v)) continue;
            $v = trim($v);
            if ($v !== '' && !preg_match('#^https://[^\s"\'<>]+$#', $v)) return ["The $k link must be a full https:// address.", true];
            if ($v !== ($have[$k] ?? '')) { $social[$k] = $v; $lines[] = "$k link: \"".($have[$k] ?? '')."\" -> \"$v\""; }
        }
        if (!$set && !$social) return ['Nothing differs from what the site already has.', true];
        return self::save('details', implode("\n", $lines), ['set'=>$set, 'social'=>$social], $user);
    }

    private static function proposeLogo(array $a, object $user): array {
        if (!empty($a['image_id'])) {
            $m = TipsterDB::row("SELECT * FROM `".self::t('cms_media')."` WHERE id=?", [(int)$a['image_id']]);
            if (!$m) return ['No such image in the library.', true];
            $rel = $m->filename;
        } else {
            $raw = base64_decode((string)preg_replace('#^data:image/[a-z]+;base64,|\s#i', '', (string)($a['image_base64'] ?? '')), true);
            if (!$raw || strlen($raw) > 2000000) return ['Send a PNG, JPEG or WebP under 2 MB, or upload it in the admin under Media and give image_id.', true];
            $info = @getimagesizefromstring($raw);
            if (!$info || !in_array($info[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG, IMAGETYPE_WEBP], true) || $info[0] * $info[1] > 16000000) return ['That is not a usable PNG, JPEG or WebP image.', true];
            $img = @imagecreatefromstring($raw); if (!$img) return ['That image could not be read.', true];
            $rel = 'uploads/cms/'.date('Y/m').'/'.bin2hex(random_bytes(8)).'.png';
            if (!is_dir(dirname(TIPSTER_ROOT.'/'.$rel)) && !@mkdir(dirname(TIPSTER_ROOT.'/'.$rel), 0755, true)) return ['uploads/ is not writable.', true];
            imagesavealpha($img, true);
            if (!imagepng($img, TIPSTER_ROOT.'/'.$rel)) return ['Could not save the image.', true];
            TipsterDB::insert(self::t('cms_media'), ['filename'=>$rel, 'orig_name'=>'logo from assistant', 'mime'=>'image/png', 'size'=>filesize(TIPSTER_ROOT.'/'.$rel), 'width'=>$info[0], 'height'=>$info[1], 'alt'=>'', 'created_at'=>tp_now()]);
        }
        return self::save('logo', 'New website logo: '.tp_url($rel), ['set'=>['logo_url'=>$rel], 'social'=>[]], $user);
    }

    private static function proposePage(array $a, object $user): array {
        $old = !empty($a['id']) ? TipsterCms::byId((int)$a['id']) : null;
        if (!empty($a['id']) && !$old) return ['No such page.', true];
        $in = [];
        foreach (['title','body','excerpt','status','seo_title','seo_description','focus_keyword'] as $k) if (isset($a[$k]) && is_string($a[$k])) $in[$k] = $a[$k];
        foreach (['in_nav','in_footer'] as $k) if (isset($a[$k])) $in[$k] = !empty($a[$k]) && $a[$k] !== 'false' ? '1' : '0';
        if (!$old && (trim($in['title'] ?? '') === '' || trim($in['body'] ?? '') === '')) return ['A new page needs a title and text.', true];
        if ($old && !$in) return ['Nothing to change.', true];
        if (isset($in['body']) && strlen($in['body']) > 100000) return ['That text is too long.', true];
        $type = $old ? $old->type : (($a['type'] ?? '') === 'post' ? 'post' : 'page');
        $lines = [($old ? "Edit $type \"{$old->title}\"" : "New $type \"{$in['title']}\" (".($in['status'] ?? 'draft').')')];
        foreach ($in as $k => $v) if ($old || $k !== 'title') $lines[] = $k === 'body' ? 'Text ('.mb_strlen($v)." characters):\n".mb_substr($v, 0, 2500).(mb_strlen($v) > 2500 ? '…' : '') : "$k: $v";
        return self::save('page', implode("\n", $lines), ['id'=>$old ? (int)$old->id : 0, 'type'=>$type, 'fields'=>$in], $user);
    }

    /** A tip's columns as the assistant may change them. */
    private static function tipNow(object $t): array {
        return ['sport'=>(string)$t->sport, 'home'=>(string)$t->home, 'away'=>(string)$t->away, 'league'=>(string)$t->league, 'tip_val'=>(string)$t->tip_val, 'odds'=>(float)$t->odds, 'kickoff'=>(string)$t->kickoff,
            'access'=>(string)$t->access, 'booking_code'=>(string)$t->booking_code, 'stake'=>(string)$t->stake, 'confidence'=>(int)$t->confidence, 'is_banker'=>(int)$t->is_banker];
    }

    private static function proposeTips(array $a, object $user): array {
        $ids = array_slice(array_values(array_unique(array_filter(array_map('intval', (array)($a['tip_ids'] ?? []))))), 0, TipsterDrafts::MOST);
        if (!$ids) return ['Give the tip ids.', true];
        $asked = array_intersect_key($a, array_flip(['home','away','tip','odds','kickoff','league','sport','access','booking_code','stake','confidence','banker']));
        if (!$asked) return ['Nothing to change.', true];
        if (count($ids) > 1 && array_intersect_key($asked, array_flip(['home','away','tip','odds','kickoff']))) return ['Change team names, pick, odds or kickoff one tip at a time.', true];
        $rows = []; $lines = [];
        foreach ($ids as $id) {
            $t = TipsterDB::row("SELECT * FROM `".self::t('tips')."` WHERE id=?", [$id]);
            if (!$t) return ["There is no tip $id.", true];
            if (TipsterTips::started($t)) return ["{$t->home} v {$t->away} has kicked off, so the tip is locked. Only its result can change.", true];
            $was = self::tipNow($t);
            [$c] = TipsterDrafts::clean($asked + ['home'=>$t->home, 'away'=>$t->away, 'league'=>$t->league, 'tip'=>$t->tip_val, 'odds'=>$t->odds, 'kickoff'=>$t->kickoff, 'sport'=>$t->sport,
                'access'=>$t->access, 'booking_code'=>$t->booking_code, 'stake'=>$t->stake, 'confidence'=>$t->confidence, 'banker'=>(bool)$t->is_banker]);
            // Only what is being changed is checked: an older tip with no odds can still be corrected.
            if ($c['home'] === '' || $c['away'] === '' || $c['tip'] === '') return ['A tip needs both team names and the pick.', true];
            if (array_key_exists('odds', $asked) && ($c['odds'] < 1.01 || $c['odds'] > 999)) return ['Those odds are not valid.', true];
            if (array_key_exists('kickoff', $asked) && (int)strtotime($c['kickoff']) <= time()) return ['The new kickoff must be a date and time in the future.', true];
            $new = ['sport'=>$c['sport'], 'home'=>$c['home'], 'away'=>$c['away'], 'league'=>$c['league'], 'tip_val'=>$c['tip'], 'odds'=>$c['odds'], 'kickoff'=>$c['kickoff'].':00', 'access'=>$c['access'],
                'booking_code'=>$c['booking_code'], 'stake'=>$c['stake'], 'confidence'=>$c['confidence'], 'is_banker'=>$c['banker'] ? 1 : 0];
            $set = [];
            foreach ($new as $k => $v) {
                // Only what was asked for, so nothing else is tidied by the way.
                if (!array_key_exists(['tip_val'=>'tip', 'is_banker'=>'banker'][$k] ?? $k, $asked) || (string)$v === (string)$was[$k]) continue;
                $set[$k] = $v;
                $lines[] = "tip $id ({$t->home} v {$t->away}) ".str_replace('_', ' ', $k).': "'.$was[$k].'" -> "'.$v.'"';
            }
            if ($set) $rows[$id] = $set;
        }
        if (!$rows) return ['Nothing differs from what the site already has.', true];
        return self::save('tip', implode("\n", $lines), ['tips'=>$rows], $user);
    }

    private static function proposeRemoval(array $a, object $user): array {
        $ids = array_slice(array_values(array_unique(array_filter(array_map('intval', (array)($a['tip_ids'] ?? []))))), 0, TipsterDrafts::MOST);
        if (!$ids) return ['Give the tip ids.', true];
        $lines = [];
        foreach ($ids as $id) {
            $t = TipsterDB::row("SELECT * FROM `".self::t('tips')."` WHERE id=?", [$id]);
            if (!$t) return ["There is no tip $id.", true];
            if (TipsterTips::started($t) || $t->result !== 'pending') return ["{$t->home} v {$t->away} has kicked off or has a result, so it stays on the record.", true];
            $lines[] = "REMOVE tip $id: {$t->home} v {$t->away}, {$t->tip_val} @ {$t->odds}, {$t->kickoff} GMT".((string)$t->booking_code !== '' ? ", slip {$t->booking_code}" : '');
        }
        return self::save('remove', implode("\n", $lines), ['ids'=>$ids], $user);
    }

    /** Takes tips off the site, keeping each whole row for undo. All or none. @return array{0:bool,1:string,2?:array} */
    private static function removeTips(array $ids): array {
        $rows = [];
        foreach ($ids as $id) {
            $t = TipsterDB::row("SELECT * FROM `".self::t('tips')."` WHERE id=?", [(int)$id]);
            if (!$t) return [false, "Tip $id is no longer on the site."];
            if (TipsterTips::started($t) || $t->result !== 'pending') return [false, "{$t->home} v {$t->away} has kicked off or has a result, so it stays on the record."];
            $rows[] = (array)$t;
        }
        foreach ($rows as $r) TipsterDB::query("DELETE FROM `".self::t('tips')."` WHERE id=?", [(int)$r['id']]);
        return [true, '', $rows];
    }

    /** Puts removed tips back under their old ids, unless a match has since started. @return array{0:bool,1:string} */
    private static function restoreTips(array $rows): array {
        foreach ($rows as $r) {
            if (TipsterTips::started((object)$r)) return [false, "{$r['home']} v {$r['away']} has kicked off, so it cannot be put back."];
            if (TipsterDB::val("SELECT COUNT(*) FROM `".self::t('tips')."` WHERE id=?", [(int)$r['id']])) return [false, 'Those tips are already on the site.'];
        }
        foreach ($rows as $r) TipsterDB::insert(self::t('tips'), $r);
        return [true, ''];
    }

    /** Writes tip corrections; refused once any of the matches has started. @return array{0:bool,1:string,2?:array} */
    private static function writeTips(array $rows): array {
        $found = [];
        foreach ($rows as $id => $set) {
            $t = TipsterDB::row("SELECT * FROM `".self::t('tips')."` WHERE id=?", [(int)$id]);
            if (!$t) return [false, "Tip $id is no longer on the site."];
            if (TipsterTips::started($t)) return [false, "{$t->home} v {$t->away} has kicked off, so the tip is locked."];
            $found[(int)$id] = self::tipNow($t);
        }
        $before = [];
        foreach ($rows as $id => $set) {
            $before[$id] = array_intersect_key($found[(int)$id], $set);
            if (isset($set['confidence']) && !$set['confidence']) $set['confidence'] = null;
            TipsterDB::update(self::t('tips'), $set, ['id'=>(int)$id]);
        }
        return [true, '', $before];
    }

    public static function recent(): array { self::migrate(); return TipsterDB::rows("SELECT * FROM `".self::t('mcp_changes')."` ORDER BY id DESC LIMIT 15"); }

    private static function allowed(string $kind, object $user): bool { return TipsterRoles::can((string)$user->role, ['page'=>'cms', 'tip'=>'tips', 'remove'=>'tips'][$kind] ?? 'settings'); }

    private static function writeDetails(array $set, array $social): void {
        foreach ($set as $k => $v) if (isset(self::FIELDS[$k]) || $k === 'logo_url') TipsterDB::setSetting($k, $v);
        if (!$social) return;
        // Social links fill the schema (sameAs) and, when installed, the floating buttons.
        $same = array_filter(array_map('trim', preg_split('/\R+/', (string)TipsterDB::getSetting('seo_social',''))));
        $m = self::socialModule(); $before = (array)($m['links'] ?? []);
        foreach ($social as $k => $v) {
            if (!empty($before[$k])) $same = array_diff($same, [$before[$k]]);
            if ($v !== '') $same[] = $v;
        }
        TipsterDB::setSetting('seo_social', implode("\n", array_slice(array_unique($same), 0, 10)));
        if ($m === null) return;
        $m['links'] = $before; $on = (array)($m['on'] ?? []);
        foreach ($social as $k => $v) { $m['links'][$k] = $v; $on = $v === '' ? array_diff($on, [$k]) : array_merge($on, [$k]); }
        $m['on'] = array_values(array_unique($on));
        TipsterDB::query("UPDATE `".self::t('modules')."` SET settings=? WHERE slug='zuri-social-connect'", [json_encode($m)]);
    }

    private static function pageFields(object $p): array {
        $f = []; foreach (['id','type','title','slug','body','excerpt','status','published_at','seo_title','seo_description','og_image','focus_keyword','canonical_url','noindex','in_nav','in_footer','sort_order'] as $k) $f[$k] = (string)($p->$k ?? '');
        return $f;
    }

    /** @return array{0:bool,1:string} */
    public static function apply(int $id, object $user): array {
        self::migrate(); $T = self::t('mcp_changes');
        $c = TipsterDB::row("SELECT * FROM `$T` WHERE id=? AND status='proposed'", [$id]);
        if (!$c) return [false, 'That change is not waiting. It may already be applied.'];
        if (!self::allowed($c->kind, $user)) return [false, 'This account is not allowed to do that.'];
        if (!TipsterDB::query("UPDATE `$T` SET status='applied', applied_at=? WHERE id=? AND status='proposed'", [tp_now(), $id])->rowCount()) return [false, 'That change was just applied.'];
        $p = json_decode($c->payload, true) ?: []; $note = '';
        if ($c->kind === 'page') {
            $old = $p['id'] ? TipsterCms::byId((int)$p['id']) : null;
            if ($p['id'] && !$old) return self::release($id, 'That page no longer exists.');
            $base = $old ? self::pageFields($old) : ['type'=>$p['type'], 'status'=>'draft'];
            $r = TipsterCms::saveFrom(array_merge($base, $p['fields']));
            if (empty($r['success'])) return self::release($id, $r['message']);
            $before = $old ? self::pageFields($old) : ['created'=>(int)$r['id']]; $note = ' '.$r['url'];
        } elseif ($c->kind === 'tip') {
            $r = self::writeTips($p['tips']);
            if (!$r[0]) return self::release($id, $r[1]);
            $before = ['tips'=>$r[2]];
        } elseif ($c->kind === 'remove') {
            $r = self::removeTips($p['ids']);
            if (!$r[0]) return self::release($id, $r[1]);
            $before = ['rows'=>$r[2]];
        } else {
            $before = ['set'=>self::current(array_merge(array_keys($p['set']), $p['social'] ? ['seo_social'] : [])), 'social'=>[]];
            $have = self::links(); foreach (array_keys($p['social']) as $k) $before['social'][$k] = $have[$k] ?? '';
            self::writeDetails($p['set'], $p['social']);
        }
        TipsterDB::query("UPDATE `$T` SET before_data=? WHERE id=?", [json_encode($before), $id]);
        TipsterDB::audit('mcp.change', "#$id {$c->kind}");
        return [true, "Done.$note Say \"undo change $id\" to reverse it."];
    }
    private static function release(int $id, string $why): array {
        TipsterDB::query("UPDATE `".self::t('mcp_changes')."` SET status='proposed', applied_at=NULL WHERE id=?", [$id]);
        return [false, $why];
    }

    /** @return array{0:bool,1:string} */
    public static function undo(int $id, object $user): array {
        self::migrate(); $T = self::t('mcp_changes');
        $c = TipsterDB::row("SELECT * FROM `$T` WHERE id=? AND status='applied'", [$id]);
        if (!$c) return [false, 'That change is not applied.'];
        if (!self::allowed($c->kind, $user)) return [false, 'This account is not allowed to do that.'];
        $b = json_decode((string)$c->before_data, true) ?: [];
        if ($c->kind === 'page') {
            if (!empty($b['created'])) {
                // Nothing is deleted: a page the assistant made goes back to draft.
                TipsterDB::query("UPDATE `".self::t('cms_pages')."` SET status='draft', in_nav=0, in_footer=0 WHERE id=?", [(int)$b['created']]);
            } else {
                $r = TipsterCms::saveFrom($b);
                if (empty($r['success'])) return [false, $r['message']];
            }
        } elseif ($c->kind === 'tip') {
            $r = self::writeTips($b['tips'] ?? []);
            if (!$r[0]) return [false, $r[1]];
        } elseif ($c->kind === 'remove') {
            $r = self::restoreTips($b['rows'] ?? []);
            if (!$r[0]) return [false, $r[1]];
        } else {
            $set = $b['set'] ?? []; $same = $set['seo_social'] ?? null; unset($set['seo_social']);
            self::writeDetails($set, $b['social'] ?? []);
            if ($same !== null) TipsterDB::setSetting('seo_social', $same);
        }
        TipsterDB::query("UPDATE `$T` SET status='undone' WHERE id=?", [$id]);
        TipsterDB::audit('mcp.undo', "#$id {$c->kind}");
        return [true, 'Put back.'];
    }
}
