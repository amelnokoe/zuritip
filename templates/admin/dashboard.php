<?php if (!defined('TIPSTER_ROOT')) exit; ?>
<?php require TIPSTER_ROOT.'/templates/admin/partials/admin_header.php'; ?>
<div class="adm-content">
  <div class="adm-page-title">Dashboard</div>
  <?php if (TipsterAuth::can('tips') && ($__res = TipsterResults::openCount())): ?>
  <div class="adm-card" style="margin-bottom:18px;display:flex;gap:12px;align-items:center;justify-content:space-between;flex-wrap:wrap">
    <span style="font-size:14px"><b><?php echo $__res; ?></b> suggested result<?php echo $__res > 1 ? 's are' : ' is'; ?> waiting for your approval.</span>
    <a class="adm-btn adm-btn-gold" href="<?php echo tp_url('admin/results'); ?>">Review</a>
  </div>
  <?php endif; ?>

  <!-- Stat cards -->
  <div class="adm-stats">
    <?php foreach ([
      ['target','Tips Today',   $stats['tips_today'],  '#f5a623'],
      ['star','VIP Members',  $stats['vip_members'],  '#00d4ff'],
      ['users','Total Users',  $stats['total_users'],  '#10b981'],
      ['hourglass','Pending TXs', $stats['pending_tx'],    '#f43f5e'],
      ['wallet','Total Revenue',$stats['total_rev']?TipsterAccess::symbol().number_format($stats['total_rev'],2):'0','#a78bfa'],
      ['bar-chart-3','All Tips',     $stats['tips_total'],   '#fb923c'],
    ] as [$ico,$lbl,$val,$clr]): ?>
    <div class="adm-stat-card">
      <div class="adm-stat-icon" style="background:<?php echo $clr; ?>18;color:<?php echo $clr; ?>"><?php echo tp_icon($ico, 22); ?></div>
      <div class="adm-stat-body">
        <div class="adm-stat-val" style="color:<?php echo $clr; ?>"><?php tp_e($val); ?></div>
        <div class="adm-stat-lbl"><?php tp_e($lbl); ?></div>
      </div>
    </div>
    <?php endforeach; ?>
  </div>

  <!-- Today's tips -->
  <div class="adm-card" style="margin-top:28px">
    <div class="adm-card-header">
      <div class="adm-card-title">Today's Tips</div>
      <a href="<?php echo tp_url('canvas'); ?>" class="adm-btn adm-btn-gold"><?php echo tp_icon('plus',14); ?> Post Tip</a>
    </div>
    <?php if (empty($today_tips)): ?>
    <div class="adm-empty">No tips posted today yet. <a href="<?php echo tp_url('canvas'); ?>" style="color:var(--gold)">Post the first tip →</a></div>
    <?php else: ?>
    <table class="adm-table">
      <thead><tr><th>Match</th><th>Tip</th><th>Odds</th><th>Access</th><th>Kickoff</th><th>Result</th><th>Actions</th></tr></thead>
      <tbody>
      <?php foreach ($today_tips as $t): ?>
      <tr>
        <td><strong><?php tp_e($t->home.' vs '.$t->away); ?></strong><?php if($t->league): ?><br><small style="color:var(--white4)"><?php tp_e($t->league); ?></small><?php endif; ?></td>
        <td><span class="adm-badge adm-badge-blue"><?php tp_e($t->tip_val); ?></span></td>
        <td><strong style="color:var(--gold)"><?php tp_e($t->odds); ?></strong></td>
        <td><span class="adm-badge <?php echo $t->access==='vip'?'adm-badge-gold':'adm-badge-gray'; ?>"><?php tp_e(strtoupper($t->access)); ?></span></td>
        <td style="font-size:12px;font-family:monospace"><?php echo $t->kickoff?htmlspecialchars(date('H:i',strtotime($t->kickoff))):'—'; ?></td>
        <td>
          <?php if($t->result==='won') echo '<span class="adm-badge adm-badge-green">WON</span>';
          elseif($t->result==='lost') echo '<span class="adm-badge adm-badge-red">LOST</span>';
          else echo '<span class="adm-badge adm-badge-gray">PENDING</span>'; ?>
        </td>
        <td>
          <button class="adm-btn adm-btn-sm adm-btn-ghost" onclick="editTip(<?php echo $t->id; ?>)" title="Edit"><?php echo tp_icon('pencil', 14); ?></button>
          <button class="adm-btn adm-btn-sm adm-btn-red" onclick="deleteTip(<?php echo $t->id; ?>,'<?php tp_e(addslashes($t->home.' vs '.$t->away)); ?>')" title="Delete"><?php echo tp_icon('trash-2', 14); ?></button>
        </td>
      </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    <?php endif; ?>
  </div>

  <?php echo TipsterHooks::capture('admin_dashboard'); ?>
  <!-- Quick links -->
  <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:14px;margin-top:24px">
    <?php foreach ([
      [tp_url('admin/transactions'),'credit-card','Transactions','Review pending payments'],
      [tp_url('admin/members'),'users','Members','Manage VIP members'],
      [tp_url('canvas'),'pencil','Canvas','Post & manage tips'],
      [tp_url('admin/settings'),'settings','Settings','Configure platform'],
    ] as [$url,$ico,$lbl,$sub]): ?>
    <a href="<?php tp_e($url); ?>" class="adm-card" style="display:block;text-decoration:none;transition:all .18s">
      <div style="margin-bottom:10px;color:var(--gold)"><?php echo tp_icon($ico, 30); ?></div>
      <div style="font-weight:700;color:var(--white);margin-bottom:4px"><?php tp_e($lbl); ?></div>
      <div style="font-size:12px;color:var(--white4)"><?php tp_e($sub); ?></div>
    </a>
    <?php endforeach; ?>
  </div>
</div>
<script>
function deleteTip(id, name) {
  if (!confirm('Delete tip: ' + name + '?')) return;
  const fd = new FormData();
  fd.append('id', id);
  fd.append('_csrf', TP.csrf);
  fetch(TP.apiBase + '/admin/delete-tip', {method:'POST',body:fd})
    .then(r=>r.json()).then(r=>{ if(r.success) location.reload(); else alert(r.message); });
}
function editTip(id) { location.href = '<?php echo tp_url('canvas'); ?>?edit=' + id; }
</script>
<?php require TIPSTER_ROOT.'/templates/admin/partials/admin_footer.php'; ?>
