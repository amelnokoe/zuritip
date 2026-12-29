<?php
if (!defined('TIPSTER_ROOT')) exit;
$p = TipsterConfig::get('db_prefix','tp_');
$poster = ctype_digit((string)($tipsterId ?? '')) ? TipsterShare::poster((int)$tipsterId) : null;
if (!$poster) { http_response_code(404); require TIPSTER_ROOT.'/templates/404/index.php'; return; }
$site = TipsterDB::getSetting('site_name','Naval Stakes');
$tips = TipsterDB::rows("SELECT * FROM `{$p}tips` WHERE posted_by=? ORDER BY published_at DESC LIMIT 20", [(int)$poster->id]);
$tp_page = array_merge([
    'title'       => $poster->name.' — Tips on '.$site,
    'description' => "Follow {$poster->name}'s football and basketball tips on {$site}.",
], TipsterShare::meta($poster));
require TIPSTER_ROOT.'/templates/partials/header.php';
?>
<section class="tp-section" style="padding-top:36px;max-width:760px">
  <div class="tp-card" style="margin-bottom:16px">
    <div class="tp-section-label">TIPSTER</div>
    <h1 class="tp-section-title" style="margin:8px 0 16px"><?php tp_e($poster->name); ?></h1>
    <?php echo TipsterShare::buttons(TipsterShare::profileUrl((int)$poster->id), $poster->name.' on '.$site); ?>
  </div>
  <div class="tp-card">
    <?php if (!$tips): ?><p style="color:var(--white4)">No tips yet.</p><?php endif; ?>
    <?php foreach ($tips as $t): ?>
      <a class="tp-tx-item" style="text-decoration:none" href="<?php tp_e(TipsterShare::tipUrl((int)$t->id)); ?>">
        <div class="tp-tx-body">
          <div class="tp-tx-name"><?php tp_e($t->home.' vs '.$t->away); ?></div>
          <div class="tp-tx-date"><?php echo $t->kickoff ? htmlspecialchars(date('d M Y H:i', strtotime($t->kickoff))) : ''; ?> · <?php tp_e($t->access === 'vip' ? 'VIP' : 'FREE'); ?><?php if ($t->result !== 'pending'): ?> · <?php tp_e(strtoupper($t->result)); ?><?php endif; ?></div>
        </div>
      </a>
    <?php endforeach; ?>
  </div>
</section>
<?php require TIPSTER_ROOT.'/templates/partials/footer.php'; ?>
