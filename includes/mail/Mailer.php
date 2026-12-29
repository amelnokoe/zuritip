<?php
if (!defined('TIPSTER_ROOT')) exit;

class TipsterMailer {
    private static function smtp() {
        $host = TipsterDB::getSetting('smtp_host','');
        $user = TipsterDB::getSetting('smtp_user','');
        $pass = TipsterDB::getSetting('smtp_pass','');
        $port = (int)TipsterDB::getSetting('smtp_port',587);
        $from = TipsterDB::getSetting('smtp_from', TipsterDB::getSetting('admin_email',''));
        $name = TipsterDB::getSetting('site_name','Naval Stakes');
        return compact('host','user','pass','port','from','name');
    }

    public static function send(string $to, string $subject, string $html, string $text = '', string $replyTo = ''): bool {
        if (!filter_var($replyTo, FILTER_VALIDATE_EMAIL)) $replyTo = '';
        if (!TipsterDB::getSetting('emails_enabled',1)) return false;
        $s = self::smtp();
        if (!$s['host'] || !$s['from']) return self::phpMail($to, $subject, $text ?: strip_tags($html), $s['from']??'', $s['name'], $replyTo);

        // Use PHPMailer if available
        $pm = TIPSTER_ROOT.'/vendor/PHPMailer/PHPMailer.php';
        if (file_exists($pm)) {
            require_once $pm;
            require_once TIPSTER_ROOT.'/vendor/PHPMailer/SMTP.php';
            require_once TIPSTER_ROOT.'/vendor/PHPMailer/Exception.php';
            $mail = new PHPMailer\PHPMailer\PHPMailer(true);
            try {
                $mail->isSMTP();
                $mail->Host       = $s['host'];
                $mail->SMTPAuth   = true;
                $mail->Username   = $s['user'];
                $mail->Password   = $s['pass'];
                $mail->SMTPSecure = $s['port'] == 465 ? 'ssl' : 'tls';
                $mail->Port       = $s['port'];
                $mail->setFrom($s['from'], $s['name']);
                $mail->addAddress($to);
                if ($replyTo) $mail->addReplyTo($replyTo);
                $mail->isHTML(true);
                $mail->Subject = $subject;
                $mail->Body    = $html;
                $mail->AltBody = $text ?: strip_tags($html);
                $mail->send();
                return true;
            } catch (\Exception $e) { return false; }
        }

        return self::phpMail($to, $subject, $text ?: strip_tags($html), $s['from'], $s['name'], $replyTo);
    }

    private static function phpMail(string $to, string $subj, string $body, string $from, string $name, string $replyTo = ''): bool {
        $name = preg_replace('/[\r\n]+/', ' ', $name); $from = preg_replace('/[\r\n]+/', '', $from);
        $headers  = "From: {$name} <{$from}>\r\n";
        if ($replyTo) $headers .= "Reply-To: {$replyTo}\r\n";
        $headers .= "MIME-Version: 1.0\r\n";
        $headers .= "Content-Type: text/plain; charset=UTF-8\r\n";
        return @mail($to, $subj, $body, $headers);
    }

    public static function rawSend(string $to, string $subj, string $body): bool {
        return self::send($to, $subj, nl2br(htmlspecialchars($body)), $body);
    }

    /* ── Template vars ───────────────────────────────── */
    private static function vars(int $uid, array $extra = []): array {
        $p    = TipsterConfig::get('db_prefix','tp_');
        $user = TipsterDB::row("SELECT * FROM `{$p}users` WHERE id=?",[$uid]);
        $site = TipsterDB::getSetting('site_name','Naval Stakes');
        return array_merge([
            'site_name'   => $site,
            'user_name'   => $user ? $user->name  : 'Member',
            'user_email'  => $user ? $user->email : '',
            'date_joined' => $user ? date('d/m/Y', strtotime($user->created_at)) : date('d/m/Y'),
            'login_url'   => tp_url('auth'),
            'vip_url'     => tp_url('vip-tips'),
            'pricing_url' => tp_url('pricing'),
            'topup_url'   => tp_url('topup'),
            'wallet_balance' => TipsterAccess::symbol().number_format(TipsterAccess::wallet($uid),2),
        ], $extra);
    }

    private static function merge(string $tpl, array $vars): string {
        foreach ($vars as $k => $v) $tpl = str_replace('{'.$k.'}', (string)$v, $tpl);
        return $tpl;
    }

    private static function tpl(string $key): array {
        $defaults = [
            'welcome' => [
                'subject' => 'Welcome to {site_name}! Your account is ready',
                'body'    => "Hi {user_name},\n\nWelcome to {site_name}! Your account has been created.\n\nEmail: {user_email}\nJoined: {date_joined}\n\nTop up your wallet and unlock VIP tips:\n{topup_url}\n\n— The {site_name} Team",
            ],
            'subscription' => [
                'subject' => '{plan_name} Activated — {site_name}',
                'body'    => "Hi {user_name},\n\nYour VIP subscription is active!\n\nPlan: {plan_name}\nAmount: {amount}\nExpires: {expiry_date}\nWallet: {wallet_balance}\n\nView VIP Tips: {vip_url}\n\n— The {site_name} Team",
            ],
            'topup_confirmed' => [
                'subject' => 'Wallet Topped Up — {site_name}',
                'body'    => "Hi {user_name},\n\nYour wallet has been credited!\n\nAmount: {amount}\nNew Balance: {wallet_balance}\n\nView Plans: {pricing_url}\n\n— The {site_name} Team",
            ],
            'expiry_reminder' => [
                'subject' => 'VIP Access Expires Tomorrow — {site_name}',
                'body'    => "Hi {user_name},\n\nYour VIP access expires tomorrow ({expiry_date}).\n\nRenew now: {pricing_url}\n\n— The {site_name} Team",
            ],
        ];
        $subj = TipsterDB::getSetting("email_{$key}_subject", $defaults[$key]['subject']??'');
        $body = TipsterDB::getSetting("email_{$key}_body",    $defaults[$key]['body']??'');
        return ['subject'=>$subj, 'body'=>$body];
    }

    public static function sendWelcome(int $uid): void {
        $user = TipsterDB::row("SELECT email FROM `".TipsterConfig::get('db_prefix','tp_')."users` WHERE id=?",[$uid]);
        if (!$user) return;
        $t = self::tpl('welcome');
        $v = self::vars($uid);
        self::send($user->email, self::merge($t['subject'],$v), nl2br(htmlspecialchars(self::merge($t['body'],$v))), self::merge($t['body'],$v));
    }

    public static function sendSubscription(int $uid, array $plan): void {
        $user = TipsterDB::row("SELECT email FROM `".TipsterConfig::get('db_prefix','tp_')."users` WHERE id=?",[$uid]);
        if (!$user) return;
        $expiry = TipsterAccess::getExpiry($uid);
        $t = self::tpl('subscription');
        $v = self::vars($uid,['plan_name'=>$plan['name'],'amount'=>TipsterAccess::symbol().number_format($plan['price'],2),'expiry_date'=>$expiry?date('d/m/Y',strtotime($expiry)):'N/A']);
        self::send($user->email, self::merge($t['subject'],$v), nl2br(htmlspecialchars(self::merge($t['body'],$v))), self::merge($t['body'],$v));
    }

    public static function sendTopupConfirmed(int $uid, float $amount): void {
        $user = TipsterDB::row("SELECT email FROM `".TipsterConfig::get('db_prefix','tp_')."users` WHERE id=?",[$uid]);
        if (!$user) return;
        $t = self::tpl('topup_confirmed');
        $v = self::vars($uid,['amount'=>TipsterAccess::symbol().number_format($amount,2)]);
        self::send($user->email, self::merge($t['subject'],$v), nl2br(htmlspecialchars(self::merge($t['body'],$v))), self::merge($t['body'],$v));
    }

    public static function sendExpiryReminder(int $uid): void {
        $user   = TipsterDB::row("SELECT email FROM `".TipsterConfig::get('db_prefix','tp_')."users` WHERE id=?",[$uid]);
        $expiry = TipsterAccess::getExpiry($uid);
        if (!$user || !$expiry) return;
        $t = self::tpl('expiry_reminder');
        $v = self::vars($uid,['expiry_date'=>date('d/m/Y',strtotime($expiry))]);
        self::send($user->email, self::merge($t['subject'],$v), nl2br(htmlspecialchars(self::merge($t['body'],$v))), self::merge($t['body'],$v));
    }
}
