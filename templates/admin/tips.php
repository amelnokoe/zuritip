<?php if (!defined('TIPSTER_ROOT')) exit; ?>
<?php require TIPSTER_ROOT.'/templates/admin/partials/admin_header.php'; ?>
<div class="adm-content">
  <div class="adm-page-title">Manage Tips</div>
  <div class="adm-card">
    <div class="adm-card-header">
      <div class="adm-card-title">All Tips (Latest 200)</div>
      <div style="display:flex;gap:8px;flex-wrap:wrap"><a href="<?php echo tp_url('account#share-image'); ?>" class="adm-btn adm-btn-ghost"><?php echo tp_icon('send', 14); ?> My share image</a><a href="<?php echo tp_url('canvas'); ?>" class="adm-btn adm-btn-gold">+ Post New</a></div>
    </div>
    <?php if(empty($tips)): ?><div class="adm-empty">No tips yet. <a href="<?php echo tp_url('canvas'); ?>" style="color:var(--gold)">Post the first →</a></div>
    <?php else: ?>
    <table class="adm-table">
      <thead><tr><th>Match</th><th>Tip</th><th>Odds</th><th>Access</th><th>Sport</th><th>Kickoff</th><th>Result</th><th>Actions</th></tr></thead>
      <tbody>
      <?php foreach ($tips as $t): ?>
      <tr id="tip-<?php echo $t->id; ?>">
        <td><strong style="font-size:13px"><?php tp_e($t->home.' vs '.$t->away); ?></strong><?php if($t->league): ?><br><small style="color:var(--white4)"><?php tp_e($t->league); ?></small><?php endif; ?></td>
        <td><span class="adm-badge adm-badge-blue"><?php tp_e($t->tip_val); ?></span><?php if($t->is_banker): ?><br><span class="adm-badge adm-badge-gold" style="font-size:8px;margin-top:3px"><?php echo tp_icon('star', 8); ?> BANKER</span><?php endif; ?></td>
        <td><strong style="color:var(--gold);font-family:var(--font-display);font-size:18px"><?php tp_e($t->odds); ?></strong></td>
        <td><span class="adm-badge <?php echo $t->access==='vip'?'adm-badge-gold':'adm-badge-gray'; ?>"><?php tp_e(strtoupper($t->access)); ?></span></td>
        <td><?php tp_e(ucfirst($t->sport)); ?></td>
        <td style="font-family:monospace;font-size:11px;color:var(--white4)"><?php echo $t->kickoff?htmlspecialchars(date('d/m H:i',strtotime($t->kickoff))):'—'; ?></td>
        <td>
          <?php if($t->result==='won') echo '<span class="adm-badge adm-badge-green">WON</span>';
          elseif($t->result==='lost') echo '<span class="adm-badge adm-badge-red">LOST</span>';
          elseif($t->result==='void') echo '<span class="adm-badge adm-badge-gray">VOID</span>';
          else echo '<span class="adm-badge adm-badge-gray">PENDING</span>'; ?>
        </td>
        <td style="white-space:nowrap">
          <a href="<?php tp_e(TipsterShare::tipUrl((int)$t->id)); ?>" class="adm-btn adm-btn-sm adm-btn-ghost" target="_blank" rel="noopener"><?php echo tp_icon('external-link', 14); ?> Share</a>
          <a href="<?php echo tp_url('canvas?edit='.$t->id); ?>" class="adm-btn adm-btn-sm adm-btn-ghost"><?php echo tp_icon('pencil', 14); ?> Edit</a>
          <button class="adm-btn adm-btn-sm adm-btn-red" onclick="delTip(<?php echo $t->id; ?>,'<?php tp_e(addslashes($t->home.' vs '.$t->away)); ?>')"><?php echo tp_icon('trash-2', 14); ?></button>
        </td>
      </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    <?php endif; ?>
  </div>
</div>
<script>
function delTip(id, name) {
  if (!confirm('Delete: ' + name + '?')) return;
  const fd = new FormData(); fd.append('id',id); fd.append('_csrf',TP.csrf);
  fetch(TP.apiBase+'/admin/delete-tip',{method:'POST',body:fd}).then(r=>r.json()).then(r=>{
    if(r.success){ document.getElementById('tip-'+id).remove(); }
    else alert(r.message);
  });
}
</script>
<?php require TIPSTER_ROOT.'/templates/admin/partials/admin_footer.php'; ?>
