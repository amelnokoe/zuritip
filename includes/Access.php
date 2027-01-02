<?php
if (!defined('TIPSTER_ROOT')) exit;

class TipsterAccess {
    private static function pfx(): string { return TipsterConfig::get('db_prefix','tp_'); }

    /* ── VIP ───────────────────────────────────────────── */
    public static function isVip(?int $uid = null): bool {
        $uid = $uid ?? self::uid();
        if (!$uid) return false;
        try {
            $u = TipsterDB::row("SELECT role,vip_expiry FROM `".self::pfx()."users` WHERE id=?",[$uid]);
            if (!$u) return false;
            if ($u->role === 'admin') return true;
            return $u->vip_expiry && strtotime($u->vip_expiry) > time();
        } catch (\Throwable $e) { return false; }
    }

    public static function grantVip(int $uid, int $days): void {
        $p = self::pfx();
        $u = TipsterDB::row("SELECT vip_expiry FROM `{$p}users` WHERE id=?",[$uid]);
        $base = ($u && $u->vip_expiry && strtotime($u->vip_expiry) > time()) ? strtotime($u->vip_expiry) : time();
        TipsterDB::update("{$p}users", ['vip_expiry'=>date('Y-m-d H:i:s', $base + $days * 86400)], ['id'=>$uid]);
    }

    public static function getExpiry(?int $uid = null): ?string {
        $uid = $uid ?? self::uid();
        if (!$uid) return null;
        try { return TipsterDB::val("SELECT vip_expiry FROM `".self::pfx()."users` WHERE id=?",[$uid]) ?: null; }
        catch (\Throwable $e) { return null; }
    }

    /* ── Wallet (atomic) ───────────────────────────────── */
    public static function wallet(?int $uid = null): float {
        $uid = $uid ?? self::uid();
        if (!$uid) return 0.0;
        try { return (float)TipsterDB::val("SELECT wallet FROM `".self::pfx()."users` WHERE id=?",[$uid]); }
        catch (\Throwable $e) { return 0.0; }
    }

    public static function credit(int $uid, float $amount): void {
        TipsterDB::query("UPDATE `".self::pfx()."users` SET wallet=wallet+? WHERE id=?",[round($amount,2),$uid]);
    }

    /** Single UPDATE with a balance guard: two simultaneous requests cannot overspend. */
    public static function deduct(int $uid, float $amount): bool {
        $st = TipsterDB::query("UPDATE `".self::pfx()."users` SET wallet=wallet-? WHERE id=? AND wallet>=?",[round($amount,2),$uid,round($amount,2)]);
        return $st->rowCount() === 1;
    }

    /* ── Currency ──────────────────────────────────────── */
    public static function currency(): string { return TipsterDB::getSetting('currency','GHS'); }
    public static function symbol(): string {
        $map = ['USD'=>'$','GHS'=>'GH₵','NGN'=>'₦','KES'=>'KSh','ZAR'=>'R','USDT'=>'$'];
        $c = self::currency();
        return $map[$c] ?? $c;
    }

    /* ── Plans ─────────────────────────────────────────── */
    public static function plans(): array {
        return [
            'daily'   => ['id'=>'daily',  'name'=>'Daily VIP',  'price'=>floatval(TipsterDB::getSetting('price_daily',5)),   'days'=>1,  'icon'=>'sun',   'features'=>['All VIP tips 24h','Confidence ratings','Stake levels','Banker tips']],
            'weekly'  => ['id'=>'weekly', 'name'=>'Weekly VIP', 'price'=>floatval(TipsterDB::getSetting('price_weekly',25)),  'days'=>7,  'icon'=>'calendar',  'popular'=>true,'features'=>['All VIP tips 7 days','Confidence ratings','Stake levels','Banker tips','Priority alerts']],
            'monthly' => ['id'=>'monthly','name'=>'Monthly VIP','price'=>floatval(TipsterDB::getSetting('price_monthly',75)), 'days'=>30, 'icon'=>'crown',   'features'=>['All VIP tips 30 days','Confidence ratings','Stake levels','Banker tips','WhatsApp alerts','Priority support']],
        ];
    }

    /** Charge wallet and extend VIP. Returns false if funds are insufficient. */
    public static function purchasePlan(int $uid, array $plan, string $method = 'wallet', ?string $ref = null): bool {
        if (!self::deduct($uid, $plan['price'])) return false;
        $had = self::getExpiry($uid);
        $kind = $had && strtotime($had) > time() ? 'renewal' : 'welcome';
        self::grantVip($uid, (int)$plan['days']);
        TipsterDB::insert(self::pfx().'transactions',[
            'user_id'=>$uid,'type'=>'subscription','plan_id'=>$plan['id'],'amount'=>$plan['price'],
            'method'=>$method,'reference'=>$ref,'status'=>'completed','created_at'=>tp_now(),
        ]);
        try { TipsterMailer::sendSubscription($uid, $plan); } catch (\Throwable $e) {}
        TipsterSms::notify($uid, $kind, ['plan'=>$plan['name'], 'amount'=>number_format((float)$plan['price'], 2)]);
        return true;
    }

    public static function ajaxSubscribe(): void {
        TipsterCSRF::verify();
        $user = TipsterAuth::currentUser();
        if (!$user) tp_json(['success'=>false,'message'=>'Please login to subscribe.']);
        $pid = tp_post('plan_id');
        $plans = self::plans();
        if ($pid === 'banger') {
            if (($why = TipsterBanger::canJoin((int)$user->id)) !== '') tp_json(['success'=>false,'message'=>$why]);
            $plans['banger'] = TipsterBanger::plan();
        }
        if (!isset($plans[$pid])) tp_json(['success'=>false,'message'=>'Invalid plan.']);
        $plan = $plans[$pid];
        if (TipsterPinGate::actionRequired((int)$user->id) && !TipsterPinGate::consume('wallet_purchase',(int)$user->id)) {
            tp_json(['success'=>false,'need_pin'=>true,'message'=>'Enter your Security PIN to authorize this wallet purchase.'], 403);
        }
        if (!($pid === 'banger' ? TipsterBanger::purchase((int)$user->id) : self::purchasePlan((int)$user->id, $plan))) {
            tp_json(['success'=>false,'message'=>'Insufficient wallet balance. Please top up first.','need_topup'=>true]);
        }
        tp_json(['success'=>true,'message'=>$plan['name'].' activated!','expiry'=>$pid === 'banger' ? TipsterBanger::expiry((int)$user->id) : self::getExpiry((int)$user->id)]);
    }

    public static function uid(): int { $u = TipsterAuth::currentUser(); return $u ? (int)$u->id : 0; }
}
