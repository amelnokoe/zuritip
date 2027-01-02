<?php
if (!defined('TIPSTER_ROOT')) exit;

/**
 * Connection for the owner's AI assistant (Model Context Protocol over HTTPS, at /mcp).
 * A secret key (stored only as a hash) or a sign-in (TipsterMcpAuth). Posting tips and the extra
 * tools (TipsterMcpTools) all go through a preview and a confirmation.
 */
class TipsterMcp {
    const VERSIONS = ['2025-11-25', '2025-06-18', '2025-03-26'];

    public static function newKey(int $owner): string {
        $key = 'ns_'.bin2hex(random_bytes(24));
        TipsterDB::setSetting('mcp_key_hash', hash('sha256', $key));
        TipsterDB::setSetting('mcp_owner', (string)$owner);
        TipsterDB::setSetting('mcp_last_used', '');
        TipsterDB::audit('mcp.key_created');
        return $key;
    }
    public static function revoke(): void { TipsterDB::setSetting('mcp_key_hash', ''); TipsterMcpAuth::revokeAll(); TipsterDB::audit('mcp.key_revoked'); }
    public static function connected(): bool { return TipsterDB::getSetting('mcp_key_hash','') !== ''; }

    private static function send(int $code, ?array $body = null): void {
        http_response_code($code);
        header('Cache-Control: no-store');
        if ($body !== null) { header('Content-Type: application/json'); echo json_encode($body, JSON_UNESCAPED_SLASHES); }
        exit;
    }
    private static function error($id, int $code, string $message, int $http = 200): void { self::send($http, ['jsonrpc'=>'2.0', 'id'=>$id, 'error'=>['code'=>$code, 'message'=>$message]]); }

    private static function bearer(): string {
        $h = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
        if ($h === '' && function_exists('getallheaders')) foreach (getallheaders() as $k => $v) if (strcasecmp($k, 'Authorization') === 0) $h = $v;
        return preg_match('/^Bearer\s+(\S+)$/i', trim($h), $m) ? $m[1] : '';
    }

    /** The account the key acts for, if the key is right and that account may still post tips. */
    private static function owner(): ?object {
        $hash = (string)TipsterDB::getSetting('mcp_key_hash',''); $key = self::bearer();
        if ($key === '') return null;
        if ($hash !== '' && hash_equals($hash, hash('sha256', $key))) $u = TipsterDB::row("SELECT * FROM `".TipsterAi::p()."users` WHERE id=?", [(int)TipsterDB::getSetting('mcp_owner','0')]);
        else $u = TipsterMcpAuth::user($key);
        return $u && ($u->status ?? 'active') === 'active' && TipsterRoles::can((string)$u->role, 'tips') ? $u : null;
    }

    public static function handle(): void {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { header('Allow: POST'); self::send(405); }
        // A web page in someone's browser has no business here.
        $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
        if ($origin !== '' && !in_array(parse_url($origin, PHP_URL_HOST), [parse_url(tp_url(), PHP_URL_HOST), explode(':', TIPSTER_HOST)[0], 'claude.ai'], true)) self::send(403);
        $guard = 'mcp:'.tp_client_ip();
        if (TipsterAuth::tooManyAttempts($guard)) self::send(429);
        $user = self::owner();
        if (!$user) {
            if (self::bearer() !== '') TipsterAuth::recordAttempt($guard);
            header('WWW-Authenticate: Bearer resource_metadata="'.TipsterMcpAuth::resourceUrl().'", scope="admin"');
            self::send(401, ['error'=>'A valid Naval Stakes key is needed.']);
        }
        $raw = (string)file_get_contents('php://input', false, null, 0, 3000000);
        $m = json_decode($raw, true);
        if (!is_array($m) || !isset($m['method']) || !is_string($m['method'])) self::error(null, -32700, 'Send one JSON-RPC message.', 400);
        $id = $m['id'] ?? null; $method = $m['method']; $params = (array)($m['params'] ?? []);
        // Newer clients try a newer handshake first; this answer tells them to use initialize.
        $asked = $_SERVER['HTTP_MCP_PROTOCOL_VERSION'] ?? '';
        if ($method !== 'initialize' && ($method === 'server/discover' || ($asked !== '' && !in_array($asked, self::VERSIONS, true)))) self::error($id, -32600, 'Start with initialize.', 400);
        if ($id === null) self::send(202);
        if ((string)TipsterDB::getSetting('mcp_last_used','') < date('Y-m-d H:i:s', time() - 60)) TipsterDB::setSetting('mcp_last_used', tp_now());
        $ok = static fn(array $result) => self::send(200, ['jsonrpc'=>'2.0', 'id'=>$id, 'result'=>$result]);
        if ($method === 'initialize') {
            $v = (string)($params['protocolVersion'] ?? '');
            $ok(['protocolVersion'=>in_array($v, self::VERSIONS, true) ? $v : '2025-06-18', 'capabilities'=>['tools'=>new stdClass], 'serverInfo'=>['name'=>'naval-stakes', 'title'=>'Naval Stakes', 'version'=>'1.0'],
                 'instructions'=>'Use these tools to run Naval Stakes: post picks, answer questions about the numbers, and make basic changes to site details, logo and pages. Changes: propose, show, apply only after a clear yes. To correct a posted tip before kickoff use propose_tip_edit, show it, then apply_change after a yes. To take off a pick that should not be there use propose_tip_removal the same way. For picks, always: collect the picks, ask for anything missing (never guess odds or times), call draft_tips, show every row back as a table, and only after the person clearly says yes call publish_draft. Times are GMT. Naval Banger slips are a separate paid product: use list_bangers, publish_banger and update_banger for them, never the tip tools.'.TipsterResults::INSTRUCTIONS]);
        }
        if ($method === 'ping') $ok([]);
        if ($method === 'tools/list') $ok(['tools'=>array_merge(self::tools(), TipsterResults::tools(), TipsterBanger::tools(), TipsterMcpTools::tools($user))]);
        if ($method === 'tools/call') {
            [$text, $failed] = TipsterBanger::call((string)($params['name'] ?? ''), (array)($params['arguments'] ?? []), $user) ?? TipsterResults::call((string)($params['name'] ?? ''), (array)($params['arguments'] ?? []), $user)
                ?? TipsterMcpTools::call((string)($params['name'] ?? ''), (array)($params['arguments'] ?? []), $user) ?? self::call((string)($params['name'] ?? ''), (array)($params['arguments'] ?? []), $user);
            $ok(['content'=>[['type'=>'text', 'text'=>$text]], 'isError'=>$failed]);
        }
        self::error($id, -32601, 'Method not found.');
    }

    private static function tools(): array {
        $obj = static fn(array $props, array $need = []) => ['type'=>'object', 'properties'=>$props ?: new stdClass, 'required'=>$need];
        $s = static fn(string $d) => ['type'=>'string', 'description'=>$d];
        $tip = $obj([
            'sport'=>['type'=>'string', 'enum'=>['football','basketball']], 'home'=>$s('Home team'), 'away'=>$s('Away team'), 'league'=>$s('League or competition, if known'),
            'market'=>$s('The heading the pick sits under, for example "1st Half Fouls Over/Under", when there is one'), 'tip'=>$s('The pick, for example "Porto to win" or "Over 2.5 goals"'), 'odds'=>['type'=>'number', 'description'=>'Decimal odds exactly as the person gave them'],
            'kickoff'=>$s('YYYY-MM-DD HH:MM in GMT'), 'access'=>['type'=>'string', 'enum'=>['free','vip'], 'description'=>'vip is for paying members only'],
            'stake'=>['type'=>'string', 'enum'=>['low','medium','high']], 'confidence'=>['type'=>'integer', 'minimum'=>0, 'maximum'=>100], 'banker'=>['type'=>'boolean'], 'booking_code'=>$s('Bet slip booking code, if given'),
        ], ['home','away','tip','odds','kickoff','access']);
        $tool = static fn(string $name, string $desc, array $schema, bool $reads) => ['name'=>$name, 'description'=>$desc, 'inputSchema'=>$schema, 'annotations'=>['readOnlyHint'=>$reads, 'destructiveHint'=>false, 'openWorldHint'=>false]];
        return [
            $tool('get_posting_rules', 'Today\'s date and time on the site and what each tip needs. Call first.', $obj([]), true),
            $tool('list_recent_tips', 'The latest tips on the site, to avoid posting one twice.', $obj([]), true),
            $tool('draft_tips', 'Saves picks as a draft and returns them for checking. Nothing is published.', $obj(['tips'=>['type'=>'array', 'items'=>$tip, 'minItems'=>1, 'maxItems'=>TipsterDrafts::MOST]], ['tips']), false),
            $tool('publish_draft', 'Puts a draft on the live site, where members see it. Call only after showing the draft to the person and getting a clear yes.', $obj(['draft_id'=>['type'=>'integer'], 'person_said'=>$s('The person\'s own words confirming this draft')], ['draft_id','person_said']), false),
            $tool('discard_draft', 'Throws away a draft that is wrong or not wanted.', $obj(['draft_id'=>['type'=>'integer']], ['draft_id']), false),
        ];
    }

    /** @return array{0:string,1:bool} the answer and whether it is an error */
    private static function call(string $name, array $a, object $user): array {
        $p = TipsterAi::p(); $inAdmin = TipsterDB::getSetting('mcp_publish','chat') === 'admin';
        switch ($name) {
            case 'get_posting_rules':
                return ['Now: '.date('l j F Y, H:i').' GMT. Each tip needs home, away, the pick, decimal odds, kickoff (YYYY-MM-DD HH:MM, GMT) and free or vip. Optional: league, sport (football or basketball), stake (low, medium, high), confidence 0-100, banker, booking code. '.($inAdmin ? 'Publishing is done by the person in the site admin, under Post with AI.' : 'Publish only after the person says yes.'), false];
            case 'list_recent_tips':
                $rows = TipsterDB::rows("SELECT id,home,away,tip_val,odds,kickoff,access,result,booking_code FROM `{$p}tips` ORDER BY published_at DESC, id DESC LIMIT 25");
                return [$rows ? implode("\n", array_map(static fn($r) => "tip {$r->id} | {$r->kickoff} | {$r->home} v {$r->away} | {$r->tip_val} @ {$r->odds} | {$r->access} | {$r->result}".($r->booking_code !== '' ? " | slip {$r->booking_code}" : ''), $rows)) : 'No tips yet.', false];
            case 'draft_tips':
                $in = array_values(array_filter((array)($a['tips'] ?? []), 'is_array'));
                if (!$in || count($in) > TipsterDrafts::MOST) return ['Send between 1 and '.TipsterDrafts::MOST.' tips.', true];
                if (TipsterDrafts::madeToday() >= 40) return ['Too many drafts today. Publish or discard some in the site admin.', true];
                $tips = []; $problems = []; $lines = [];
                foreach ($in as $i => $raw) {
                    [$t, $errors] = TipsterDrafts::clean($raw);
                    if ($errors) $problems[] = 'Tip '.($i + 1).' ('.$t['home'].' v '.$t['away'].') needs '.implode(', ', $errors).'.';
                    $tips[] = $t;
                    $lines[] = ($i + 1).". {$t['home']} v {$t['away']} | {$t['tip']} @ ".number_format($t['odds'], 2)." | {$t['kickoff']} GMT | ".strtoupper($t['access']).($t['league'] ? " | {$t['league']}" : '').($t['booking_code'] ? " | code {$t['booking_code']}" : '').(!$errors && TipsterDrafts::already($t) ? ' | ALREADY ON THE SITE' : '');
                }
                if ($problems) return ["Nothing was saved. Ask the person for the missing details:\n".implode("\n", $problems), true];
                $id = TipsterDrafts::create($tips, 'assistant');
                return ["Draft $id saved, NOT published.\n".implode("\n", $lines)."\n".($inAdmin ? 'Tell the person to check and publish it in the site admin under Post with AI.' : "Show these rows and ask: publish these? Only on a clear yes call publish_draft with draft_id $id."), false];
            case 'publish_draft':
                if ($inAdmin) return ['The owner has set publishing to the admin only. Ask them to publish it under Post with AI.', true];
                $said = trim(mb_substr((string)($a['person_said'] ?? ''), 0, 200));
                if ($said === '') return ['Ask the person to confirm first.', true];
                TipsterDB::audit('mcp.confirm', 'draft #'.(int)($a['draft_id'] ?? 0).' person said: '.$said);
                $r = TipsterDrafts::publish((int)($a['draft_id'] ?? 0), (int)$user->id);
                return [$r['message'], !$r['ok']];
            case 'discard_draft':
                return TipsterDrafts::discard((int)($a['draft_id'] ?? 0)) ? ['Draft removed.', false] : ['That draft is not open.', true];
        }
        return ['No such tool.', true];
    }
}
