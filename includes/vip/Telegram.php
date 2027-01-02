<?php
if (!defined('TIPSTER_ROOT')) exit;

/* The VIP Telegram invite. Pages only ever link to /vip/telegram; the invite itself stays on the server until an active VIP presses Join. */
class TipsterTelegram {
    public static function valid(string $url): bool { return (bool)preg_match('#^https://t\.me/[A-Za-z0-9_+/-]+$#D', $url); }

    public static function url(): string {
        $url = (string)TipsterDB::getSetting('vip_telegram_url', '');
        return self::valid($url) ? $url : '';
    }

    public static function go(array $p = []): void {
        header('Cache-Control: no-store');
        header('Referrer-Policy: no-referrer');
        header('X-Robots-Tag: noindex, nofollow');
        if (!TipsterAuth::currentUser()) tp_redirect(tp_url('auth?tab=login&next='.urlencode(tp_url('vip/telegram'))));
        if (!TipsterAccess::isVip()) tp_redirect(tp_url('pricing'));
        tp_redirect(self::url() ?: tp_url('vip-tips'));
    }
}
