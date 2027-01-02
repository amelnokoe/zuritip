<?php
if (!defined('TIPSTER_ROOT')) exit;

class TipsterPayment {
    private static function pfx(): string { return TipsterConfig::get('db_prefix','tp_'); }
    private static function on(string $k): bool { return (bool)(int)TipsterDB::getSetting($k, 0); }

    /** Default step-by-step instructions; {number} and {name} are replaced with the owner's details. Editable in Admin → Settings → Payments. */
    const STEPS_CHIPPER = "Download the Chipper Cash app\nRegister your account\nFund your Chipper Cash account\nGo to Transfer\nSelect Mobile Money\nChoose Country: Ghana\nSelect Mobile Money Operator: MTN\nEnter this number: {number}\nConfirm the name: {name}\nClick Next\nEnter the amount you want to pay\nConfirm and complete the transfer\nPlease use your Naval Stakes username as payment reference";
    const STEPS_EVERSEND = "Download the Eversend app from the App Store or Google Play Store\nRegister and complete your verification\nFund your Eversend account with the amount you want to pay\nTap Send\nSelect Eversend/Mobile as the transfer option\nAdd the recipient/beneficiary using these details — Name: {name} · Number: {number} · Country: Ghana\nEnter the amount you want to pay\nConfirm and complete the transfer\nPlease use your Naval Stakes username as payment reference";

    /** Who a manual method is for. Editable in Settings; the Ghana wording is the default on Ghana Cedi sites. */
    public static function note(string $method): string {
        $default = TipsterDB::getSetting('currency','GHS') === 'GHS' ? ($method === 'momo' ? 'FOR GHANA USERS ONLY' : 'FOR PEOPLE OUTSIDE GHANA ONLY') : '';
        return trim((string)TipsterDB::getSetting('pm_'.$method.'_note', $default));
    }

    /* ── Payment methods config (icons are Lucide icon names) ── */
    public static function methods(): array {
        $mode = self::mode();
        $all = [
            'paystack'    => ['id'=>'paystack',    'label'=>'Paystack',     'icon'=>'credit-card', 'color'=>'#00c3f7', 'enabled'=>true],
            'flutterwave' => ['id'=>'flutterwave', 'label'=>'Flutterwave',  'icon'=>'credit-card', 'color'=>'#f5a623', 'enabled'=>self::on('pm_flutter_enabled')],
            'momo'        => ['id'=>'momo',        'label'=>'MTN MoMo',     'icon'=>'smartphone',  'color'=>'#f59e0b', 'enabled'=>self::on('pm_momo_enabled'), 'number'=>TipsterDB::getSetting('pm_momo_number',''), 'name'=>TipsterDB::getSetting('pm_momo_name','')],
            'airtel'      => ['id'=>'airtel',      'label'=>'Airtel Money', 'icon'=>'smartphone',  'color'=>'#ef4444', 'enabled'=>self::on('pm_airtel_enabled'), 'number'=>TipsterDB::getSetting('pm_airtel_number',''), 'name'=>TipsterDB::getSetting('pm_airtel_name','')],
            'chipper'     => ['id'=>'chipper',     'label'=>'Chipper Cash', 'icon'=>'send',        'color'=>'#7c3aed', 'enabled'=>self::on('pm_chipper_enabled'), 'number'=>TipsterDB::getSetting('pm_chipper_number',''), 'name'=>TipsterDB::getSetting('pm_chipper_name',''), 'steps'=>(string)(TipsterDB::getSetting('pm_chipper_steps','') ?: self::STEPS_CHIPPER)],
            'eversend'    => ['id'=>'eversend',    'label'=>'Eversend',     'icon'=>'wallet',      'color'=>'#0ea5e9', 'enabled'=>self::on('pm_eversend_enabled'), 'number'=>TipsterDB::getSetting('pm_eversend_number',''), 'name'=>TipsterDB::getSetting('pm_eversend_name',''), 'steps'=>(string)(TipsterDB::getSetting('pm_eversend_steps','') ?: self::STEPS_EVERSEND)],
            'usdt'        => ['id'=>'usdt',        'label'=>'USDT Crypto',  'icon'=>'coins',       'color'=>'#22c55e', 'enabled'=>self::on('pm_usdt_enabled'), 'address'=>TipsterDB::getSetting('pm_usdt_address',''), 'network'=>TipsterDB::getSetting('pm_usdt_network','TRC20')],
            'bank'        => ['id'=>'bank',        'label'=>'Bank Transfer','icon'=>'landmark',    'color'=>'#3b82f6', 'enabled'=>self::on('pm_bank_enabled'), 'details'=>TipsterDB::getSetting('pm_bank_details','')],
        ];
        // Only what can really be paid with is listed: the owner's choice, then whether it is set up.
        // With no Paystack key, a set-up Flutterwave is the way to pay and stands alone.
        $paystack = self::paystackReady();
        $flutter  = $all['flutterwave']['enabled'] && trim((string)TipsterDB::getSetting('flutter_secret_key','')) !== '';
        foreach ($all as $id => &$m) {
            if ($id === 'paystack')        $m['enabled'] = $mode !== 'manual';
            elseif ($id === 'flutterwave') $m['enabled'] = $flutter && ($mode === 'both' || !$paystack);
            else {
                $detail = $id === 'usdt' ? $m['address'] : ($id === 'bank' ? $m['details'] : $m['number']);
                $m['enabled'] = $m['enabled'] && trim((string)$detail) !== '' && ($mode === 'both' || ($mode === 'manual' && !($flutter && !$paystack)));
            }
        }
        unset($m);
        return $all;
    }

    /** True once a Paystack secret key has been saved. */
    public static function paystackReady(): bool { return strncmp(trim((string)TipsterDB::getSetting('paystack_secret_key','')), 'sk_', 3) === 0; }

    /** manual, paystack or both. Anything that needs Paystack is manual until there is a key. */
    public static function mode(): string {
        $m = (string)TipsterDB::getSetting('pay_mode', 'manual');
        return in_array($m, ['paystack','both'], true) && self::paystackReady() ? $m : 'manual';
    }

    /** Names of the ways to pay, for the app. */
    public static function labels(): array {
        return array_values(array_map(fn($m) => $m['label'], array_filter(self::methods(), fn($m) => !empty($m['enabled']))));
    }

    /* ── Top-up AJAX: manual methods create a pending row; gateways return a pay URL ── */
    public static function ajaxTopup(): void {
        TipsterCSRF::verify();
        $user = TipsterAuth::currentUser();
        if (!$user) tp_json(['success'=>false,'message'=>'Please login.']);

        $method  = tp_post('method');
        $amount  = round((float)($_POST['amount'] ?? 0), 2);
        $ref     = tp_post('reference');
        $planId  = tp_post('plan_id');
        $methods = self::methods();

        if ($amount < 1 || $amount > 1000000) tp_json(['success'=>false,'message'=>'Enter a valid amount (minimum 1).']);
        if (!isset($methods[$method]) || empty($methods[$method]['enabled'])) tp_json(['success'=>false,'message'=>'That payment method is not available.']);

        if ($method === 'paystack' || $method === 'flutterwave') {
            $r = $method === 'paystack'
                ? self::initiatePaystack((int)$user->id, $amount, $planId)
                : self::initiateFlutterwave((int)$user->id, $amount, $planId);
            if (!$r['success']) tp_json($r);
            tp_json(['success'=>true,'message'=>'Redirecting to secure payment…','url'=>$r['url']]);
        }

        if (!$ref) tp_json(['success'=>false,'message'=>'Please enter your transaction reference.']);
        $tx = TipsterDB::insert(self::pfx().'transactions',[
            'user_id'=>$user->id,'type'=>'topup','plan_id'=>isset(TipsterAccess::plans()[$planId]) ? $planId : null,'amount'=>$amount,'method'=>$method,
            'reference'=>$ref,'status'=>'pending','created_at'=>tp_now(),
        ]);
        try {
            $adminEmail = TipsterDB::getSetting('admin_email', '');
            if ($adminEmail) TipsterMailer::rawSend($adminEmail, '[Tipster] New Top-Up Request',
                "User: {$user->name} ({$user->email})\nAmount: ".TipsterAccess::currency()." {$amount}\nMethod: {$method}\nRef: {$ref}\n\nConfirm in admin: ".tp_url('admin/transactions'));
        } catch (\Throwable $e) {}
        tp_json(['success'=>true,'message'=>'Payment submitted! Your wallet will be credited after admin confirmation.','tx_id'=>$tx]);
    }

    /**
     * The only place a pending transaction becomes completed.
     * "UPDATE ... WHERE status='pending'" is the guard: webhook + browser callback + admin click
     * racing each other can credit the wallet only once.
     */
    public static function completeTx(object $tx, ?float $paidAmount = null): bool {
        $p = self::pfx();
        if ($paidAmount !== null && $paidAmount + 0.001 < (float)$tx->amount) {
            TipsterDB::update("{$p}transactions", ['status'=>'failed','notes'=>'Paid '.$paidAmount.' is less than expected '.$tx->amount], ['id'=>$tx->id]);
            return false;
        }
        $st = TipsterDB::query("UPDATE `{$p}transactions` SET status='completed' WHERE id=? AND status='pending'", [$tx->id]);
        if ($st->rowCount() !== 1) return false;
        $uid = (int)$tx->user_id; $amt = (float)$tx->amount;
        TipsterAccess::credit($uid, $amt);
        if ($tx->plan_id === 'banger') {
            // Stays as wallet credit if it cannot be bought (not VIP, no places, or short).
            if (TipsterBanger::price() <= $amt + 0.001) TipsterBanger::purchase($uid, (string)$tx->method, $tx->reference.'-sub');
        } elseif ($tx->plan_id) {
            $plans = TipsterAccess::plans();
            if (isset($plans[$tx->plan_id]) && $plans[$tx->plan_id]['price'] <= $amt + 0.001) {
                TipsterAccess::purchasePlan($uid, $plans[$tx->plan_id], (string)$tx->method, $tx->reference.'-sub');
            }
        }
        try { TipsterMailer::sendTopupConfirmed($uid, $amt); } catch (\Throwable $e) {}
        TipsterHooks::action('payment_completed', $tx, $uid, $amt);
        return true;
    }

    /* ── Initiate Paystack ───────────────────────────── */
    public static function initiatePaystack(int $uid, float $amount, string $planId): array {
        $p    = self::pfx();
        $user = TipsterDB::row("SELECT * FROM `{$p}users` WHERE id=?",[$uid]);
        $sk   = TipsterDB::getSetting('paystack_secret_key','');
        if (!$sk) return ['success'=>false,'message'=>'Paystack is not configured.'];

        $ref = 'TP-'.strtoupper(bin2hex(random_bytes(8)));
        TipsterDB::insert("{$p}transactions",[
            'user_id'=>$uid,'type'=>'topup','plan_id'=>$planId ?: null,'amount'=>$amount,'method'=>'paystack',
            'reference'=>$ref,'gateway_ref'=>$ref,'status'=>'pending','created_at'=>tp_now(),
        ]);
        $resp = self::curlPost('https://api.paystack.co/transaction/initialize',[
            'email'=>$user->email,'amount'=>(int)round($amount * 100),'reference'=>$ref,
            'currency'=>TipsterAccess::currency() === 'USDT' ? 'USD' : TipsterAccess::currency(),
            'callback_url'=>tp_url('payment/verify?gateway=paystack&ref='.$ref),
            'metadata'=>['uid'=>$uid,'plan'=>$planId],
        ], ['Authorization: Bearer '.$sk]);
        if ($resp && !empty($resp['status']) && !empty($resp['data']['authorization_url'])) {
            return ['success'=>true,'url'=>$resp['data']['authorization_url'],'ref'=>$ref];
        }
        TipsterDB::update("{$p}transactions",['status'=>'failed','notes'=>'Gateway init failed'],['reference'=>$ref]);
        return ['success'=>false,'message'=>($resp['message'] ?? null) ?: 'Could not reach Paystack. Check the server\'s internet/SSL setup and your API keys.'];
    }

    /* ── Initiate Flutterwave ────────────────────────── */
    public static function initiateFlutterwave(int $uid, float $amount, string $planId): array {
        $p    = self::pfx();
        $user = TipsterDB::row("SELECT * FROM `{$p}users` WHERE id=?",[$uid]);
        $sk   = TipsterDB::getSetting('flutter_secret_key','');
        if (!$sk) return ['success'=>false,'message'=>'Flutterwave is not configured.'];

        $ref = 'TP-FLW-'.strtoupper(bin2hex(random_bytes(8)));
        TipsterDB::insert("{$p}transactions",[
            'user_id'=>$uid,'type'=>'topup','plan_id'=>$planId ?: null,'amount'=>$amount,'method'=>'flutterwave',
            'reference'=>$ref,'gateway_ref'=>$ref,'status'=>'pending','created_at'=>tp_now(),
        ]);
        $resp = self::curlPost('https://api.flutterwave.com/v3/payments',[
            'tx_ref'=>$ref,'amount'=>$amount,'currency'=>TipsterAccess::currency(),
            'redirect_url'=>tp_url('payment/verify?gateway=flutterwave&ref='.$ref),
            'customer'=>['email'=>$user->email,'name'=>$user->name,'phonenumber'=>$user->phone ?? ''],
            'meta'=>['uid'=>$uid,'plan'=>$planId],
            'customizations'=>['title'=>TipsterDB::getSetting('site_name','Naval Stakes'),'logo'=>tp_logo_url()],
        ], ['Authorization: Bearer '.$sk]);
        if ($resp && ($resp['status'] ?? '') === 'success' && !empty($resp['data']['link'])) {
            return ['success'=>true,'url'=>$resp['data']['link'],'ref'=>$ref];
        }
        TipsterDB::update("{$p}transactions",['status'=>'failed','notes'=>'Gateway init failed'],['reference'=>$ref]);
        return ['success'=>false,'message'=>($resp['message'] ?? null) ?: 'Could not reach Flutterwave. Check the server\'s internet/SSL setup and your API keys.'];
    }

    /* ── Browser return from the gateway ─────────────── */
    public static function verify(): void {
        $gateway = tp_get('gateway');
        $ref     = tp_get('ref');
        if (!$ref) tp_redirect(tp_url('topup?msg=invalid_ref'));

        $p  = self::pfx();
        $tx = TipsterDB::row("SELECT * FROM `{$p}transactions` WHERE reference=? AND method=?",[$ref,$gateway]);
        if (!$tx) tp_redirect(tp_url('topup?msg=invalid_ref'));
        if ($tx->status === 'completed') tp_redirect(tp_url('account?msg=topup_success'));
        if ($tx->status !== 'pending')   tp_redirect(tp_url('topup?msg=payment_failed'));

        $ok = false; $paid = null;
        if ($gateway === 'paystack') {
            $resp = self::curlGet('https://api.paystack.co/transaction/verify/'.rawurlencode($ref),['Authorization: Bearer '.TipsterDB::getSetting('paystack_secret_key','')]);
            $ok   = $resp && ($resp['data']['status'] ?? '') === 'success';
            $paid = $ok ? ((float)($resp['data']['amount'] ?? 0)) / 100 : null;
        } elseif ($gateway === 'flutterwave') {
            $tid  = preg_replace('/\D/','',tp_get('transaction_id'));
            $resp = $tid ? self::curlGet("https://api.flutterwave.com/v3/transactions/{$tid}/verify",['Authorization: Bearer '.TipsterDB::getSetting('flutter_secret_key','')]) : null;
            $ok   = $resp && ($resp['data']['status'] ?? '') === 'successful' && ($resp['data']['tx_ref'] ?? '') === $ref
                    && strtoupper($resp['data']['currency'] ?? '') === strtoupper(TipsterAccess::currency());
            $paid = $ok ? (float)($resp['data']['amount'] ?? 0) : null;
        }
        if ($ok) self::completeTx($tx, $paid);
        $now = TipsterDB::row("SELECT status FROM `{$p}transactions` WHERE id=?",[$tx->id]);   // webhook may have won the race
        tp_redirect(tp_url($now && $now->status === 'completed' ? 'account?msg=topup_success' : 'topup?msg=payment_failed'));
    }

    /* ── cURL helpers ────────────────────────────────── */
    private static function curlPost(string $url, array $data, array $headers = []): ?array {
        $headers[] = 'Content-Type: application/json';
        return self::curl($url, [CURLOPT_POST=>true, CURLOPT_POSTFIELDS=>json_encode($data)], $headers);
    }
    private static function curlGet(string $url, array $headers = []): ?array { return self::curl($url, [], $headers); }
    private static function curl(string $url, array $opts, array $headers): ?array {
        if (!function_exists('curl_init')) return null;
        $ch = curl_init($url);
        curl_setopt_array($ch, $opts + [CURLOPT_RETURNTRANSFER=>true, CURLOPT_HTTPHEADER=>$headers, CURLOPT_TIMEOUT=>20, CURLOPT_SSL_VERIFYPEER=>true, CURLOPT_SSL_VERIFYHOST=>2]);
        $r = curl_exec($ch);
        if ($r === false) error_log('[tipster] curl '.$url.': '.curl_error($ch));
        curl_close($ch);
        $j = $r ? json_decode($r, true) : null;
        return is_array($j) ? $j : null;
    }
}
