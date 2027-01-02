<?php if (!defined('TIPSTER_ROOT')) exit; ?>
<?php require TIPSTER_ROOT.'/templates/admin/partials/admin_header.php'; ?>
<div class="adm-content">
  <div class="adm-page-title">Transactions</div>
  <?php require TIPSTER_ROOT.'/templates/admin/partials/payments_overview.php'; ?>
  <div data-panel="Transactions">
  <div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:18px">
    <?php foreach(['all'=>'All','pending'=>'Pending','completed'=>'Completed','failed'=>'Failed'] as $k=>$v): ?>
    <a href="?status=<?php tp_e($k); ?>#tab=Transactions" class="adm-btn <?php echo ($status??'all')===$k?'adm-btn-gold':'adm-btn-ghost'; ?>"><?php tp_e($v); ?></a>
    <?php endforeach; ?>
  </div>
  <div class="adm-card" id="adm-tx-msg-wrap"></div>
  <div class="adm-card">
    <?php if(empty($txs)): ?><div class="adm-empty">No transactions found.</div>
    <?php else: ?>
    <table class="adm-table">
      <thead><tr><th>User</th><th>Type</th><th>Amount</th><th>Method</th><th>Reference</th><th>Date</th><th>Status</th><th>Actions</th></tr></thead>
      <tbody>
      <?php foreach ($txs as $tx): ?>
      <tr id="tx-row-<?php echo $tx->id; ?>">
        <td><strong><?php tp_e($tx->name??'—'); ?></strong><br><small style="color:var(--white4);font-family:monospace"><?php tp_e($tx->email??''); ?></small></td>
        <td><span class="adm-badge <?php echo $tx->type==='subscription'?'adm-badge-gold':'adm-badge-blue'; ?>"><?php tp_e(strtoupper($tx->type)); ?></span><?php if($tx->plan_id): ?><br><small style="color:var(--white4)"><?php tp_e($tx->plan_id); ?></small><?php endif; ?></td>
        <td><strong style="color:var(--gold)"><?php tp_e(TipsterAccess::symbol().number_format($tx->amount,2)); ?></strong></td>
        <td><span class="adm-badge adm-badge-gray"><?php tp_e(strtoupper($tx->method??'—')); ?></span></td>
        <td style="font-family:monospace;font-size:11px;max-width:140px;word-break:break-all"><?php if (!empty($tx->reference)): ?><span data-tap-copy title="Tap to copy"><?php tp_e($tx->reference); ?></span><?php else: ?>—<?php endif; ?></td>
        <td style="font-size:11px;color:var(--white4);font-family:monospace"><?php echo htmlspecialchars(date('d/m/y H:i',strtotime($tx->created_at))); ?></td>
        <td>
          <span class="adm-badge <?php echo $tx->status==='completed'?'adm-badge-green':($tx->status==='pending'?'adm-badge-gold':'adm-badge-red'); ?>">
            <?php tp_e(strtoupper($tx->status)); ?>
          </span>
        </td>
        <td style="white-space:nowrap">
          <?php if ($tx->status==='pending'): ?>
          <button class="adm-btn adm-btn-sm adm-btn-green" onclick="confirmTx(<?php echo (int)$tx->id; ?>,<?php echo (float)$tx->amount; ?>,<?php tp_e(json_encode((string)$tx->plan_id)); ?>,<?php echo $tx->type==='topup'?'true':'false'; ?>,<?php echo $tx->status==='pending' && TipsterBanger::canJoin((int)$tx->user_id)==='' ?'true':'false'; ?>)"><?php echo tp_icon('check', 14); ?> Confirm</button>
          <button class="adm-btn adm-btn-sm adm-btn-red" onclick="rejectTx(<?php echo (int)$tx->id; ?>,<?php echo in_array($tx->method,['paystack','flutterwave'],true)?'false':'true'; ?>)"><?php echo tp_icon('x', 14); ?> Reject</button>
          <?php else: ?><span style="color:var(--white5);font-size:11px">—</span><?php endif; ?>
        </td>
      </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    <?php endif; ?>
  </div>
  </div>
</div>
<dialog id="tx-dlg" style="margin:auto;background:#0f1424;color:#e5e9f5;border:1px solid rgba(255,255,255,.15);border-radius:12px;padding:20px;max-width:380px">
  <form method="dialog">
    <p style="margin:0 0 12px;font-weight:700">Check the money has arrived, then choose what the member gets.</p>
    <select class="adm-select" id="tx-plan">
      <?php foreach (TipsterAccess::plans() as $pl): ?><option value="<?php tp_e($pl['id']); ?>" data-price="<?php echo (float)$pl['price']; ?>"><?php tp_e($pl['name'].' ('.TipsterAccess::symbol().number_format($pl['price'],2).')'); ?></option><?php endforeach; ?>
      <option value="banger" data-price="<?php echo TipsterBanger::price(); ?>"><?php tp_e('Naval Banger, 1 week ('.TipsterAccess::symbol().number_format(TipsterBanger::price(),2).')'); ?></option>
      <option value="">Wallet credit only, no VIP</option>
    </select>
    <div style="display:flex;gap:8px;justify-content:flex-end;margin-top:16px">
      <button class="adm-btn adm-btn-ghost" value="no">Cancel</button>
      <button class="adm-btn adm-btn-green" value="yes">Payment received</button>
    </div>
  </form>
</dialog>
<script>
function sendConfirm(id, plan) {
  const fd = new FormData(); fd.append('tx_id',id); fd.append('_csrf',TP.csrf);
  if (plan !== null) fd.append('plan_id', plan);
  fetch(TP.apiBase+'/admin/confirm-tx',{method:'POST',body:fd}).then(r=>r.json()).then(r=>{
    if(r.success){ document.getElementById('tx-row-'+id).remove(); alert(r.message); }
    else alert(r.message);
  });
}
function confirmTx(id, amount, planId, topup, banger) {
  if (!topup) { if (confirm('Confirm this transaction?')) sendConfirm(id, null); return; }
  const dlg = document.getElementById('tx-dlg'), sel = document.getElementById('tx-plan');
  let best = '', price = 0;
  Array.from(sel.options).forEach(o => {
    const p = parseFloat(o.dataset.price || 0);
    o.disabled = p > amount + 0.001 || (o.value === 'banger' && !banger);
    if (o.value && !o.disabled && p > price) { best = o.value; price = p; }
  });
  sel.value = Array.from(sel.options).some(o => o.value === planId && planId && !o.disabled) ? planId : best;
  dlg.returnValue = '';
  dlg.onclose = () => { if (dlg.returnValue === 'yes') sendConfirm(id, sel.value); };
  dlg.showModal();
}
function rejectTx(id, manual) {
  const reason = prompt('Reason for rejection (optional):');
  if (reason === null) return;
  const fd = new FormData(); fd.append('tx_id',id); fd.append('reason',reason); fd.append('_csrf',TP.csrf);
  if (manual && confirm('Also send the member the "Payment not found" SMS?\nOK = send it, Cancel = no SMS')) fd.append('sms','1');
  fetch(TP.apiBase+'/admin/reject-tx',{method:'POST',body:fd}).then(r=>r.json()).then(r=>{
    if(r.success) location.reload(); else alert(r.message);
  });
}
</script>
<?php require TIPSTER_ROOT.'/templates/admin/partials/admin_footer.php'; ?>
