<?php
if (!defined('TIPSTER_ROOT')) exit;

/** The form on the Contact page. Messages are emailed to the contact address; nothing is stored. */
class TipsterContact {
    const TOPICS = ['general'=>'General question', 'vip'=>'VIP subscription', 'payment'=>'Payment problem', 'account'=>'My account', 'privacy'=>'Privacy request'];

    public static function address(): string { return (string)TipsterDB::getSetting('contact_email', 'contact@navalstakes.com'); }

    /** Cleans and checks what was typed. Returns [fields, error]. */
    public static function read(array $in): array {
        $get  = static fn(string $k) => isset($in[$k]) && is_string($in[$k]) ? trim($in[$k]) : '';
        $line = static fn(string $v) => trim(preg_replace('/[\x00-\x1F\x7F]+/', ' ', $v));
        $f = ['name'=>$line($get('name')), 'email'=>$line($get('email')), 'topic'=>$get('topic'), 'reference'=>mb_substr($line($get('reference')), 0, 100), 'message'=>str_replace("\r\n", "\n", $get('message'))];
        if (mb_strlen($f['name']) < 2 || mb_strlen($f['name']) > 80) return [$f, 'Please enter your name.'];
        if (strlen($f['email']) > 190 || !filter_var($f['email'], FILTER_VALIDATE_EMAIL)) return [$f, 'Please enter a valid email address.'];
        if (!isset(self::TOPICS[$f['topic']])) return [$f, 'Please choose a topic.'];
        if (mb_strlen($f['message']) < 10) return [$f, 'Please write a little more in your message.'];
        if (mb_strlen($f['message']) > 3000) return [$f, 'Your message is too long (3000 characters at most).'];
        return [$f, null];
    }

    /** Obvious advertising: links in the name, forum link code, or more than two links. */
    public static function looksLikeSpam(array $f): bool {
        $link = '#(https?://|www\\.)#i';
        if (preg_match($link, $f['name'].' '.$f['reference'])) return true;
        if (preg_match('#\\[url|\\[link|<a\\s#i', $f['message'])) return true;
        return preg_match_all($link.'', $f['message']) > 2;
    }

    /** Cloudflare Turnstile is used once both keys are saved in Admin → Settings → Sign-in. */
    public static function siteKey(): string {
        return TipsterDB::getSetting('turnstile_secret_key', '') ? (string)TipsterDB::getSetting('turnstile_site_key', '') : '';
    }

    private static function humanCheck(string $token): bool {
        if (self::siteKey() === '') return true;
        if ($token === '' || strlen($token) > 2048 || !function_exists('curl_init')) return false;
        $ch = curl_init('https://challenges.cloudflare.com/turnstile/v0/siteverify');
        curl_setopt_array($ch, [CURLOPT_POST=>true, CURLOPT_RETURNTRANSFER=>true, CURLOPT_TIMEOUT=>8,
            CURLOPT_POSTFIELDS=>http_build_query(['secret'=>TipsterDB::getSetting('turnstile_secret_key', ''), 'response'=>$token, 'remoteip'=>tp_client_ip()])]);
        $r = json_decode((string)curl_exec($ch), true); curl_close($ch);
        return !empty($r['success']);
    }

    public static function ajaxSend(): void {
        TipsterCSRF::verify();
        $sent = ['success'=>true, 'message'=>'Thank you. Your message has been sent and we will reply by email.'];
        if (tp_post('website') !== '') tp_json($sent);   // hidden field only a bot fills in
        // A person needs a few seconds to fill the form in
        if (time() - (int)($_SESSION['contact_shown'] ?? 0) < 3) tp_json(['success'=>false, 'message'=>'That was quick. Please check your message and send it again.']);
        [$f, $error] = self::read($_POST);
        if ($error) tp_json(['success'=>false, 'message'=>$error]);
        if (TipsterAuth::tooManyAttempts('contact')) tp_json(['success'=>false, 'message'=>'You have sent several messages. Please wait 15 minutes and try again.'], 429);
        TipsterAuth::recordAttempt('contact');
        if (self::looksLikeSpam($f)) tp_json(['success'=>false, 'message'=>'Please remove the links from your message and send it again.']);
        if (!self::humanCheck(tp_post('cf-turnstile-response'))) tp_json(['success'=>false, 'message'=>'We could not confirm you are human. Please tick the check and try again.']);

        $u = TipsterAuth::currentUser();
        $text = "From: {$f['name']} <{$f['email']}>\nTopic: ".self::TOPICS[$f['topic']]."\n"
              . ($f['reference'] !== '' ? "Transaction reference: {$f['reference']}\n" : '')
              . ($u ? "Signed in as account #{$u->id}\n" : "Not signed in\n")
              . "\n{$f['message']}\n";
        $ok = TipsterMailer::send(self::address(), 'Contact form: '.self::TOPICS[$f['topic']].' from '.$f['name'], nl2br(htmlspecialchars($text, ENT_QUOTES, 'UTF-8')), $text, $f['email']);
        tp_json($ok ? $sent : ['success'=>false, 'message'=>'Your message could not be sent. Please reach us on Telegram or X instead.']);
    }
}
