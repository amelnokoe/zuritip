<?php if (!defined('TIPSTER_ROOT')) exit; ?>
<?php require TIPSTER_ROOT.'/templates/admin/partials/admin_header.php'; ?>
<div class="adm-content">
  <div class="adm-page-title">Members</div>
  <div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:18px">
    <?php foreach(['vip'=>'VIP Only','all'=>'All Members'] as $k=>$v): ?>
    <a href="?filter=<?php tp_e($k); ?>" class="adm-btn <?php echo ($filter??'vip')===$k?'adm-btn-gold':'adm-btn-ghost'; ?>"><?php tp_e($v); ?></a>
    <?php endforeach; ?>
  </div>
  <div class="adm-card">
    <?php if(empty($users)): ?><div class="adm-empty">No members found.</div>
    <?php else: ?>
    <table class="adm-table">
      <thead><tr><th>Name</th><th>Email</th><th>Phone</th><th>Wallet</th><th>VIP Expiry</th><th>Joined</th><th>Actions</th></tr></thead>
      <tbody>
      <?php foreach ($users as $u): $isActive = $u->vip_expiry && strtotime($u->vip_expiry) > time(); ?>
      <tr>
        <td><strong><?php tp_e($u->name); ?></strong></td>
        <td style="font-family:monospace;font-size:12px"><?php tp_e($u->email); ?></td>
        <td style="font-size:12px"><?php tp_e($u->phone ?: '—'); ?></td>
        <td style="color:var(--gold);font-weight:700"><?php tp_e(TipsterAccess::symbol().number_format($u->wallet,2)); ?></td>
        <td>
          <?php if ($isActive): ?>
          <span class="adm-badge adm-badge-gold"><?php echo tp_icon('star', 11); ?> <?php echo htmlspecialchars(date('d/m/Y',strtotime($u->vip_expiry))); ?></span>
          <?php else: ?>
          <span class="adm-badge adm-badge-gray">Free</span>
          <?php endif; ?>
        </td>
        <td style="font-size:11px;color:var(--white4)"><?php echo htmlspecialchars(date('d/m/Y',strtotime($u->created_at))); ?></td>
        <td style="white-space:nowrap">
          <button class="adm-btn adm-btn-sm adm-btn-gold" onclick="grantVip(<?php echo $u->id; ?>,'<?php tp_e(addslashes($u->name)); ?>')"><?php echo tp_icon('star', 14); ?> Grant VIP</button>
          <button class="adm-btn adm-btn-sm adm-btn-ghost" onclick="setPhone(<?php echo $u->id; ?>,<?php tp_e(json_encode((string)$u->phone)); ?>)"><?php echo tp_icon('smartphone', 14); ?> Phone</button>
          <button class="adm-btn adm-btn-sm adm-btn-ghost" onclick="addWallet(<?php echo $u->id; ?>,'<?php tp_e(addslashes($u->name)); ?>')"><?php echo tp_icon('wallet', 14); ?> Add Funds</button>
        </td>
      </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    <?php endif; ?>
  </div>
</div>
<script>
function grantVip(uid, name) {
  const days = prompt('Grant VIP to ' + name + '\nHow many days?','7');
  if (!days || isNaN(days)) return;
  const fd = new FormData(); fd.append('user_id',uid); fd.append('days',days); fd.append('_csrf',TP.csrf);
  fetch(TP.apiBase+'/admin/grant-vip',{method:'POST',body:fd}).then(r=>r.json()).then(r=>{
    alert(r.message); if(r.success) location.reload();
  });
}
function setPhone(uid, current) {
  const phone = prompt('Phone number (leave empty to remove it)', current);
  if (phone === null) return;
  const optin = phone && confirm('Has this member agreed to receive result alerts by SMS?\nOK = yes, Cancel = no');
  const fd = new FormData(); fd.append('user_id',uid); fd.append('phone',phone); fd.append('optin',optin?'1':'0'); fd.append('_csrf',TP.csrf);
  fetch(TP.apiBase+'/admin/member-phone',{method:'POST',body:fd}).then(r=>r.json()).then(r=>{
    alert(r.message); if(r.success) location.reload();
  });
}
function addWallet(uid, name) {
  const amt = prompt('Add wallet funds to ' + name + '\nAmount (' + TP.symbol + '):');
  if (!amt || isNaN(amt) || parseFloat(amt) <= 0) return;
  const fd = new FormData(); fd.append('user_id',uid); fd.append('amount',amt); fd.append('_csrf',TP.csrf);
  fetch(TP.apiBase+'/admin/add-wallet',{method:'POST',body:fd}).then(r=>r.json()).then(r=>{
    alert(r.message); if(r.success) location.reload();
  });
}
</script>
<?php require TIPSTER_ROOT.'/templates/admin/partials/admin_footer.php'; ?>
