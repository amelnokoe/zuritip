<?php
if (!defined('TIPSTER_ROOT')) exit;

/** The AI for the app (/api/app/v1/ai…), the owner's controls in the admin, and the scheduled run. */
class TipsterAiApi {
    private static function fail(string $message, int $code = 422): void { tp_json(['success'=>false, 'message'=>$message], $code); }
    private static function member(?object $user): bool { return $user ? TipsterAccess::isVip((int)$user->id) : false; }
    private static function input(): array {
        if (stripos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') !== 0) self::fail('Send JSON.', 415);
        $d = json_decode((string)file_get_contents('php://input', false, null, 0, 10000), true);
        return is_array($d) ? array_filter($d, 'is_string') : [];
    }
    private static function off(): void { if (!TipsterAi::ready()) self::fail('The AI is not switched on yet.', 503); }
    private static function vipOnly(): object {
        $user = TipsterAppApi::currentUser();
        if (!$user) self::fail('Please sign in again.', 401);
        if (!self::member($user)) self::fail('This is for VIP members.', 403);
        return $user;
    }

    public static function show(): void {
        self::off();
        $user = TipsterAppApi::currentUser();
        $member = self::member($user);
        tp_json(['success'=>true, 'member'=>$member, 'picks'=>TipsterAi::picks($member), 'ratings'=>TipsterAi::ratings($member),
            'mine'=>$member ? TipsterAi::mine((int)$user->id) : [],
            'generate'=>$member ? TipsterAi::allowance((int)$user->id, 'generate') : null,
            'chat'=>$member ? TipsterAi::allowance((int)$user->id, 'chat') : null,
            'messages'=>$member ? TipsterAi::messages((int)$user->id) : [],
            'sports'=>TipsterAi::sports()]);
    }

    /** A VIP member asks for fresh picks of their own. One use of their allowance, given back if nothing comes out. */
    public static function generate(): void {
        self::off();
        $user = self::vipOnly();
        $in = self::input();
        $sport = in_array($in['sport'] ?? '', TipsterAi::sports(), true) ? $in['sport'] : 'football';
        $day = static fn(int $i) => date('Y-m-d', time() + $i * 86400);
        $dates = ['today'=>[$day(0)], 'tomorrow'=>[$day(1)], 'upcoming'=>[$day(2), $day(3), $day(4)]][$in['day'] ?? 'today'] ?? [$day(0)];
        $use = TipsterAi::take((int)$user->id, 'generate');
        if (is_string($use)) self::fail($use, 429);
        @set_time_limit(200); ignore_user_abort(true);
        $r = TipsterAiEngine::pick($sport, $dates, 5, (int)$user->id);
        if (!$r['made']) { TipsterAi::giveBack($use); self::fail($r['error'] ?: 'The AI found nothing strong enough. Nothing was used.'); }
        tp_json(['success'=>true, 'made'=>$r['made'], 'mine'=>TipsterAi::mine((int)$user->id), 'generate'=>TipsterAi::allowance((int)$user->id, 'generate')]);
    }

    public static function chat(): void {
        self::off();
        $user = self::vipOnly();
        self::answer((int)$user->id, self::input()['message'] ?? '');
    }

    /** The website's chat bubble: the signed-in session instead of the app's token. */
    public static function webChat(): void {
        TipsterCSRF::verify();
        self::off();
        $uid = (int)(TipsterAccess::uid() ?? 0);
        if (!$uid) self::fail('Please sign in again.', 401);
        if (!TipsterAccess::isVip($uid)) self::fail('This is for VIP members.', 403);
        self::answer($uid, tp_post('message'));
    }

    private static function answer(int $uid, string $raw): void {
        $text = trim(mb_substr(strip_tags($raw), 0, 500));
        if ($text === '') self::fail('Type a question first.');
        $use = TipsterAi::take($uid, 'chat');
        if (is_string($use)) self::fail($use, 429);
        // The AI can take a while; do not hold up the member's other pages meanwhile.
        if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
        @set_time_limit(200); ignore_user_abort(true);
        $r = TipsterAiEngine::reply($uid, $text);
        if (!$r['ok'] || $r['text'] === '') { TipsterAi::giveBack($use); self::fail($r['error'] ?? 'No answer came back. Try again.', 502); }
        TipsterAi::spent($use, $r['in'], $r['out']);
        // Answers that used the web must say where from.
        if (!empty($r['sources'])) $r['text'] .= "\n\nSources:\n".implode("\n", array_column($r['sources'], 'url'));
        $p = TipsterAi::p();
        TipsterDB::insert("{$p}ai_messages", ['user_id'=>$uid, 'role'=>'user', 'content'=>$text, 'created_at'=>tp_now()]);
        TipsterDB::insert("{$p}ai_messages", ['user_id'=>$uid, 'role'=>'assistant', 'content'=>mb_substr($r['text'], 0, 4000), 'created_at'=>tp_now()]);
        tp_json(['success'=>true, 'reply'=>$r['text'], 'chat'=>TipsterAi::allowance($uid, 'chat')]);
    }

    /* ── Admin ────────────────────────────────────────── */
    public static function page(): void {
        TipsterAi::migrate();
        $p = TipsterAi::p();
        $rows = TipsterDB::rows("SELECT * FROM `{$p}ai_picks` WHERE owner_id=0 AND kind IN ('pick','rating') AND kickoff>=? ORDER BY kickoff, id LIMIT 100", [date('Y-m-d 00:00:00', time() - 86400)]);
        $month = TipsterDB::row("SELECT COUNT(*) n, COALESCE(SUM(tokens_in),0) i, COALESCE(SUM(tokens_out),0) o FROM `{$p}ai_usage` WHERE created_at>=?", [date('Y-m-01 00:00:00')]);
        $record = TipsterDB::row("SELECT COALESCE(SUM(result='won'),0) w, COALESCE(SUM(result='lost'),0) l FROM `{$p}ai_picks` WHERE kind='pick' AND owner_id=0 AND created_at>=?", [date('Y-m-d 00:00:00', time() - 30 * 86400)]);
        require TIPSTER_ROOT.'/templates/admin/ai.php';
    }

    public static function admin(array $params = []): void {
        TipsterCSRF::verify();
        $action = $params['action'] ?? '';
        TipsterAuth::requirePerm(in_array($action, ['pick','run'], true) ? 'tips' : 'settings');
        TipsterAi::migrate();
        if ($action === 'save') self::save();
        if ($action === 'test') {
            if (tp_post('what') === 'data') tp_json(TipsterAiSports::test());
            $r = TipsterAiClient::ask('Answer with the single word OK.', [['role'=>'user', 'text'=>'Are you there?']]);
            tp_json(['success'=>$r['ok'], 'message'=>$r['ok'] ? 'The AI answered. Model: '.TipsterAiClient::model().'.' : $r['error']]);
        }
        if ($action === 'run') tp_json(['success'=>true, 'message'=>implode(' ', TipsterAiEngine::run())]);
        if ($action === 'pick') {
            $id = (int)($_POST['id'] ?? 0); $p = TipsterAi::p();
            $row = TipsterDB::row("SELECT * FROM `{$p}ai_picks` WHERE id=? AND owner_id=0", [$id]);
            if (!$row) self::fail('Not found.', 404);
            if (isset($_POST['hidden'])) TipsterDB::update("{$p}ai_picks", ['hidden'=>$_POST['hidden'] === '1' ? 1 : 0], ['id'=>$id]);
            else {
                $pick = mb_substr(tp_post('pick'), 0, 160); $reason = mb_substr(tp_post('reason'), 0, 500); $chance = max(1, min(99, (int)($_POST['probability'] ?? 0)));
                if ($pick === '') self::fail('The pick cannot be empty.');
                $data = ['pick'=>$pick, 'reason'=>$reason, 'probability'=>$chance, 'edited'=>1];
                // A reworded pick can no longer be marked from the score on its own.
                if ($row->kind === 'pick' && $pick !== $row->pick) $data['market'] = '';
                TipsterDB::update("{$p}ai_picks", $data, ['id'=>$id]);
            }
            TipsterDB::audit('ai.pick', "#$id");
            tp_json(['success'=>true, 'message'=>'Saved.']);
        }
        self::fail('Unknown action.', 404);
    }

    private static function save(): void {
        $numbers = ['ai_picks_per_day'=>20, 'ai_free_count'=>20, 'ai_gen_limit'=>500, 'ai_chat_limit'=>1000, 'ai_month_cap'=>1000000, 'ai_match_budget'=>100000];
        foreach ($numbers as $k => $max) if (isset($_POST[$k])) TipsterDB::setSetting($k, max(0, min($max, (int)$_POST[$k])));
        foreach (['ai_enabled','ai_basketball','ai_web_search','ai_badges'] as $k) if (isset($_POST[$k])) TipsterDB::setSetting($k, $_POST[$k] === '1' ? '1' : '0');
        foreach (['ai_gen_period','ai_chat_period'] as $k) if (in_array($_POST[$k] ?? '', ['day','week','month'], true)) TipsterDB::setSetting($k, $_POST[$k]);
        if (in_array($_POST['ai_provider'] ?? '', ['claude','gemini'], true)) TipsterDB::setSetting('ai_provider', $_POST['ai_provider']);
        if (isset(TipsterAiClient::CLAUDE_MODELS[$_POST['ai_claude_model'] ?? ''])) TipsterDB::setSetting('ai_claude_model', $_POST['ai_claude_model']);
        if (isset(TipsterAiClient::GEMINI_MODELS[$_POST['ai_gemini_model'] ?? ''])) TipsterDB::setSetting('ai_gemini_model', tp_post('ai_gemini_model'));
        foreach (['ai_leagues','ai_basketball_leagues'] as $k) if (isset($_POST[$k])) TipsterDB::setSetting($k, implode(',', array_filter(array_map('intval', explode(',', tp_post($k))))));
        if (isset($_POST['ai_about'])) TipsterDB::setSetting('ai_about', mb_substr(tp_post('ai_about'), 0, 3000));
        if (isset($_POST['ai_facts'])) TipsterDB::setSetting('ai_facts', mb_substr(tp_post('ai_facts'), 0, 3000));
        // Keys are write-only: a blank box keeps the saved key.
        foreach (['ai_claude_key','ai_gemini_key','feed_api_key'] as $k) if (tp_post($k) !== '') TipsterDB::setSetting($k, tp_post($k));
        if (TipsterDB::getSetting('cron_secret_key','') === '') TipsterDB::setSetting('cron_secret_key', bin2hex(random_bytes(16)));
        TipsterDB::audit('ai.settings');
        tp_json(['success'=>true, 'message'=>'Saved.']);
    }

    /* ── Scheduled run ────────────────────────────────── */
    public static function cron(): void {
        $key = (string)TipsterDB::getSetting('cron_secret_key','');
        if ($key === '' || !hash_equals($key, tp_get('key'))) { http_response_code(403); echo 'Forbidden'; exit; }
        ignore_user_abort(true);
        header('Content-Type: text/plain; charset=utf-8');
        echo implode("\n", TipsterAiEngine::run());
        echo "\nResults: ".TipsterResults::run();
        exit;
    }
}
