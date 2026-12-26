<?php
if (!defined('TIPSTER_ROOT')) exit;

class TipsterFlutterwave {
    public static function webhook(): void {
        $secret = TipsterDB::getSetting('flutter_webhook_secret','');
        $sig    = $_SERVER['HTTP_VERIF_HASH'] ?? '';
        // A webhook without a configured secret hash is rejected (the old code accepted anything).
        if ($secret === '' || !hash_equals($secret, $sig)) { http_response_code(401); exit; }

        $event = json_decode(file_get_contents('php://input'), true);
        if (($event['event'] ?? '') === 'charge.completed' && ($event['data']['status'] ?? '') === 'successful') {
            $ref = (string)($event['data']['tx_ref'] ?? '');
            if ($ref !== '') {
                $p  = TipsterConfig::get('db_prefix','tp_');
                $tx = TipsterDB::row("SELECT * FROM `{$p}transactions` WHERE reference=? AND method='flutterwave'",[$ref]);
                $curOk = strtoupper((string)($event['data']['currency'] ?? '')) === strtoupper(TipsterAccess::currency());
                if ($tx && $tx->status === 'pending' && $curOk) TipsterPayment::completeTx($tx, (float)($event['data']['amount'] ?? 0));
            }
        }
        http_response_code(200); echo 'ok'; exit;
    }
}
