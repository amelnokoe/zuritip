<?php
if (!defined('TIPSTER_ROOT')) exit;

/**
 * One way to ask either Claude or Gemini. Plain HTTPS, because the site runs without Composer.
 * The owner picks the provider and model in Admin → AI. Keys never leave the server.
 */
class TipsterAiClient {
    const PROVIDERS = ['claude'=>'Claude (Anthropic)', 'gemini'=>'Gemini (Google)'];
    const CLAUDE_MODELS = ['claude-opus-5-6'=>'Claude Opus 5.6: best analysis, $4 / $20 per million tokens', 'claude-sonnet-5-6'=>'Claude Sonnet 5.6: cheaper, $2 / $10', 'claude-haiku-5-5'=>'Claude Haiku 5.5: cheapest, $0.10 / $0.50'];
    const GEMINI_MODEL = 'gemini-3.8-flash';
    const GEMINI_MODELS = [
        'gemini-3.8-flash'=>'Gemini 3.8 Flash: good all-rounder, $1.50 / $7.50 per million tokens',
        'gemini-3.5-flash-lite'=>'Gemini 3.5 Flash-Lite: cheapest, $0.30 / $2.50',
        'gemini-4-hydrogen'=>'Gemini 4 Hydrogen: $1.50 / $7.50',
        'gemini-helium'=>'Gemini Helium: $1.50 / $7.50',
        'gemini-3.1-pro-preview'=>'Gemini 3.1 Pro (preview): $2 / $12, paid keys only',
        'gemini-4-neon'=>'Gemini 4 Neon: $3 / $15, paid keys only',
        'gemini-4-carbon'=>'Gemini 4 Carbon: most expensive, $4 / $20, paid keys only',
    ];

    public static function provider(): string { return TipsterDB::getSetting('ai_provider','claude') === 'gemini' ? 'gemini' : 'claude'; }
    public static function key(?string $p = null): string { return trim((string)TipsterDB::getSetting('ai_'.($p ?: self::provider()).'_key','')); }
    public static function model(?string $p = null): string {
        $p = $p ?: self::provider();
        $m = trim((string)TipsterDB::getSetting('ai_'.$p.'_model',''));
        if ($p === 'claude') return isset(self::CLAUDE_MODELS[$m]) ? $m : 'claude-opus-5-6';
        return isset(self::GEMINI_MODELS[$m]) ? $m : self::GEMINI_MODEL;
    }

    /** Web search is used with Claude only: Google's terms for Gemini search do not fit published picks. */
    public static function searches(): bool { return self::provider() === 'claude' && TipsterDB::getSetting('ai_web_search','1') !== '0'; }

    /**
     * @param array      $messages [['role'=>'user'|'assistant','text'=>string], …] ending with the user's turn
     * @param array|null $schema   JSON schema; when given, 'data' holds the decoded answer
     * @param int        $searches most web searches this request may run (Claude only)
     * @return array{ok:bool, sources?:array, text?:string, data?:array, in?:int, out?:int, error?:string}
     */
    public static function ask(string $system, array $messages, ?array $schema = null, int $searches = 0): array {
        $p = self::provider();
        if (self::key($p) === '') return ['ok'=>false, 'error'=>'No API key is saved for '.self::PROVIDERS[$p].'.'];
        $r = $p === 'gemini' ? self::gemini($system, $messages, $schema) : self::claude($system, $messages, $schema, self::searches() ? $searches : 0);
        if ($r['ok'] && $schema) {
            $data = json_decode($r['text'], true);
            if (!is_array($data)) return ['ok'=>false, 'error'=>'The AI answer could not be read. Try again.'];
            $r['data'] = $data;
        }
        return $r;
    }

    private static function claude(string $system, array $messages, ?array $schema, int $searches): array {
        $model = self::model('claude');
        $body = ['model'=>$model, 'max_tokens'=>16000, 'system'=>$system,
                 'messages'=>array_map(static fn($m) => ['role'=>$m['role'], 'content'=>empty($m['image']) ? $m['text']
                     : [['type'=>'image', 'source'=>['type'=>'base64', 'media_type'=>$m['image']['mime'], 'data'=>$m['image']['data']]], ['type'=>'text', 'text'=>$m['text']]]], $messages),
                 'output_config'=>['effort'=>$schema ? 'medium' : 'low']];
        if ($schema) $body['output_config']['format'] = ['type'=>'json_schema', 'schema'=>$schema];
        // Chat answers must show their sources, which the basic search always returns.
        if ($searches) $body['tools'] = [['type'=>$schema && $model !== 'claude-haiku-5-5' ? 'web_search_20260318' : 'web_search_20250305', 'name'=>'web_search', 'max_uses'=>$searches]];
        $head = ['x-api-key: '.self::key('claude'), 'anthropic-version: 2026-10-21'];
        if ($model !== 'claude-haiku-5-5') { $body['fallbacks'] = 'default'; $head[] = 'anthropic-beta: server-side-fallback-2026-07-01'; }
        $in = 0; $out = 0;
        for ($turn = 0; ; $turn++) {
            [$code, $j, $raw] = self::post((string)TipsterConfig::get('ai_claude_url', 'https://api.anthropic.com/v1/messages'), $head, $body);
            if ($code !== 200 || !is_array($j)) return self::failed('Claude', $code, $j['error']['message'] ?? '');
            $in += (int)($j['usage']['input_tokens'] ?? 0); $out += (int)($j['usage']['output_tokens'] ?? 0);
            $stop = (string)($j['stop_reason'] ?? '');
            if ($stop !== 'pause_turn' || $turn >= 3) break;
            // A long search pauses: send the turn back exactly as it came and it carries on.
            $was = json_decode($raw);
            $body['messages'][] = ['role'=>'assistant', 'content'=>$was->content];
            if (!empty($was->container->id)) $body['container'] = $was->container->id;
        }
        if ($stop !== 'end_turn') return ['ok'=>false, 'error'=>$stop === 'refusal' ? 'The AI declined to answer that.' : 'The AI answer was cut off. Try again.'];
        $text = ''; $sources = [];
        foreach ((array)($j['content'] ?? []) as $b) {
            // Anything said before a search is thinking aloud; the answer follows the last result.
            if (substr((string)($b['type'] ?? ''), -12) === '_tool_result') $text = '';
            if (($b['type'] ?? '') !== 'text') continue;
            $text .= $b['text'];
            foreach ((array)($b['citations'] ?? []) as $c) if (preg_match('#^https?://#', (string)($c['url'] ?? ''))) $sources[$c['url']] = ['url'=>$c['url'], 'title'=>mb_substr((string)($c['title'] ?? ''), 0, 90)];
        }
        return ['ok'=>true, 'text'=>trim($text), 'in'=>$in, 'out'=>$out, 'sources'=>array_slice(array_values($sources), 0, 4)];
    }

    private static function gemini(string $system, array $messages, ?array $schema): array {
        $body = ['systemInstruction'=>['parts'=>[['text'=>$system]]],
                 'contents'=>array_map(static fn($m) => ['role'=>$m['role'] === 'assistant' ? 'model' : 'user', 'parts'=>array_merge(empty($m['image']) ? [] : [['inlineData'=>['mimeType'=>$m['image']['mime'], 'data'=>$m['image']['data']]]], [['text'=>$m['text']]])], $messages),
                 'generationConfig'=>['maxOutputTokens'=>16000]];
        if ($schema) $body['generationConfig'] += ['responseMimeType'=>'application/json', 'responseJsonSchema'=>$schema];
        $base = (string)TipsterConfig::get('ai_gemini_url', 'https://generativelanguage.googleapis.com/v1beta/models/');
        [$code, $j] = self::post($base.self::model('gemini').':generateContent', ['x-goog-api-key: '.self::key('gemini')], $body);
        if ($code !== 200 || !is_array($j)) return self::failed('Gemini', $code, $j['error']['message'] ?? '');
        $c = $j['candidates'][0] ?? [];
        if (($c['finishReason'] ?? '') !== 'STOP') return ['ok'=>false, 'error'=>'The AI did not finish its answer. Try again.'];
        $text = '';
        foreach ((array)($c['content']['parts'] ?? []) as $part) if (empty($part['thought'])) $text .= $part['text'] ?? '';
        $u = $j['usageMetadata'] ?? [];
        return ['ok'=>true, 'text'=>trim($text), 'in'=>(int)($u['promptTokenCount'] ?? 0), 'out'=>(int)($u['candidatesTokenCount'] ?? 0)];
    }

    private static function post(string $url, array $headers, array $body): array {
        if (!function_exists('curl_init')) return [0, null];
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_POST=>true, CURLOPT_POSTFIELDS=>json_encode($body), CURLOPT_RETURNTRANSFER=>true,
            CURLOPT_HTTPHEADER=>array_merge($headers, ['Content-Type: application/json']), CURLOPT_CONNECTTIMEOUT=>8, CURLOPT_TIMEOUT=>170]);
        $raw = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
        return [$code, is_string($raw) ? json_decode($raw, true) : null, is_string($raw) ? $raw : ''];
    }

    private static function failed(string $who, int $code, string $detail): array {
        if ($detail !== '') error_log("[ai] $who $code: $detail");
        $why = $code === 401 || $code === 403 ? 'the API key was not accepted' : ($code === 429 ? 'the usage limit was reached' : ($code ? "error $code" : 'it could not be reached'));
        return ['ok'=>false, 'error'=>"$who: $why.".($detail !== '' && $code === 400 ? ' '.substr($detail, 0, 200) : '')];
    }
}
