<?php if (!defined('TIPSTER_ROOT')) exit;
if (!TipsterAi::ready()) { http_response_code(404); require TIPSTER_ROOT.'/templates/404/index.php'; return; }
$member = TipsterAccess::uid() && TipsterAccess::isVip();
$picks = TipsterAi::picks((bool)$member);
$ratings = [];
foreach (TipsterAi::ratings((bool)$member) as $r) {
    $t = TipsterDB::row("SELECT home,away,tip_val,sport FROM `".TipsterAi::p()."tips` WHERE id=?", [(int)$r['tipId']]);
    if ($t) $ratings[] = $r + ['sport'=>$t->sport, 'home'=>$t->home, 'away'=>$t->away, 'pick'=>$t->tip_val];
}
require TIPSTER_ROOT.'/templates/partials/header.php';
$card = static function(array $x) { ?>
  <div class="cms-card" style="display:block">
    <?php if (!empty($x['locked'])): ?>
      <div class="cms-meta"><?php tp_e($x['league']); ?> · <?php tp_e(date('D j M H:i', strtotime($x['kickoff']))); ?></div>
      <h2><?php echo tp_icon('lock',16); ?> <?php tp_et('VIP members only'); ?></h2>
    <?php else: ?>
      <div class="cms-meta"><?php if (!empty($x['league'])) { tp_e($x['league']); echo ' · '; tp_e(date('D j M H:i', strtotime($x['kickoff']))); echo ' · '; } echo (int)$x['probability']; ?>% <?php tp_et('AI rating'); ?><?php if ($x['edited']) echo ' · '.tp_h(tp_t('Adjusted by Naval Stakes')); ?></div>
      <h2><?php if (!isset($x['sport'])) $x['sport'] = 'football'; echo TipsterBadges::img($x['sport'], $x['home'], 24); tp_e($x['home']); ?> v <?php echo TipsterBadges::img($x['sport'], $x['away'], 24); tp_e($x['away']); ?></h2>
      <p><strong><?php tp_e($x['pick']); ?></strong><br><?php tp_e($x['reason']); ?></p>
    <?php endif; ?>
  </div>
<?php }; ?>
<main class="cms-wrap">
  <h1 class="cms-h1">Naval AI</h1>
  <p class="cms-meta"><?php tp_et('AI estimates from recent results and team news. They are not promises. 18+ only.'); ?></p>
  <h2><?php tp_et('AI picks'); ?></h2>
  <div class="cms-list"><?php foreach ($picks as $x) $card($x); if (!$picks) echo '<p class="cms-meta">'.tp_h(tp_t('No AI picks yet today.')).'</p>'; ?></div>
  <?php if ($ratings): ?><h2><?php tp_et('AI rating of our tips'); ?></h2><div class="cms-list"><?php foreach ($ratings as $x) $card($x); ?></div><?php endif; ?>
  <?php if (!$member): ?><p><a class="tp-btn tp-btn-gold" href="<?php echo tp_url('pricing'); ?>"><?php tp_et('Get VIP'); ?></a></p><?php endif; ?>
  <p><button type="button" class="tp-btn" data-naval-chat><?php tp_et('Chat with Naval AI'); ?></button></p>
  <p class="cms-meta"><?php tp_et('VIP members can also generate picks in the app.'); ?></p>
</main>
<?php require TIPSTER_ROOT.'/templates/partials/footer.php'; ?>
