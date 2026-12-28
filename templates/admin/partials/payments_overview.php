<?php if (!defined('TIPSTER_ROOT')) exit;
/* Money members have actually paid in: completed top-ups. Plans bought from the wallet are that same
   money being spent, and wallet credit added by hand is not a payment, so neither is counted twice. */
$__t    = TipsterConfig::get('db_prefix','tp_').'transactions';
$__sym  = TipsterAccess::symbol();
$__fmt  = static fn($v) => $__sym.number_format((float)$v, 2);
$__paid = "status='completed' AND type='topup' AND method<>'admin'";
$__sum  = static fn(string $from, ?string $to = null) => TipsterDB::row(
    "SELECT COALESCE(SUM(amount),0) total, COUNT(*) n FROM `{$__t}` WHERE {$__paid} AND created_at>=?".($to ? ' AND created_at<?' : ''),
    $to ? [$from, $to] : [$from]);
$__d = static fn(string $rel) => date('Y-m-d 00:00:00', strtotime($rel));
$__periods = [
    'Today'      => [$__d('today'),                    'Yesterday',  [$__d('yesterday'), $__d('today')]],
    'This week'  => [$__d('monday this week'),         'Last week',  [$__d('monday last week'), $__d('monday this week')]],
    'This month' => [date('Y-m-01 00:00:00'),          'Last month', [$__d('first day of last month'), date('Y-m-01 00:00:00')]],
    'This year'  => [date('Y-01-01 00:00:00'),         'Last year',  [(date('Y')-1).'-01-01 00:00:00', date('Y-01-01 00:00:00')]],
    'All time'   => ['1970-01-02 00:00:00',            '',           null],
];
$__byDay = $__byMonth = [];
for ($i = 29; $i >= 0; $i--) $__byDay[date('Y-m-d', strtotime("-$i days"))] = 0.0;
for ($i = 11; $i >= 0; $i--) $__byMonth[date('Y-m', strtotime(date('Y-m-01')." -$i months"))] = 0.0;
foreach (TipsterDB::rows("SELECT DATE_FORMAT(created_at,'%Y-%m-%d') k, SUM(amount) v FROM `{$__t}` WHERE {$__paid} AND created_at>=? GROUP BY k", [array_key_first($__byDay).' 00:00:00']) as $r) if (isset($__byDay[$r->k])) $__byDay[$r->k] = (float)$r->v;
foreach (TipsterDB::rows("SELECT DATE_FORMAT(created_at,'%Y-%m') k, SUM(amount) v FROM `{$__t}` WHERE {$__paid} AND created_at>=? GROUP BY k", [array_key_first($__byMonth).'-01 00:00:00']) as $r) if (isset($__byMonth[$r->k])) $__byMonth[$r->k] = (float)$r->v;
$__methods = TipsterDB::rows("SELECT method, COUNT(*) n, SUM(amount) total, SUM(IF(created_at>=?,amount,0)) month FROM `{$__t}` WHERE {$__paid} GROUP BY method ORDER BY total DESC", [date('Y-m-01 00:00:00')]);
$__pending = TipsterDB::row("SELECT COUNT(*) n, COALESCE(SUM(amount),0) total FROM `{$__t}` WHERE status='pending' AND type='topup' AND method NOT IN ('paystack','flutterwave')");
$__plans   = TipsterDB::row("SELECT COUNT(*) n, COALESCE(SUM(amount),0) total FROM `{$__t}` WHERE status='completed' AND type='subscription' AND created_at>=?", [date('Y-m-01 00:00:00')]);
$__bars = static function (array $data, string $label, string $tick) use ($__fmt) {
    $max = max($data) ?: 1; $i = 0; $every = count($data) > 12 ? 5 : 1; $n = count($data);
    echo '<div class="pay-bars" role="img" aria-label="'.tp_h($label).'">';
    foreach ($data as $k => $v) {
        $name = date($tick, strtotime(strlen($k) === 7 ? $k.'-01' : $k));
        echo '<div class="pay-bar" title="'.tp_h($name.': '.$__fmt($v)).'"><span><i style="height:'.($v > 0 ? max(2, round($v / $max * 100)) : 0).'%"></i></span><small>'.((($n - 1 - $i) % $every) === 0 ? tp_h($name) : '&nbsp;').'</small></div>';
        $i++;
    }
    echo '</div>';
};
?>
<style>
.pay-bars{display:flex;gap:4px;align-items:stretch;height:180px}
.pay-bar{flex:1;min-width:0;display:flex;flex-direction:column;gap:6px;align-items:center}
.pay-bar span{flex:1;width:100%;display:flex;align-items:flex-end;background:rgba(255,255,255,.03);border-radius:5px;overflow:hidden}
.pay-bar i{display:block;width:100%;background:var(--gold);border-radius:5px 5px 0 0}
.pay-bar:hover span{background:rgba(255,255,255,.08)}
.pay-bar small{font-size:10px;color:var(--white4);white-space:nowrap;height:12px;overflow:visible;display:flex;justify-content:center}
.pay-sub{font-size:11px;color:var(--white5);margin-top:2px}
</style>
<div data-panel="Overview">
  <div class="adm-stats">
    <?php foreach ($__periods as $__name => [$__from, $__prevName, $__prev]): $__now = $__sum($__from); ?>
    <div class="adm-stat-card"><div class="adm-stat-body">
      <div class="adm-stat-lbl"><?php tp_e($__name); ?></div>
      <div class="adm-stat-val" style="color:var(--gold)"><?php tp_e($__fmt($__now->total)); ?></div>
      <div class="pay-sub"><?php echo (int)$__now->n; ?> payment<?php echo (int)$__now->n === 1 ? '' : 's'; ?><?php if ($__prev): ?> · <?php tp_e($__prevName.' '.$__fmt($__sum(...$__prev)->total)); ?><?php endif; ?></div>
    </div></div>
    <?php endforeach; ?>
  </div>
  <div class="adm-card" style="margin-top:18px">
    <div class="adm-card-title" style="margin-bottom:14px">Last 30 days</div>
    <?php $__bars($__byDay, 'Money received each day for the last 30 days', 'j M'); ?>
  </div>
  <div class="adm-card" style="margin-top:18px">
    <div class="adm-card-title" style="margin-bottom:14px">Last 12 months</div>
    <?php $__bars($__byMonth, 'Money received each month for the last 12 months', 'M'); ?>
  </div>
  <div class="adm-card" style="margin-top:18px">
    <div class="adm-card-title" style="margin-bottom:14px">How members paid</div>
    <?php if (!$__methods): ?><div class="adm-empty">No payments received yet.</div>
    <?php else: ?>
    <div class="adm-table-wrap"><table class="adm-table">
      <thead><tr><th>Method</th><th>Payments</th><th>This month</th><th>All time</th></tr></thead>
      <tbody>
      <?php foreach ($__methods as $m): ?>
      <tr><td><?php tp_e(ucfirst($m->method ?: '—')); ?></td><td><?php echo (int)$m->n; ?></td><td><?php tp_e($__fmt($m->month)); ?></td><td><strong style="color:var(--gold)"><?php tp_e($__fmt($m->total)); ?></strong></td></tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
    <?php endif; ?>
    <p style="color:var(--white4);font-size:12px;margin:14px 0 0">
      VIP plans bought this month: <?php echo (int)$__plans->n; ?> (<?php tp_e($__fmt($__plans->total)); ?>), paid from wallets.
      <?php if ((int)$__pending->n): ?><br><a href="?status=pending#tab=Transactions" style="color:var(--gold)"><?php echo (int)$__pending->n; ?> manual payment<?php echo (int)$__pending->n === 1 ? '' : 's'; ?> (<?php tp_e($__fmt($__pending->total)); ?>) waiting for you to confirm</a><?php endif; ?>
      <br>Amounts are before provider fees. Wallet credit you add by hand is not counted.
    </p>
  </div>
</div>
