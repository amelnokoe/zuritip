<?php
if (!defined('TIPSTER_ROOT')) exit;

/**
 * Text messages through mNotify (BMS API v2): settings, templates, a queue and a log.
 *
 * Account messages (payment, VIP, expiry) go to any member with a number.
 * Result alerts go only to members who ticked the box, once per slip per member.
 */
class TipsterSms {
    const API = 'https://api.mnotify.com/api';
    /** Countries mNotify's quick send delivers to; other numbers are dropped by them. */
    const REACHABLE = ['233', '221', '225'];
    const AUDIENCES = ['vip'=>'VIP members', 'regular'=>'Regular members', 'all'=>'Everyone'];

    /** key => [label, when it is sent, default text, can be switched on/off] */
    const TEMPLATES = [
        'welcome'     => ['New VIP', 'A member without active VIP pays for a plan.', 'Hi {username}, payment of GHS {amount} confirmed. Welcome to Naval Stakes VIP ({plan}), active until {expiry}.', true],
        'renewal'     => ['VIP renewal', 'A member with active VIP pays again.', 'Hi {username}, payment confirmed. Your Naval Stakes VIP now runs until {expiry}. Thank you!', true],
        'granted'     => ['VIP given by admin', 'You press Grant VIP on the Members page.', 'Hi {username}, your Naval Stakes VIP is active until {expiry}. Today\'s predictions: {site}', true],
        'not_found'   => ['Payment not found', 'You reject a manual payment and choose to tell the member.', 'Hi {username}, we could not confirm your payment. Check you used {username} as reference, or contact us: {site}', true],
        'expiry'      => ['VIP ending', 'The day before a member\'s VIP ends.', 'Hi {username}, your Naval Stakes VIP ends {expiry}. Renew: {site}/pricing', true],
        'vip_new'     => ['New VIP prediction', 'A VIP prediction is published, only if new-prediction texts are switched on. It names no slip, so {slip}, {games} and {odds} stay empty.', 'Hi {username}, a new VIP prediction is up on Naval Stakes. See it: {site}/vip-tips', false],
        'banger_welcome' => ['Naval Banger joined', 'A VIP member buys Naval Banger.', 'Hi {username}, you are in! Naval Banger is yours until {expiry}. {site}/naval-banger', true],
        'banger_new'  => ['New Naval Banger', 'A Banger is published, only if new-prediction texts are switched on.', 'Hi {username}, a new Naval Banger is up. See it: {site}/naval-banger', false],
        'vip_won_vip'     => ['VIP slip won: to VIP members', 'You send a result alert.', 'Hi {username}, our prediction WON! VIP slip {slip} ({games} games, {odds} odds) was successful. {site}', false],
        'vip_won_regular' => ['VIP slip won: to regular members', 'You send a result alert.', 'Hi {username}, our VIP prediction slip {slip} ({odds} odds) WON. Get the next one: {site}/pricing', false],
        'free_won'    => ['Free slip won', 'You send a result alert.', 'Hi {username}, our free prediction slip {slip} ({odds} odds) WON. More at {site}', false],
        'vip_lost'    => ['VIP slip lost', 'Only if lost-slip messages are switched on.', 'Hi {username}, VIP prediction slip {slip} did not win this time. New predictions: {site}', false],
        'free_lost'   => ['Free slip lost', 'Only if lost-slip messages are switched on.', 'Hi {username}, free prediction slip {slip} did not win this time. New predictions: {site}', false],
    ];
    const VARS = ['{username}', '{slip}', '{games}', '{odds}', '{plan}', '{amount}', '{expiry}', '{site}'];

    private static function p(): string { return TipsterConfig::get('db_prefix', 'tp_'); }

    public static function migrate(): void {
        static $done = false;
        if ($done) return;
        if (TipsterDB::getSetting('sms_db_version', '') !== '1') {
            $p = self::p();
            TipsterDB::query("CREATE TABLE IF NOT EXISTS `{$p}sms_log` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT, `user_id` bigint(20) NOT NULL DEFAULT 0, `phone` varchar(20) NOT NULL DEFAULT '', `kind` varchar(20) NOT NULL,
  `message` varchar(700) NOT NULL, `status` varchar(10) NOT NULL DEFAULT 'queued', `error` varchar(250) NOT NULL DEFAULT '', `provider_id` varchar(60) NOT NULL DEFAULT '',
  `dedupe` varchar(90) DEFAULT NULL, `created_at` datetime NOT NULL, `sent_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`), UNIQUE KEY `dedupe` (`dedupe`), KEY `status` (`status`), KEY `user_id` (`user_id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
            if (!TipsterDB::row("SHOW COLUMNS FROM `{$p}users` LIKE 'sms_optin'"))
                TipsterDB::query("ALTER TABLE `{$p}users` ADD `sms_optin` tinyint(1) NOT NULL DEFAULT 0");
            TipsterDB::setSetting('sms_db_version', '1');
        }
        $done = true;
    }

    /* ── Settings ─────────────────────────────────────── */
    public static function key(): string { return trim((string)TipsterDB::getSetting('mnotify_api_key', '')); }
    public static function sender(): string { return trim((string)TipsterDB::getSetting('sms_sender', 'NavalStakes')); }
    public static function enabled(): bool { return (bool)(int)TipsterDB::getSetting('sms_enabled', 0) && self::key() !== '' && self::sender() !== ''; }
    public static function lostAllowed(): bool { return (bool)(int)TipsterDB::getSetting('sms_lost_enabled', 0); }
    public static function newAllowed(): bool { return (bool)(int)TipsterDB::getSetting('sms_new_enabled', 0); }
    public static function phoneRequired(): bool { return (bool)(int)TipsterDB::getSetting('sms_require_phone', 1); }
    public static function on(string $kind): bool { return (bool)(int)TipsterDB::getSetting('sms_on_'.$kind, 1); }
    public static function template(string $kind): string {
        $t = trim((string)TipsterDB::getSetting('sms_tpl_'.$kind, ''));
        return $t !== '' ? $t : self::TEMPLATES[$kind][2];
    }

    /* ── Numbers and text ─────────────────────────────── */

    /** Digits with country code (233241234567), or '' when it is not a usable number. A leading 0 means Ghana. */
    public static function phone(string $raw): string {
        $raw = trim($raw);
        if ($raw === '' || preg_match('/[^0-9+\s().\-]/', $raw)) return '';
        $plus = $raw[0] === '+';
        $d = preg_replace('/\D/', '', $raw);
        if (!$plus && strpos($d, '00') === 0) { $d = substr($d, 2); $plus = true; }
        if (!$plus && strlen($d) === 10 && $d[0] === '0') $d = '233'.substr($d, 1);
        elseif (!$plus && strlen($d) < 11) return '';
        if (strpos($d, '2330') === 0) $d = '233'.substr($d, 4);
        if (strpos($d, '233') === 0 && strlen($d) !== 12) return '';
        return strlen($d) >= 10 && strlen($d) <= 15 ? $d : '';
    }
    public static function reachable(string $phone): bool { return in_array(substr($phone, 0, 3), self::REACHABLE, true); }

    public static function render(string $template, array $vars): string {
        $vars += ['site'=>preg_replace('#^https?://#', '', rtrim(tp_url(''), '/'))];
        $map = [];
        foreach (self::VARS as $v) $map[$v] = (string)($vars[trim($v, '{}')] ?? '');
        return mb_substr(trim(strtr($template, $map)), 0, 700);
    }

    /** How many SMS a text costs. Characters outside the GSM alphabet shorten each part. */
    public static function parts(string $text): int {
        $gsm = preg_match('/^[A-Za-z0-9 \r\n@£$¥èéùìòÇØøÅåΔ_ΦΓΛΩΠΨΣΘΞÆæßÉ!"#¤%&\'()*+,\-.\/:;<=>?¡ÄÖÑÜ§¿äöñüà^{}\\\\\[~\]|€]*$/u', $text);
        $n = mb_strlen($text) + ($gsm ? preg_match_all('/[\^{}\\\\\[~\]|€]/u', $text) : 0);
        [$one, $many] = $gsm ? [160, 153] : [70, 67];
        return $n <= $one ? 1 : (int)ceil($n / $many);
    }

    public static function sample(): array {
        return ['username'=>'kofi', 'slip'=>'FOV607', 'games'=>'5', 'odds'=>'12.40', 'plan'=>'Weekly VIP', 'amount'=>'400.00', 'expiry'=>date('d M Y', time() + 7 * 86400)];
    }

    /* ── mNotify ──────────────────────────────────────── */

    /** @return array{ok:bool,data:array,error:string,unknown:bool} The key travels in the address, so it is never logged or returned. */
    private static function call(string $method, string $path, ?array $body = null): array {
        $key = self::key();
        if ($key === '') return ['ok'=>false, 'data'=>[], 'error'=>'No mNotify API key is saved.', 'unknown'=>false];
        $base = (string)TipsterConfig::get('mnotify_base', self::API);
        $c = curl_init($base.$path.'?key='.rawurlencode($key));
        curl_setopt_array($c, [CURLOPT_RETURNTRANSFER=>true, CURLOPT_CONNECTTIMEOUT=>8, CURLOPT_TIMEOUT=>15, CURLOPT_CUSTOMREQUEST=>$method,
            CURLOPT_HTTPHEADER=>['Content-Type: application/json', 'Accept: application/json']]);
        if ($body !== null) curl_setopt($c, CURLOPT_POSTFIELDS, json_encode($body));
        $raw = curl_exec($c);
        $http = (int)curl_getinfo($c, CURLINFO_HTTP_CODE);
        $errno = curl_errno($c);
        curl_close($c);
        if ($raw === false) {
            $never = in_array($errno, [CURLE_COULDNT_RESOLVE_HOST, CURLE_COULDNT_CONNECT], true);
            return ['ok'=>false, 'data'=>[], 'error'=>$never ? 'Could not reach mNotify.' : 'No answer from mNotify; it may or may not have been sent.', 'unknown'=>!$never];
        }
        $j = json_decode((string)$raw, true);
        if (!is_array($j)) return ['ok'=>false, 'data'=>[], 'error'=>"mNotify answered with an error ($http).", 'unknown'=>false];
        $ok = $http < 300 && ($j['status'] ?? '') === 'success';
        $msg = str_replace($key, '***', mb_substr(strip_tags((string)($j['message'] ?? '')), 0, 200));
        return ['ok'=>$ok, 'data'=>$j, 'error'=>$ok ? '' : ($msg ?: "mNotify refused the request ($http)."), 'unknown'=>false];
    }

    public static function balance(): array {
        $r = self::call('GET', '/balance/sms');
        if (!$r['ok']) return ['ok'=>false, 'message'=>$r['error']];
        $n = (int)($r['data']['balance'] ?? 0) + (int)($r['data']['bonus'] ?? 0);
        return ['ok'=>true, 'balance'=>$n, 'message'=>"SMS balance: $n (including bonus)."];
    }
    public static function senderStatus(): string {
        $r = self::call('POST', '/senderid/status', ['sender_name'=>self::sender()]);
        return $r['ok'] ? 'Sender ID "'.self::sender().'": '.strip_tags((string)($r['data']['summary']['status'] ?? 'unknown')).'.' : $r['error'];
    }
    public static function registerSender(): array {
        $r = self::call('POST', '/senderid/register', ['sender_name'=>self::sender(), 'purpose'=>'Account notices and sports prediction result updates to our registered members']);
        return ['ok'=>$r['ok'], 'message'=>$r['ok'] ? 'Sender ID sent to mNotify for approval.' : $r['error']];
    }
    public static function delivery(string $campaign): array {
        if (!preg_match('/^[A-Za-z0-9\-]{6,60}$/', $campaign)) return ['ok'=>false, 'message'=>'There is no delivery report for that message.'];
        $r = self::call('GET', '/campaign/'.$campaign);
        if (!$r['ok']) return ['ok'=>false, 'message'=>$r['error']];
        $out = [];
        foreach ((array)($r['data']['report'] ?? []) as $row) if (!empty($row['status'])) $out[] = strip_tags(($row['recipient'] ?? '').' '.$row['status']);
        return ['ok'=>true, 'message'=>$out ? implode(', ', array_slice($out, 0, 20)) : 'No delivery report yet. Try again in a minute.'];
    }

    /* ── Queue ────────────────────────────────────────── */

    /** Adds one message. Returns its id, or 0 when this one was already queued before (same dedupe key). */
    private static function queue(int $uid, string $phone, string $kind, string $message, ?string $dedupe = null): int {
        self::migrate();
        $st = TipsterDB::query("INSERT IGNORE INTO `".self::p()."sms_log` (user_id,phone,kind,message,dedupe,created_at) VALUES (?,?,?,?,?,?)",
            [$uid, $phone, $kind, $message, $dedupe, tp_now()]);
        return $st->rowCount() ? (int)TipsterDB::pdo()->lastInsertId() : 0;
    }

    /** Sends one queued message. The claim makes sure two people pressing Send cannot send it twice. */
    public static function deliver(int $id): array {
        $p = self::p();
        if (!TipsterDB::query("UPDATE `{$p}sms_log` SET status='sending', sent_at=? WHERE id=? AND status='queued'", [tp_now(), $id])->rowCount()) return ['ok'=>false, 'error'=>'Not waiting.'];
        $m = TipsterDB::row("SELECT * FROM `{$p}sms_log` WHERE id=?", [$id]);
        $to = strpos($m->phone, '233') === 0 ? '0'.substr($m->phone, 3) : $m->phone;
        $r = self::call('POST', '/sms/quick', ['recipient'=>[$to], 'sender'=>self::sender(), 'message'=>$m->message, 'is_schedule'=>false, 'schedule_date'=>'']);
        $sum = (array)($r['data']['summary'] ?? []);
        if ($r['ok'] && ((int)($sum['total_rejected'] ?? 0) > 0 || (int)($sum['international_dropped'] ?? 0) > 0)) $r = ['ok'=>false, 'error'=>'mNotify rejected the number.'] + $r;
        TipsterDB::query("UPDATE `{$p}sms_log` SET status=?, error=?, provider_id=?, sent_at=? WHERE id=?",
            [$r['ok'] ? 'sent' : 'failed', mb_substr($r['error'], 0, 250), mb_substr((string)($sum['_id'] ?? ''), 0, 60), tp_now(), $id]);
        if (isset($sum['credit_left'])) TipsterDB::setSetting('sms_credit_left', (string)(int)$sum['credit_left']);
        return ['ok'=>$r['ok'], 'error'=>$r['error'], 'provider_id'=>(string)($sum['_id'] ?? '')];
    }

    /** Sends up to $limit waiting messages. */
    public static function process(int $limit = 10): array {
        self::migrate(); $p = self::p(); $sent = 0; $failed = 0;
        if (self::enabled()) foreach (TipsterDB::rows("SELECT id FROM `{$p}sms_log` WHERE status='queued' ORDER BY id LIMIT ".max(1, min(200, $limit))) as $row) {
            $r = self::deliver((int)$row->id);
            if ($r['ok']) $sent++; else $failed++;
        }
        return ['sent'=>$sent, 'failed'=>$failed, 'left'=>(int)TipsterDB::val("SELECT COUNT(*) FROM `{$p}sms_log` WHERE status='queued'")];
    }

    public static function retryFailed(): int {
        self::migrate();
        return TipsterDB::query("UPDATE `".self::p()."sms_log` SET status='queued', error='' WHERE status='failed' AND created_at>?", [date('Y-m-d H:i:s', time() - 3 * 86400)])->rowCount();
    }

    /** A test to any number, whether or not SMS is switched on yet. */
    public static function test(string $kind, string $number, string $text = ''): array {
        if (!isset(self::TEMPLATES[$kind])) return ['ok'=>false, 'message'=>'Choose a message to test.'];
        $phone = self::phone($number);
        if ($phone === '') return ['ok'=>false, 'message'=>'Enter a phone number, for example 0241234567.'];
        if (!self::reachable($phone)) return ['ok'=>false, 'message'=>'mNotify\'s normal send only reaches Ghana, Senegal and Côte d\'Ivoire numbers.'];
        if (self::key() === '' || self::sender() === '') return ['ok'=>false, 'message'=>'Save the API key and sender ID first.'];
        $message = self::render(trim($text) !== '' ? $text : self::template($kind), self::sample());
        $id = self::queue(0, $phone, 'test', $message);
        $r = self::deliver($id);
        return ['ok'=>$r['ok'], 'message'=>$r['ok'] ? "Test sent to $phone: \"$message\"" : $r['error'], 'campaign'=>$r['provider_id'] ?? ''];
    }

    /* ── Account messages ─────────────────────────────── */

    /** Sends one account message now. Never throws: a payment must not fail because a text did. */
    public static function notify(int $uid, string $kind, array $vars = [], ?string $dedupe = null): bool {
        try {
            if (!self::enabled() || !self::on($kind)) return false;
            self::migrate();
            $u = TipsterDB::row("SELECT * FROM `".self::p()."users` WHERE id=? AND status<>'deleted'", [$uid]);
            if (!$u) return false;
            $phone = self::phone((string)$u->phone);
            if ($phone === '' || !self::reachable($phone)) return false;
            $vars += ['username'=>$u->username ?: $u->name, 'expiry'=>$u->vip_expiry ? date('d M Y', strtotime($u->vip_expiry)) : ''];
            $id = self::queue($uid, $phone, $kind, self::render(self::template($kind), $vars), $dedupe);
            return $id ? self::deliver($id)['ok'] : false;
        } catch (\Throwable $e) { error_log('[sms] '.$kind.': '.$e->getMessage()); return false; }
    }

    public static function expiryReminders(): int {
        $n = 0;
        foreach (TipsterDB::rows("SELECT id FROM `".self::p()."users` WHERE DATE(vip_expiry)=?", [date('Y-m-d', strtotime('+1 day'))]) as $u)
            if (self::notify((int)$u->id, 'expiry', [], 'expiry:'.$u->id.':'.date('Y-m-d', strtotime('+1 day')))) $n++;
        return $n;
    }

    /* ── Slips ────────────────────────────────────────── */

    /**
     * Recent slips with their outcome. A slip is the tips under one booking code posted within two days of
     * each other (a match added the next day still belongs to it); tips without a code group by posting time.
     * Won: nothing pending or lost and at least one won. Lost: nothing pending and at least one lost.
     */
    public static function slips(int $days = 7): array {
        $rows = TipsterDB::rows("SELECT * FROM `".self::p()."tips` WHERE published_at>=? ORDER BY published_at, id", [date('Y-m-d H:i:s', time() - $days * 86400)]);
        $groups = []; $open = []; $loose = null;
        foreach ($rows as $t) {
            $code = strtoupper(trim((string)$t->booking_code));
            $at = (int)strtotime((string)$t->published_at);
            if ($code !== '') {
                if (!isset($open[$code]) || $at - $open[$code][1] > 172800) $open[$code] = ['c'.substr(md5($code.'|'.$t->id), 0, 16), $at];
                $open[$code][1] = $at; $key = $open[$code][0];
            } else {
                if (!$loose || $at - $loose[1] > 900) $loose = ['n'.$t->id, $at];
                $loose[1] = $at; $key = $loose[0];
            }
            $groups[$key][] = $t;
        }
        $out = [];
        foreach ($groups as $key => $tips) {
            $count = ['won'=>0, 'lost'=>0, 'void'=>0, 'pending'=>0]; $odds = 1.0; $vip = false;
            foreach ($tips as $t) {
                $count[isset($count[$t->result]) ? $t->result : 'pending']++;
                if ($t->result !== 'void') $odds *= max(1.0, (float)$t->odds);
                if ($t->access === 'vip') $vip = true;
            }
            $state = $count['pending'] ? 'pending' : ($count['lost'] ? 'lost' : ($count['won'] ? 'won' : 'void'));
            $code = strtoupper(trim((string)$tips[0]->booking_code));
            $out[$key] = ['key'=>$key, 'code'=>$code !== '' ? $code : '#'.$tips[0]->id, 'vip'=>$vip, 'games'=>count($tips) - $count['void'],
                'odds'=>number_format($odds, 2), 'count'=>$count, 'state'=>$state, 'published'=>(string)$tips[0]->published_at];
        }
        return array_reverse($out, true);
    }

    /**
     * Who a result alert would reach and what they would read. Nothing is queued.
     * @return array{error?:string,send?:array,email?:array,skipped?:array,parts?:int,example?:string}
     */
    public static function audience(string $slipKey, string $audience): array {
        self::migrate();
        $slip = self::slips()[$slipKey] ?? null;
        if (!$slip) return ['error'=>'That slip is no longer in the last 7 days.'];
        if (!isset(self::AUDIENCES[$audience])) return ['error'=>'Choose who to send to.'];
        if ($slip['state'] !== 'won' && $slip['state'] !== 'lost') return ['error'=>'This slip is not settled yet.'];
        if ($slip['state'] === 'lost' && !self::lostAllowed()) return ['error'=>'Messages for lost slips are switched off.'];
        $users = TipsterDB::rows("SELECT * FROM `".self::p()."users` WHERE role='member' AND status='active'");
        $done = [];
        foreach (TipsterDB::rows("SELECT dedupe FROM `".self::p()."sms_log` WHERE dedupe LIKE ?", ['slip:'.$slipKey.':'.$slip['state'].':%']) as $r) $done[$r->dedupe] = true;
        $send = []; $email = []; $skip = ['no number'=>0, 'did not ask for alerts'=>0, 'already sent'=>0]; $parts = 0;
        foreach ($users as $u) {
            $isVip = $u->vip_expiry && strtotime($u->vip_expiry) > time();
            if (($audience === 'vip' && !$isVip) || ($audience === 'regular' && $isVip)) continue;
            $phone = self::phone((string)$u->phone);
            if ($phone === '') { $skip['no number']++; continue; }
            if (empty($u->sms_optin)) { $skip['did not ask for alerts']++; continue; }
            $dedupe = 'slip:'.$slipKey.':'.$slip['state'].':'.$u->id;
            if (isset($done[$dedupe])) { $skip['already sent']++; continue; }
            $kind = $slip['state'] === 'lost' ? ($slip['vip'] ? 'vip_lost' : 'free_lost') : (!$slip['vip'] ? 'free_won' : ($isVip ? 'vip_won_vip' : 'vip_won_regular'));
            $message = self::render(self::template($kind), ['username'=>$u->username ?: $u->name, 'slip'=>$slip['code'], 'games'=>(string)$slip['games'],
                'odds'=>$slip['odds'], 'expiry'=>$isVip ? date('d M Y', strtotime($u->vip_expiry)) : '']);
            $row = ['uid'=>(int)$u->id, 'phone'=>$phone, 'kind'=>$kind, 'message'=>$message, 'dedupe'=>$dedupe, 'email'=>(string)$u->email];
            if (self::reachable($phone)) { $send[] = $row; $parts += self::parts($message); } else $email[] = $row;
        }
        return ['send'=>$send, 'email'=>$email, 'skipped'=>array_filter($skip), 'parts'=>$parts, 'example'=>($send[0] ?? $email[0] ?? [])['message'] ?? ''];
    }

    /** Queues the texts and emails the members whose numbers mNotify cannot reach. */
    public static function queueSlip(string $slipKey, string $audience): array {
        if (!self::enabled()) return ['error'=>'Switch SMS on and save the API key first.'];
        $a = self::audience($slipKey, $audience);
        if (isset($a['error'])) return $a;
        $queued = 0; $mailed = 0;
        foreach ($a['send'] as $m) if (self::queue($m['uid'], $m['phone'], $m['kind'], $m['message'], $m['dedupe'])) $queued++;
        foreach ($a['email'] as $m) {
            $id = self::queue($m['uid'], $m['phone'], $m['kind'], $m['message'], $m['dedupe']);
            if ($id && self::email($id, $m['email'], 'Naval Stakes prediction result', $m['message'])) $mailed++;
        }
        return ['queued'=>$queued, 'emailed'=>$mailed];
    }

    /* ── New prediction ───────────────────────────────── */

    /** Texts VIP members who asked for alerts. Off unless the owner switched it on. The text names no pick and no slip. */
    public static function newPrediction(int $alert): array {
        $queued = 0; $mailed = 0;
        if (!self::enabled() || !self::newAllowed()) return ['queued'=>0, 'emailed'=>0];
        self::migrate(); $p = self::p();
        $users = TipsterDB::rows("SELECT * FROM `{$p}users` WHERE role='member' AND status='active' AND sms_optin=1 AND vip_expiry>?", [tp_now()]);
        foreach ($users as $u) {
            $phone = self::phone((string)$u->phone);
            if ($phone === '') continue;
            $message = self::render(self::template('vip_new'), ['username'=>$u->username ?: $u->name, 'expiry'=>date('d M Y', strtotime($u->vip_expiry))]);
            $id = self::queue((int)$u->id, $phone, 'vip_new', $message, 'new:'.$alert.':'.$u->id);
            if (!$id) continue;
            if (self::reachable($phone)) { $queued++; continue; }
            if (self::email($id, (string)$u->email, 'New Naval Stakes VIP prediction', $message)) $mailed++;
        }
        if ($queued) self::process(200);
        return ['queued'=>$queued, 'emailed'=>$mailed];
    }

    /** Texts Banger subscribers who asked for SMS, when new-prediction texts are on. */
    public static function newBanger(int $banger, array $ids): void {
        if (!$ids || !self::enabled() || !self::newAllowed()) return;
        self::migrate(); $p = self::p(); $queued = 0;
        foreach (TipsterDB::rows("SELECT * FROM `{$p}users` WHERE status='active' AND sms_optin=1 AND id IN (".implode(',', array_map('intval', $ids)).")") as $u) {
            $phone = self::phone((string)$u->phone);
            if ($phone === '') continue;
            $message = self::render(self::template('banger_new'), ['username'=>$u->username ?: $u->name]);
            $id = self::queue((int)$u->id, $phone, 'banger_new', $message, 'banger:'.$banger.':'.$u->id);
            if (!$id) continue;
            if (self::reachable($phone)) $queued++;
            else self::email($id, (string)$u->email, 'New Naval Banger', $message);
        }
        if ($queued) self::process(200);
    }

    /** For numbers mNotify cannot reach: sends the queued message by email instead. */
    private static function email(int $id, string $to, string $subject, string $message): bool {
        $ok = false;
        try { $ok = TipsterMailer::rawSend($to, $subject, $message); } catch (\Throwable $e) {}
        TipsterDB::query("UPDATE `".self::p()."sms_log` SET status=?, error=?, sent_at=? WHERE id=?",
            [$ok ? 'emailed' : 'skipped', $ok ? '' : 'Number out of reach and the email did not go.', tp_now(), $id]);
        return $ok;
    }

    public static function forget(int $uid): void {
        self::migrate();
        TipsterDB::query("DELETE FROM `".self::p()."sms_log` WHERE user_id=?", [$uid]);
    }

    /* ── Member's own number ──────────────────────────── */
    public static function ajaxMyPhone(): void {
        TipsterCSRF::verify();
        $user = TipsterAuth::currentUser();
        if (!$user) tp_json(['success'=>false, 'message'=>'Please log in.']);
        $phone = self::phone(tp_post('phone'));
        if ($phone === '') tp_json(['success'=>false, 'message'=>'Enter a valid phone number, for example 0241234567 or +234…']);
        self::migrate();
        TipsterDB::update(self::p().'users', ['phone'=>$phone, 'sms_optin'=>tp_post('optin') === '1' ? 1 : 0], ['id'=>$user->id]);
        tp_json(['success'=>true, 'message'=>'Saved.']);
    }

    /* ── Admin ────────────────────────────────────────── */
    public static function page(): void {
        TipsterAuth::requirePerm('settings');
        self::migrate();
        require TIPSTER_ROOT.'/templates/admin/sms.php';
    }

    public static function ajax(array $params = []): void {
        TipsterCSRF::verify();
        TipsterAuth::requirePerm('settings');
        self::migrate();
        switch ($params['action'] ?? '') {
            case 'save':
                $key = trim(tp_post('api_key'));
                if ($key !== '') {
                    if (!preg_match('/^[A-Za-z0-9_\-]{8,200}$/', $key)) tp_json(['success'=>false, 'message'=>'That does not look like an mNotify API key.']);
                    TipsterDB::setSetting('mnotify_api_key', $key);
                }
                $sender = trim(tp_post('sender'));
                if (!preg_match('/^[A-Za-z0-9 ]{3,11}$/', $sender)) tp_json(['success'=>false, 'message'=>'The sender ID is 3 to 11 letters or numbers.']);
                TipsterDB::setSetting('sms_sender', $sender);
                foreach (['sms_enabled', 'sms_lost_enabled', 'sms_require_phone'] as $k) TipsterDB::setSetting($k, tp_post($k) === '1' ? '1' : '0');
                TipsterDB::audit('sms.settings', $key !== '' ? 'saved, new API key' : 'saved');
                tp_json(['success'=>true, 'message'=>'Saved.']);
            case 'pushtest':
                TipsterPush::migrate();
                $mine = TipsterDB::rows("SELECT * FROM `".self::p()."push_subs` WHERE user_id=?", [TipsterAccess::uid()]);
                if (!$mine) tp_json(['success'=>false, 'message'=>'Turn notifications on for your own account first: open the VIP page on this device and press Turn on.']);
                $r = TipsterPush::send($mine);
                tp_json(['success'=>$r['sent'] > 0, 'message'=>$r['sent'] ? "Test notification sent to {$r['sent']} of your devices." : 'The test could not be delivered. Turn notifications off and on again, then retry.']);
            case 'templates':
                TipsterDB::setSetting('push_enabled', tp_post('push_enabled') === '1' ? '1' : '0');
                foreach (['push_win_free', 'win_banner'] as $k) TipsterDB::setSetting($k, tp_post($k) === '1' ? '1' : '0');
                TipsterDB::setSetting('sms_new_enabled', tp_post('sms_new_enabled') === '1' ? '1' : '0');
                foreach (self::TEMPLATES as $k => $t) {
                    $text = trim(tp_post('tpl_'.$k));
                    TipsterDB::setSetting('sms_tpl_'.$k, $text === $t[2] ? '' : mb_substr($text, 0, 480));
                    if ($t[3]) TipsterDB::setSetting('sms_on_'.$k, tp_post('on_'.$k) === '1' ? '1' : '0');
                }
                TipsterDB::audit('sms.templates', 'saved');
                tp_json(['success'=>true, 'message'=>'Messages saved.']);
            case 'balance':  $r = self::balance(); tp_json(['success'=>$r['ok'], 'message'=>$r['message']]);
            case 'sender':   tp_json(['success'=>true, 'message'=>self::senderStatus()]);
            case 'register': $r = self::registerSender(); TipsterDB::audit('sms.sender', self::sender()); tp_json(['success'=>$r['ok'], 'message'=>$r['message']]);
            case 'test':
                $r = self::test(tp_post('kind'), tp_post('phone'), tp_post('text'));
                tp_json(['success'=>$r['ok'], 'message'=>$r['message'], 'campaign'=>$r['campaign'] ?? '']);
            case 'delivery': $r = self::delivery(tp_post('campaign')); tp_json(['success'=>$r['ok'], 'message'=>$r['message']]);
            case 'preview':
                $a = self::audience(tp_post('slip'), tp_post('audience'));
                if (isset($a['error'])) tp_json(['success'=>false, 'message'=>$a['error']]);
                $b = self::balance();
                tp_json(['success'=>true, 'count'=>count($a['send']), 'emails'=>count($a['email']), 'parts'=>$a['parts'], 'skipped'=>$a['skipped'],
                    'example'=>$a['example'], 'balance'=>$b['ok'] ? $b['balance'] : null]);
            case 'send':
                $r = self::queueSlip(tp_post('slip'), tp_post('audience'));
                if (isset($r['error'])) tp_json(['success'=>false, 'message'=>$r['error']]);
                TipsterDB::audit('sms.slip', tp_post('slip').' to '.tp_post('audience').': '.$r['queued'].' texts, '.$r['emailed'].' emails');
                tp_json(['success'=>true, 'message'=>"Queued {$r['queued']} texts".($r['emailed'] ? ", emailed {$r['emailed']}" : '').'.', 'queued'=>$r['queued']]);
            case 'process':  tp_json(['success'=>true] + self::process(8));
            case 'retry':    tp_json(['success'=>true, 'message'=>self::retryFailed().' queued again.']);
        }
        tp_json(['success'=>false, 'message'=>'Unknown action.'], 404);
    }
}
