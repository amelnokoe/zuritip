<?php
if (!defined('TIPSTER_ROOT')) exit;

class TipsterPaystack {
    public static function webhook(): void {
        $sk    = TipsterDB::getSetting('paystack_secret_key','');
        $input = file_get_contents('php://input');
        $sig   = $_SERVER['HTTP_X_PAYSTACK_SIGNATURE'] ?? '';
        if (!$sk || !hash_equals(hash_hmac('sha512', $input, $sk), $sig)) { http_response_code(401); exit; }

        $event = json_decode($input, true);
        if (($event['event'] ?? '') === 'charge.success') {
            $ref = (string)($event['data']['reference'] ?? '');
            if ($ref !== '') {
                $p  = TipsterConfig::get('db_prefix','tp_');
                $tx = TipsterDB::row("SELECT * FROM `{$p}transactions` WHERE reference=? AND method='paystack'",[$ref]);
                if ($tx && $tx->status === 'pending') TipsterPayment::completeTx($tx, ((float)($event['data']['amount'] ?? 0)) / 100);
            }
        }
        http_response_code(200); echo 'ok'; exit;
    }
}
