<?php
if (!defined('TIPSTER_ROOT')) exit;
$isVip = TipsterAccess::isVip();
$plans = TipsterAccess::plans();
$slipSize = 10;
$fp = TipsterTips::slips(['access'=>'free','sport'=>'football'], (int)($_GET['fp_slip'] ?? 1), $slipSize);
$bp = TipsterTips::slips(['access'=>'free','sport'=>'basketball'], (int)($_GET['bp_slip'] ?? 1), $slipSize);
[$fpCur, $fpSlip, $fpTotal, $fpLabel] = [$fp['tips'], $fp['page'], $fp['total'], $fp['label']];
$bpCur = $bp['tips'];
$vipPrev=TipsterTips::getAll(['access'=>'vip','today'=>true],2);
$todayCnt=TipsterTips::count(['today'=>true]);
/* Booking code shown beside each heading: from the most recently posted tip on the slip being viewed (free tips only). */
$bookingOf = static function (array $tips): string {
    usort($tips, static fn($a, $b) => $b->id <=> $a->id);
    foreach ($tips as $t) if (trim((string)$t->booking_code) !== '') return trim((string)$t->booking_code);
    return '';
};
$fpCode = $bookingOf($fpCur); $bpCode = $bookingOf($bpCur);
$codeBox = static function (string $code, string $sport): string {
    if ($code === '') return '';
    return '<div class="tp-booking"><span class="tp-booking-lbl">'.tp_h($sport.' booking code').'</span><span class="tp-booking-code">'.tp_h($code).'</span><button type="button" class="tp-copy" data-copy="'.tp_h($code).'">Copy</button></div>';
};
$vipWon = TipsterTips::getAll(['access'=>'vip','result'=>'won','order'=>'kickoff DESC'], 6);
require TIPSTER_ROOT.'/templates/partials/header.php';
?>
<style>
.tp-head-side{display:flex;align-items:center;gap:14px;flex-wrap:wrap}
.tp-booking{display:flex;align-items:center;gap:10px;flex-wrap:wrap;background:rgba(240,180,41,.08);border:1px solid rgba(240,180,41,.45);border-radius:10px;padding:8px 12px}
.tp-booking-lbl{font-size:10px;font-weight:700;letter-spacing:.1em;text-transform:uppercase;color:var(--white4)}
.tp-booking-code{font-family:var(--font-mono);font-size:17px;font-weight:800;letter-spacing:.06em;color:var(--gold);overflow-wrap:anywhere}
.tp-won-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(250px,1fr));gap:14px}
.tp-won{position:relative;overflow:hidden;border-radius:16px;padding:18px;background:linear-gradient(160deg,rgba(240,180,41,.14),rgba(16,185,129,.07) 55%,rgba(255,255,255,.02));border:1px solid rgba(240,180,41,.35)}
.tp-won-top{display:flex;justify-content:space-between;gap:8px;font-size:10px;font-weight:700;letter-spacing:.1em;text-transform:uppercase;color:var(--white4)}
.tp-won-badge{color:#06120c;background:#10b981;border-radius:20px;padding:3px 10px;white-space:nowrap}
.tp-won-match{font-weight:800;color:var(--white);font-size:15px;margin:12px 0 4px;overflow-wrap:anywhere}
.tp-won-meta{font-size:12px;color:var(--white4)}
.tp-won-foot{display:flex;justify-content:space-between;align-items:flex-end;gap:10px;margin-top:14px;padding-top:12px;border-top:1px dashed rgba(240,180,41,.3)}
.tp-won-odds{font-family:var(--font-display);font-size:30px;line-height:1;color:var(--gold)}
.tp-won-cta{text-align:center;margin-top:18px}
</style>
<section class="tp-hero">
  <div class="tp-hero-eyebrow"><div class="tp-live-pulse"></div>Live Analysis — <?php echo date('l, d F Y'); ?></div>
  <h1><?php tp_et('WIN'); ?><br><span class="outline"><?php tp_et('MORE.'); ?></span><br><?php tp_et('BET SMART.'); ?></h1>
  <p class="tp-hero-sub">Expert predictions from professional analysts. Real-time odds, VIP banker tips &amp; confidence ratings across 60+ leagues worldwide.</p>
  <div class="tp-hero-actions">
    <a href="<?php echo tp_url('tips'); ?>" class="tp-btn tp-btn-gold tp-btn-lg"><?php echo tp_icon('zap', 17); ?> <?php tp_et('Today\'s Tips'); ?></a>
    <a href="<?php echo tp_url('pricing'); ?>" class="tp-btn tp-btn-outline tp-btn-lg"><?php tp_et('View VIP Plans'); ?> →</a>
  </div>
</section>
<div class="tp-stats-strip" style="position:relative;z-index:2;margin:0 auto 80px">
  <div class="tp-stat-box"><div class="tp-stat-num grn" id="tp-cnt-wr">—</div><div class="tp-stat-lbl"><?php tp_et('Win Rate'); ?></div><div class="tp-stat-sub"><?php tp_et('30 day avg'); ?></div></div>
  <div class="tp-stat-box"><div class="tp-stat-num gold" id="tp-cnt-tips" data-count="<?php echo $todayCnt; ?>">—</div><div class="tp-stat-lbl"><?php tp_et('Tips Today'); ?></div><div class="tp-stat-sub"><?php echo date('d M Y'); ?></div></div>
  <div class="tp-stat-box"><div class="tp-stat-num elec" id="tp-cnt-sk">—</div><div class="tp-stat-lbl"><?php tp_et('Win Streak'); ?> <?php echo tp_icon('flame', 12); ?></div><div class="tp-stat-sub"><?php tp_et('Consecutive wins'); ?></div></div>
</div>

<!-- FREE FOOTBALL -->
<section class="tp-section">
  <div class="tp-section-header">
    <div class="tp-section-left"><div class="tp-section-label"><?php tp_et('All Selections'); ?></div><div class="tp-section-title"><?php echo tp_icon('football', 30); ?> <?php tp_et('FREE FOOTBALL TIPS'); ?></div></div>
    <div class="tp-head-side"><?php echo $codeBox($fpCode, 'Football'); ?><a href="<?php echo tp_url('tips'); ?>" class="tp-section-link"><?php tp_et('View all'); ?> <span>→</span></a></div>
  </div>
  <?php if(!empty($fpCur)):?>
  <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:12px;background:rgba(240,180,41,.06);border:1px solid rgba(240,180,41,.2);border-radius:12px;padding:14px 20px;margin-bottom:16px">
    <div style="display:flex;align-items:center;gap:10px"><span class="slip-badge">SLIP <?php echo $fpLabel; ?></span><span style="color:var(--white4);font-size:12px"><?php echo count($fpCur); ?> <?php tp_et('games'); ?></span></div>
  </div>
  <table class="tp-table" cellspacing="0">
    <thead class="tp-table-head"><tr><th>#</th><th><?php tp_et('Match'); ?></th><th><?php tp_et('Tip'); ?></th><th style="text-align:center"><?php tp_et('Odds'); ?></th><th><?php tp_et('Kickoff'); ?></th><th><?php tp_et('Result'); ?></th></tr></thead>
    <tbody>
    <?php foreach($fpCur as $i=>$t):$res=$t->result?:'pending'; ?>
    <tr class="<?php tp_e($res); ?>" style="animation-delay:<?php echo $i*70; ?>ms">
      <td><span style="background:rgba(240,180,41,.12);color:var(--gold);border:1px solid rgba(240,180,41,.3);border-radius:6px;padding:3px 8px;font-size:10px;font-weight:700">Tip <?php echo $i+1; ?></span></td>
      <td><div class="match-name"><?php if($t->is_banker):?><span class="badge-banker"><?php echo tp_icon('star', 10); ?> <?php tp_et('BANKER'); ?></span><?php endif;?><?php echo TipsterBadges::img((string)$t->sport, (string)$t->home); tp_e($t->home);?> <span style="color:var(--white5);font-size:11px;margin:0 4px">VS</span> <?php echo TipsterBadges::img((string)$t->sport, (string)$t->away); tp_e($t->away);?></div><?php if($t->league):?><div class="match-league"><?php tp_e($t->league);?></div><?php endif;?></td>
      <td data-label="Tip"><span class="badge-tip"><?php tp_e($t->tip_val);?></span></td>
      <td data-label="Odds" style="text-align:center"><div class="tip-odds"><?php tp_e($t->odds);?></div></td>
      <td data-label="Kickoff"><div class="tip-ko"><div class="date"><?php echo $t->kickoff?htmlspecialchars(date('D d M',strtotime($t->kickoff))):'—';?></div><div class="time"><?php echo $t->kickoff?htmlspecialchars(date('H:i',strtotime($t->kickoff))).' GMT':'';?></div><?php if($res!=='pending'&&$t->home_score!==null):?><div class="score">FT <?php echo $t->home_score.' – '.$t->away_score;?></div><?php endif;?></div></td>
      <td data-label="Result"><?php if($res==='won')echo'<span class="res-won">WON '.tp_icon('check',13).'</span>';elseif($res==='lost')echo'<span class="res-lost">LOST '.tp_icon('x',13).'</span>';elseif($res==='void')echo'<span class="res-void">VOID</span>';else echo'<span class="res-pend">PENDING</span>';?></td>
    </tr>
    <?php endforeach;?>
    <?php foreach($isVip?[]:$vipPrev as $v):?><tr class="locked-row"><td colspan="6" style="width:100%;border:none;padding:14px 18px"><div style="display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap"><span aria-hidden="true" style="filter:blur(5px);color:var(--white4)">??? vs ??? &nbsp; ?.??</span><span class="lock-text"><?php echo tp_icon('lock', 14); ?> <?php tp_et('VIP Exclusive'); ?></span><button type="button" class="lock-cta"><?php tp_et('Unlock VIP'); ?> →</button></div></td></tr><?php endforeach;?>
    </tbody>
  </table>
  <?php echo TipsterTips::pager('fp_slip', $fpSlip, $fpTotal); ?>
  <?php else:?><div class="tp-empty"><div class="icon"><?php echo tp_icon('football', 44); ?></div><p><?php tp_et('No free football tips posted yet.'); ?></p></div><?php endif;?>
</section>

<!-- FREE BASKETBALL -->
<section class="tp-section">
  <div class="tp-section-header"><div class="tp-section-left"><div class="tp-section-label"><?php echo tp_icon('basketball', 12); ?> <?php tp_et('Basketball'); ?></div><div class="tp-section-title"><?php tp_et('FREE BASKETBALL TIPS'); ?></div></div><div class="tp-head-side"><?php echo $codeBox($bpCode, 'Basketball'); ?></div></div>
  <?php if(!empty($bpCur)):?>
  <table class="tp-table" cellspacing="0">
    <thead class="tp-table-head"><tr><th>#</th><th><?php tp_et('Match'); ?></th><th><?php tp_et('Tip'); ?></th><th style="text-align:center"><?php tp_et('Odds'); ?></th><th><?php tp_et('Tip-off'); ?></th><th><?php tp_et('Result'); ?></th></tr></thead>
    <tbody>
    <?php foreach($bpCur as $i=>$t):$res=$t->result?:'pending';?>
    <tr class="<?php tp_e($res);?>" style="animation-delay:<?php echo $i*70;?>ms">
      <td><span style="background:rgba(249,115,22,.12);color:#fb923c;border:1px solid rgba(249,115,22,.3);border-radius:6px;padding:3px 8px;font-size:10px;font-weight:700">Tip <?php echo $i+1;?></span></td>
      <td><div class="match-name"><span style="color:#fb923c"><?php echo tp_icon('basketball', 14); ?></span> <?php echo TipsterBadges::img((string)$t->sport, (string)$t->home); tp_e($t->home);?> <span style="color:var(--white5);font-size:11px;margin:0 4px">VS</span> <?php echo TipsterBadges::img((string)$t->sport, (string)$t->away); tp_e($t->away);?></div><?php if($t->league):?><div class="match-league"><?php tp_e($t->league);?></div><?php endif;?></td>
      <td data-label="Tip"><span class="badge-tip"><?php tp_e($t->tip_val);?></span></td>
      <td data-label="Odds" style="text-align:center"><div class="tip-odds"><?php tp_e($t->odds);?></div></td>
      <td data-label="Tip-off"><div class="tip-ko"><div class="date"><?php echo $t->kickoff?htmlspecialchars(date('D d M',strtotime($t->kickoff))):'—';?></div><div class="time"><?php echo $t->kickoff?htmlspecialchars(date('H:i',strtotime($t->kickoff))).' GMT':'';?></div></div></td>
      <td data-label="Result"><?php if($res==='won')echo'<span class="res-won">WON '.tp_icon('check',13).'</span>';elseif($res==='lost')echo'<span class="res-lost">LOST '.tp_icon('x',13).'</span>';else echo'<span class="res-pend">PENDING</span>';?></td>
    </tr>
    <?php endforeach;?>
    </tbody>
  </table>
  <?php echo TipsterTips::pager('bp_slip', $bp['page'], $bp['total']); ?>
  <?php else:?><div class="tp-empty"><div class="icon"><?php echo tp_icon('basketball', 44); ?></div><p><?php tp_et('No basketball tips yet.'); ?></p></div><?php endif;?>
</section>

<?php if($vipWon):?>
<section class="tp-section">
  <div class="tp-section-header"><div class="tp-section-left"><div class="tp-section-label"><?php echo tp_icon('trophy', 12); ?> <?php tp_et('Proven results'); ?></div><div class="tp-section-title"><?php tp_et('VIP WON'); ?></div></div></div>
  <div class="tp-won-grid">
    <?php foreach($vipWon as $w):?>
    <article class="tp-won">
      <div class="tp-won-top"><span><?php echo tp_icon($w->sport==='basketball'?'basketball':'football', 13); ?> <?php tp_e($w->league ?: ucfirst($w->sport)); ?></span><span class="tp-won-badge">WON <?php echo tp_icon('check', 12); ?></span></div>
      <div class="tp-won-match"><?php echo TipsterBadges::img((string)$w->sport, (string)$w->home); tp_e($w->home); ?> <span class="tp-won-meta">vs</span> <?php echo TipsterBadges::img((string)$w->sport, (string)$w->away); tp_e($w->away); ?></div>
      <div class="tp-won-meta"><?php echo $w->kickoff?htmlspecialchars(date('D d M Y',strtotime($w->kickoff))):''; ?><?php if($w->home_score!==null&&$w->away_score!==null):?> · FT <?php echo (int)$w->home_score.' – '.(int)$w->away_score; ?><?php endif;?></div>
      <div class="tp-won-foot"><span class="badge-tip"><?php tp_e($w->tip_val); ?></span><span class="tp-won-odds"><?php tp_e($w->odds); ?></span></div>
    </article>
    <?php endforeach;?>
  </div>
  <?php if(!$isVip):?><div class="tp-won-cta"><a href="<?php echo tp_url('pricing'); ?>" class="tp-btn tp-btn-gold tp-btn-lg"><?php echo tp_icon('crown', 17); ?> <?php tp_et('Join VIP'); ?></a></div><?php endif;?>
</section>
<?php endif;?>

<?php if(!$isVip):?>
<div class="tp-upsell"><div class="tp-upsell-inner">
  <div class="tp-upsell-text"><h2><?php tp_et('UNLOCK ALL'); ?> <span class="gold"><?php tp_et('VIP TIPS'); ?></span></h2><p>Banker tips with confidence ratings, stake levels &amp; expert VIP predictions.</p></div>
  <div class="tp-plan-chips"><?php foreach($plans as $pl):$sym=TipsterAccess::symbol();?><a class="tp-chip <?php echo !empty($pl['popular'])?'hot':'';?>" href="<?php echo tp_url('pricing');?>"><div class="tp-chip-name"><?php tp_e($pl['name']);?></div><div class="tp-chip-price"><?php tp_e($sym.$pl['price']);?></div><div class="tp-chip-dur"><?php echo $pl['days'];?> <?php echo (int)$pl['days']===1?tp_h('day'):tp_h('days'); ?></div></a><?php endforeach;?></div>
</div></div>
<?php endif;?>
<?php require TIPSTER_ROOT.'/templates/partials/footer.php';?>
