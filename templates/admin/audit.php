<?php if (!defined('TIPSTER_ROOT')) exit; require TIPSTER_ROOT.'/templates/admin/partials/admin_header.php'; ?>
<div class="adm-content">
  <div class="adm-page-title">Audit log</div>
  <div class="adm-card">
    <?php if (!$logs): ?><div class="adm-empty">No admin activity recorded yet.</div><?php else: ?>
    <table class="adm-table"><thead><tr><th>When</th><th>Who</th><th>Action</th><th>Detail</th><th>IP</th></tr></thead><tbody>
    <?php foreach ($logs as $l): ?>
      <tr><td><?php tp_e($l->created_at); ?></td><td><?php tp_e($l->email ?: 'system'); ?></td><td><span class="adm-badge adm-badge-blue"><?php tp_e($l->action); ?></span></td><td><?php tp_e($l->detail); ?></td><td><?php tp_e($l->ip); ?></td></tr>
    <?php endforeach; ?></tbody></table><?php endif; ?>
  </div>
</div>
<?php require TIPSTER_ROOT.'/templates/admin/partials/admin_footer.php'; ?>
