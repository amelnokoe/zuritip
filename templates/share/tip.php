<?php
if (!defined('TIPSTER_ROOT')) exit;
$p = TipsterConfig::get('db_prefix','tp_');
$tip = ctype_digit((string)($tipId ?? '')) ? TipsterDB::row("SELECT * FROM `{$p}tips` WHERE id=?", [(int)$tipId]) : null;
if (!$tip) { http_response_code(404); require TIPSTER_ROOT.'/templates/404/index.php'; return; }
$poster = TipsterShare::poster((int)$tip->posted_by);
$site   = TipsterDB::getSetting('site_name','Naval Stakes');
$match  = $tip->home.' vs '.$tip->away;
$vip    = $tip->access === 'vip';
$viewer = TipsterAuth::currentUser();
$unlocked = !$vip || TipsterAccess::isVip() || ($viewer && TipsterRoles::can($viewer->role, 'tips'));
$by = $poster ? $poster->name : $site;
/* The preview text is public: a VIP pick, its odds and its booking code must never appear in it. */
$tp_page = array_merge([
    'title'       => ($vip ? 'VIP tip: ' : '').$match.' — '.$by,
    'description' => $vip ? "A VIP tip from {$by}. Unlock it on {$site}." : "{$by}'s tip: {$tip->tip_val} @ {$tip->odds}. More on {$site}.",
    'article'     => false,
], TipsterShare::meta($poster));
require TIPSTER_ROOT.'/templates/partials/header.php';
?>
<section class="tp-section" style="padding-top:36px;max-width:760px">
  <div class="tp-card">
    <div class="tp-section-label"><?php tp_e($vip ? 'VIP TIP' : 'FREE TIP'); ?><?php if ($tip->league): ?> · <?php tp_e($tip->league); ?><?php endif; ?></div>
    <h1 class="tp-section-title" style="margin:8px 0"><?php tp_e($match); ?></h1>
    <p style="color:var(--white4);font-size:13px;margin-bottom:16px">
      <?php if ($poster): ?>Posted by <a style="color:var(--gold)" href="<?php tp_e(TipsterShare::profileUrl((int)$poster->id)); ?>"><?php tp_e($poster->name); ?></a> · <?php endif; ?>
      <?php echo $tip->kickoff ? htmlspecialchars(date('D d M, H:i', strtotime($tip->kickoff))).' GMT' : ''; ?>
    </p>
    <?php if ($unlocked): ?>
      <p style="font-size:18px;margin-bottom:6px"><span class="badge-tip"><?php tp_e($tip->tip_val); ?></span> <strong style="color:var(--gold)">@ <?php tp_e($tip->odds); ?></strong></p>
      <?php if ($tip->booking_code): ?><p>Booking code: <button type="button" class="tp-code" data-tap-copy="<?php tp_e($tip->booking_code); ?>" title="Tap to copy"><?php tp_e($tip->booking_code); ?></button></p><?php endif; ?>
      <?php if ($tip->result !== 'pending'): ?><p style="margin-top:8px"><?php tp_e(strtoupper($tip->result)); ?></p><?php endif; ?>
    <?php else: ?>
      <p style="color:var(--white3);margin-bottom:12px">This pick is for VIP members.</p>
      <a class="tp-btn tp-btn-gold" href="<?php echo tp_url('pricing'); ?>">View VIP plans</a>
    <?php endif; ?>
    <div style="margin-top:22px"><?php echo TipsterShare::buttons(TipsterShare::tipUrl((int)$tip->id), $match.' — '.$by); ?></div>
  </div>
</section>
<?php require TIPSTER_ROOT.'/templates/partials/footer.php'; ?>
