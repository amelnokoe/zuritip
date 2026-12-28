<?php
if (!defined('TIPSTER_ROOT')) exit;

/**
 * Sign-in for assistants that cannot send a key (ChatGPT, Claude on the web): OAuth with PKCE.
 * The person signs in on the site and presses Allow. Only hashes of codes and tokens are kept.
 * Paths carry the /mcp suffix so they never collide with another connection on the site.
 */
class TipsterMcpAuth {
    private static function t(string $n): string { return TipsterAi::p().'mcp_'.$n; }
    public static function migrate(): void {
        if (TipsterDB::getSetting('mcp_oauth_db','') === '1') return;
        TipsterDB::query("CREATE TABLE IF NOT EXISTS `".self::t('clients')."` (id VARCHAR(40) NOT NULL PRIMARY KEY, name VARCHAR(80) NOT NULL, redirects TEXT NOT NULL, created_at DATETIME NOT NULL) DEFAULT CHARSET=utf8mb4");
        TipsterDB::query("CREATE TABLE IF NOT EXISTS `".self::t('tokens')."` (id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY, kind VARCHAR(8) NOT NULL, hash CHAR(64) NOT NULL, client_id VARCHAR(40) NOT NULL, user_id BIGINT NOT NULL, epoch INT NOT NULL DEFAULT 0, challenge VARCHAR(128) NOT NULL DEFAULT '', redirect VARCHAR(500) NOT NULL DEFAULT '', expires INT UNSIGNED NOT NULL, KEY hash (hash)) DEFAULT CHARSET=utf8mb4");
        TipsterDB::setSetting('mcp_oauth_db','1');
    }
    public static function issuer(): string { return tp_url('mcp'); }
    public static function resourceUrl(): string { return tp_url('.well-known/oauth-protected-resource/mcp'); }

    private static function json(array $b, int $code = 200): void {
        http_response_code($code); header('Content-Type: application/json'); header('Cache-Control: no-store'); echo json_encode($b, JSON_UNESCAPED_SLASHES); exit;
    }
    public static function resource(): void { self::json(['resource'=>tp_url('mcp'), 'authorization_servers'=>[self::issuer()], 'scopes_supported'=>['admin'], 'bearer_methods_supported'=>['header']]); }
    public static function server(): void {
        self::json(['issuer'=>self::issuer(), 'authorization_endpoint'=>tp_url('mcp/authorize'), 'token_endpoint'=>tp_url('mcp/token'), 'registration_endpoint'=>tp_url('mcp/register'),
            'response_types_supported'=>['code'], 'grant_types_supported'=>['authorization_code','refresh_token'], 'code_challenge_methods_supported'=>['S256'], 'token_endpoint_auth_methods_supported'=>['none'], 'scopes_supported'=>['admin']]);
    }

    private static function redirectOk(string $u): bool {
        $p = parse_url($u); if (!$p || strlen($u) > 500 || isset($p['fragment']) || isset($p['user'])) return false;
        $local = in_array($p['host'] ?? '', ['localhost','127.0.0.1'], true);
        return ($p['scheme'] ?? '') === 'https' || ($local && ($p['scheme'] ?? '') === 'http');
    }

    public static function register(): void {
        self::migrate();
        $guard = 'mcpreg:'.tp_client_ip(); if (TipsterAuth::tooManyAttempts($guard)) self::json(['error'=>'slow_down'], 429);
        TipsterAuth::recordAttempt($guard);
        $in = json_decode((string)file_get_contents('php://input', false, null, 0, 20000), true);
        $uris = array_values(array_filter((array)($in['redirect_uris'] ?? []), 'is_string'));
        if (!$uris || count($uris) > 5 || array_filter($uris, static fn($u) => !self::redirectOk($u))) self::json(['error'=>'invalid_redirect_uri'], 400);
        // Unused registrations older than a day are dropped.
        TipsterDB::query("DELETE FROM `".self::t('clients')."` WHERE created_at<? AND id NOT IN (SELECT client_id FROM `".self::t('tokens')."`)", [date('Y-m-d H:i:s', time() - 86400)]);
        if ((int)TipsterDB::val("SELECT COUNT(*) FROM `".self::t('clients')."`") >= 200) self::json(['error'=>'temporarily_unavailable'], 503);
        $id = 'c_'.bin2hex(random_bytes(16)); $name = mb_substr(trim(strip_tags((string)($in['client_name'] ?? 'AI assistant'))), 0, 80) ?: 'AI assistant';
        TipsterDB::insert(self::t('clients'), ['id'=>$id, 'name'=>$name, 'redirects'=>json_encode($uris), 'created_at'=>tp_now()]);
        self::json(['client_id'=>$id, 'client_name'=>$name, 'redirect_uris'=>$uris, 'token_endpoint_auth_method'=>'none', 'grant_types'=>['authorization_code','refresh_token'], 'response_types'=>['code']], 201);
    }

    public static function authorize(): void {
        self::migrate();
        $post = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST'; $in = $post ? $_POST : $_GET;
        $q = []; foreach (['client_id','redirect_uri','response_type','code_challenge','code_challenge_method','state','scope','resource'] as $k) $q[$k] = is_string($in[$k] ?? null) ? $in[$k] : '';
        $client = TipsterDB::row("SELECT * FROM `".self::t('clients')."` WHERE id=?", [$q['client_id']]);
        $bad = !$client || !in_array($q['redirect_uri'], (array)json_decode($client->redirects ?? '[]', true), true)
            || $q['response_type'] !== 'code' || $q['code_challenge_method'] !== 'S256' || !preg_match('/^[A-Za-z0-9_-]{43,128}$/D', $q['code_challenge']) || strlen($q['state']) > 2000;
        $user = TipsterAuth::currentUser();
        if (!$bad && !$user) tp_redirect(tp_url('auth?next='.urlencode($_SERVER['REQUEST_URI'] ?? '')));
        $may = $user && TipsterRoles::can((string)$user->role, 'tips');
        if ($post && !$bad && $may) {
            if (!TipsterCSRF::check()) { http_response_code(403); exit('Session expired. Go back and try again.'); }
            $sep = strpos($q['redirect_uri'], '?') === false ? '?' : '&';
            if (($in['allow'] ?? '') === '1') {
                $code = bin2hex(random_bytes(32));
                TipsterDB::insert(self::t('tokens'), ['kind'=>'code', 'hash'=>hash('sha256', $code), 'client_id'=>$client->id, 'user_id'=>(int)$user->id, 'epoch'=>(int)($user->auth_epoch ?? 0), 'challenge'=>$q['code_challenge'], 'redirect'=>$q['redirect_uri'], 'expires'=>time() + 300]);
                TipsterDB::audit('mcp.allowed', $client->name);
                $to = $q['redirect_uri'].$sep.http_build_query(array_filter(['code'=>$code, 'state'=>$q['state']], 'strlen'));
            } else $to = $q['redirect_uri'].$sep.http_build_query(array_filter(['error'=>'access_denied', 'state'=>$q['state']], 'strlen'));
            header('Location: '.$to, true, 303); exit;
        }
        $tp_page = ['title'=>'Connect an assistant', 'noindex'=>true];
        require TIPSTER_ROOT.'/templates/partials/header.php';
        echo '<main style="max-width:520px;margin:48px auto;padding:0 18px"><div class="tp-card" style="padding:24px"><h1 style="font-size:22px;margin:0 0 10px">Connect an assistant</h1>';
        if ($bad) echo '<p>This connection request is not valid. Start it again from your assistant.</p>';
        elseif (!$may) echo '<p>Sign in with a staff account to connect an assistant.</p>';
        else {
            echo '<p><b>'.tp_h($client->name).'</b> at <b>'.tp_h((string)parse_url($q['redirect_uri'], PHP_URL_HOST)).'</b> wants to work as '.tp_h($user->name).'.</p>'
               .'<p style="color:var(--white3);font-size:14px">It can post tips, read totals (members, VIP, payments) and change basic site details and pages, as far as your role allows. Every change is shown to you first. It cannot see member contact details, keys or payment settings.</p>'
               .'<form method="post" style="display:flex;gap:10px;flex-wrap:wrap">'.TipsterCSRF::field();
            foreach ($q as $k => $v) echo '<input type="hidden" name="'.tp_h($k).'" value="'.tp_h($v).'">';
            echo '<button class="tp-btn tp-btn-gold" name="allow" value="1">Allow</button><button class="tp-btn tp-btn-ghost" name="allow" value="0">Cancel</button></form>';
        }
        echo '</div></main>';
        require TIPSTER_ROOT.'/templates/partials/footer.php';
    }

    private static function issue(string $client, int $uid, int $epoch): void {
        $a = 'nsa_'.bin2hex(random_bytes(24)); $r = 'nsr_'.bin2hex(random_bytes(24));
        foreach ([['access', $a, 3600], ['refresh', $r, 90 * 86400]] as [$kind, $v, $ttl])
            TipsterDB::insert(self::t('tokens'), ['kind'=>$kind, 'hash'=>hash('sha256', $v), 'client_id'=>$client, 'user_id'=>$uid, 'epoch'=>$epoch, 'expires'=>time() + $ttl]);
        self::json(['access_token'=>$a, 'token_type'=>'Bearer', 'expires_in'=>3600, 'refresh_token'=>$r, 'scope'=>'admin']);
    }

    public static function token(): void {
        self::migrate();
        $guard = 'mcptok:'.tp_client_ip(); if (TipsterAuth::tooManyAttempts($guard)) self::json(['error'=>'slow_down'], 429);
        $f = static fn(string $k) => is_string($_POST[$k] ?? null) ? $_POST[$k] : '';
        $fail = static function () use ($guard) { TipsterAuth::recordAttempt($guard); self::json(['error'=>'invalid_grant'], 400); };
        TipsterDB::query("DELETE FROM `".self::t('tokens')."` WHERE expires<?", [time()]);
        $grant = $f('grant_type');
        if ($grant !== 'authorization_code' && $grant !== 'refresh_token') self::json(['error'=>'unsupported_grant_type'], 400);
        $value = $grant === 'authorization_code' ? $f('code') : $f('refresh_token');
        $row = TipsterDB::row("SELECT * FROM `".self::t('tokens')."` WHERE hash=? AND kind=?", [hash('sha256', $value), $grant === 'authorization_code' ? 'code' : 'refresh']);
        if (!$row || $row->client_id !== $f('client_id')) $fail();
        if ($grant === 'authorization_code') {
            $v = $f('code_verifier');
            if ($row->redirect !== $f('redirect_uri') || !preg_match('/^[A-Za-z0-9._~-]{43,128}$/D', $v) || !hash_equals($row->challenge, rtrim(strtr(base64_encode(hash('sha256', $v, true)), '+/', '-_'), '='))) $fail();
        }
        // Single use: whoever deletes the row gets the new pair.
        if (!TipsterDB::query("DELETE FROM `".self::t('tokens')."` WHERE id=?", [$row->id])->rowCount()) $fail();
        self::issue($row->client_id, (int)$row->user_id, (int)$row->epoch);
    }

    /** The signed-in account behind an access token, or null. */
    public static function user(string $token): ?object {
        if (strncmp($token, 'nsa_', 4) !== 0) return null;
        self::migrate();
        $row = TipsterDB::row("SELECT * FROM `".self::t('tokens')."` WHERE hash=? AND kind='access' AND expires>=?", [hash('sha256', $token), time()]);
        if (!$row) return null;
        $u = TipsterDB::row("SELECT * FROM `".TipsterAi::p()."users` WHERE id=?", [(int)$row->user_id]);
        return $u && (int)($u->auth_epoch ?? 0) === (int)$row->epoch ? $u : null;
    }

    /** Names of assistants signed in this way. */
    public static function signedIn(): array {
        self::migrate();
        return array_map(static fn($r) => $r->name, TipsterDB::rows("SELECT DISTINCT c.name FROM `".self::t('clients')."` c JOIN `".self::t('tokens')."` t ON t.client_id=c.id WHERE t.kind='refresh' AND t.expires>=?", [time()]));
    }
    public static function revokeAll(): void { self::migrate(); TipsterDB::query("DELETE FROM `".self::t('tokens')."`"); }
}
