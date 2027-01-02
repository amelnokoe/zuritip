<?php
if (!defined('TIPSTER_ROOT')) exit;
$user = TipsterAuth::currentUser();
if (!$user) { tp_redirect(tp_url('auth?tab=login&next='.urlencode(tp_url('naval-banger')))); return; }
header('Cache-Control: no-store');
$uid = (int)$user->id;
$canView = TipsterBanger::canView();
$isVip = TipsterAccess::isVip();
$mine = TipsterBanger::active($uid);
$why = TipsterBanger::canJoin($uid);
$wallet = TipsterAccess::wallet($uid);
$list = TipsterBanger::recent($canView ? 12 : 3);
if (!$canView) $list = array_values(array_filter($list, static fn($b) => $b->state === 'pending'));
$left = TipsterBanger::slots() ? max(0, TipsterBanger::slots() - TipsterBanger::taken()) : null;
require TIPSTER_ROOT.'/templates/partials/header.php';
require TIPSTER_ROOT.'/templates/partials/banger_style.php';
?>
<section class="tp-section" style="padding-top:28px;max-width:760px">
  <div class="bng-box" style="width:100%;margin:0 0 18px"><div class="bng-in" style="text-align:center">
    <span class="bng-tag"><?php tp_et('VIP only'); ?></span>
    <h1 class="bng-title">🔥 <?php tp_et('Naval Banger'); ?></h1>
    <p class="bng-text"><?php tp_et('High-value predictions, a step above VIP.'); ?></p>
    <div id="tp-price-msg" class="tp-alert" style="display:none;margin-top:12px"></div>
    <?php if ($mine): ?>
      <p class="bng-text" style="margin-top:10px;font-weight:800;color:#fff"><?php tp_et('You are in until'); ?> <?php tp_e(date('D d M Y, H:i', strtotime((string)TipsterBanger::expiry($uid)))); ?> GMT</p>
    <?php elseif (!$isVip): ?>
      <p class="bng-text" style="margin-top:10px"><?php tp_et('Only VIP members can join.'); ?></p>
      <a class="bng-btn" href="<?php echo tp_url('pricing'); ?>"><?php tp_et('Get VIP first'); ?></a>
    <?php endif; ?>
    <?php if ($isVip && $why === ''): ?>
      <p class="bng-text" style="margin-top:12px"><strong style="color:#fff;font-size:20px"><?php tp_e(TipsterBanger::money()); ?></strong> / <?php tp_et('one week'); ?><?php if ($left !== null && !$mine) echo ' · '.(int)$left.' '.tp_h(tp_t('places left')); ?></p>
      <?php if ($wallet >= TipsterBanger::price()): ?>
        <button type="button" class="bng-btn tp-subscribe" data-plan="banger" data-price="<?php tp_e(TipsterBanger::price()); ?>" data-name="Naval Banger"><?php tp_et($mine ? 'Add another week' : 'Join Naval Banger'); ?></button>
      <?php else: ?>
        <a class="bng-btn" href="<?php echo tp_url('topup'); ?>"><?php tp_et($mine ? 'Top up to add a week' : 'Top up to join'); ?></a>
        <p class="bng-text" style="margin-top:8px;font-size:12px"><?php tp_et('Your wallet'); ?>: <?php tp_e(TipsterAccess::symbol().number_format($wallet, 2)); ?></p>
      <?php endif; ?>
    <?php elseif ($isVip && !$mine): ?>
      <p class="bng-text" style="margin-top:10px"><?php tp_e($why); ?></p>
    <?php endif; ?>
  </div></div>

  <?php foreach ($list as $b): ?>
  <div class="bng-box" style="width:100%;margin:0 0 16px"><div class="bng-in">
    <div class="bng-head">
      <div><span class="bng-tag">Banger <?php echo $b->state === 'pending' ? '' : '· '.tp_h(strtoupper($b->state)); ?></span>
        <p class="bng-text" style="margin-top:8px"><?php tp_e(date('D d M, H:i', strtotime($b->published_at))); ?> GMT · <?php echo count($b->games); ?> <?php tp_et(count($b->games) === 1 ? 'game' : 'games'); ?></p></div>
      <div class="bng-odds"><?php tp_e($b->odds); ?><small><?php tp_et('total odds'); ?></small></div>
    </div>
    <?php if (!$canView): ?>
      <div class="bng-game" style="justify-content:center;color:#a596b5"><?php echo tp_icon('lock', 18); ?> <?php tp_et('Matches and booking code are for Banger members.'); ?></div>
    <?php else: ?>
      <?php if ($b->note !== ''): ?><p class="bng-text" style="margin-bottom:10px"><?php tp_e($b->note); ?></p><?php endif; ?>
      <?php if ($b->booking_code !== ''): ?><button type="button" class="bng-code" data-tap-copy="<?php tp_e($b->booking_code); ?>" title="Tap to copy" style="margin-bottom:12px"><?php tp_e($b->booking_code); ?></button><?php endif; ?>
      <?php foreach ($b->games as $i => $g): ?>
      <div class="bng-game">
        <span class="bng-num"><?php echo $i + 1; ?></span>
        <div class="bng-match"><?php tp_e($g['home']); ?> <span style="color:#a596b5;font-size:11px">VS</span> <?php tp_e($g['away']); ?>
          <small><?php if ($g['league'] !== '') echo tp_h($g['league']).' · '; tp_e(date('D d M, H:i', strtotime($g['kickoff']))); ?> GMT</small>
          <span class="bng-pick"><?php tp_e($g['tip']); ?></span></div>
        <div class="bng-side"><?php echo number_format($g['odds'], 2); ?><span class="bng-res <?php tp_e($g['result']); ?>"><?php tp_e(strtoupper($g['result'])); ?></span></div>
      </div>
      <?php endforeach; ?>
    <?php endif; ?>
  </div></div>
  <?php endforeach; ?>
  <?php if (!$list && $canView): ?><div class="tp-empty"><p><?php tp_et('No Banger posted yet. Check back soon.'); ?></p></div><?php endif; ?>
</section>
<?php require TIPSTER_ROOT.'/templates/partials/footer.php'; ?>
