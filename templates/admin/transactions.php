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
          <button class="adm-btn adm-btn-sm adm-btn-green" onclick="confirmTx(<?php echo $tx->id; ?>)"><?php echo tp_icon('check', 14); ?> Confirm</button>
          <button class="adm-btn adm-btn-sm adm-btn-red" onclick="rejectTx(<?php echo $tx->id; ?>)"><?php echo tp_icon('x', 14); ?> Reject</button>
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
<script>
function confirmTx(id) {
  if (!confirm('Confirm this transaction and credit the wallet?')) return;
  const fd = new FormData(); fd.append('tx_id',id); fd.append('_csrf',TP.csrf);
  fetch(TP.apiBase+'/admin/confirm-tx',{method:'POST',body:fd}).then(r=>r.json()).then(r=>{
    if(r.success){ document.getElementById('tx-row-'+id).remove(); alert(r.message); }
    else alert(r.message);
  });
}
function rejectTx(id) {
  const reason = prompt('Reason for rejection (optional):') ?? '';
  const fd = new FormData(); fd.append('tx_id',id); fd.append('reason',reason); fd.append('_csrf',TP.csrf);
  fetch(TP.apiBase+'/admin/reject-tx',{method:'POST',body:fd}).then(r=>r.json()).then(r=>{
    if(r.success) location.reload(); else alert(r.message);
  });
}
</script>
<?php require TIPSTER_ROOT.'/templates/admin/partials/admin_footer.php'; ?>
