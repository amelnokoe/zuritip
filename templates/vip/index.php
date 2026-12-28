<?php
if (!defined('TIPSTER_ROOT')) exit;
$isVip = TipsterAccess::isVip();
$user  = TipsterAuth::currentUser();
if (!$user) { tp_redirect(tp_url('auth?tab=login&next='.urlencode(tp_url('vip-tips')))); return; }
$list = TipsterTips::slips(['access'=>'vip'], (int)($_GET['slip'] ?? 1));
[$current, $page, $total, $label] = [$list['tips'], $list['page'], $list['total'], $list['label']];
require TIPSTER_ROOT.'/templates/partials/header.php';
?>
<section class="tp-section" style="padding-top:40px">
  <div class="tp-section-header">
    <div class="tp-section-left">
      <div class="tp-section-label"><?php echo tp_icon('star', 12); ?> <?php tp_et('Premium Access'); ?></div>
      <div class="tp-section-title" style="color:var(--gold)"><?php tp_et('VIP TIPS'); ?></div>
    </div>
    <?php if ($isVip): ?>
    <div style="background:var(--golddim);border:1px solid var(--goldline);border-radius:10px;padding:10px 18px;font-size:13px;font-weight:700;color:var(--gold)">
      <?php echo tp_icon('badge-check', 14); ?> VIP Active — Expires: <?php echo htmlspecialchars(date('d M Y',strtotime(TipsterAccess::getExpiry()??'now'))); ?>
    </div>
    <?php endif; ?>
  </div>

  <?php if (!$isVip): ?>
  <!-- UPSELL WALL -->
  <div style="text-align:center;padding:80px 20px;background:var(--ink2);border:1px solid var(--goldline);border-radius:var(--r2);margin-bottom:40px;position:relative;overflow:hidden">
    <div style="position:absolute;inset:0;background:radial-gradient(ellipse at 50% 0%,rgba(245,166,35,.08),transparent 60%)"></div>
    <div style="position:relative;z-index:2">
      <div style="color:var(--gold);margin-bottom:20px"><?php echo tp_icon('lock', 56); ?></div>
      <h2 style="font-family:var(--font-display);font-size:42px;letter-spacing:2px;color:var(--white);margin-bottom:12px"><?php tp_et('VIP TIPS ARE LOCKED'); ?></h2>
      <p style="color:var(--white4);font-size:15px;max-width:480px;margin:0 auto 32px;line-height:1.7"><?php tp_et('Unlock banker tips, confidence ratings, stake levels and expert VIP predictions for today.'); ?></p>
      <a href="<?php echo tp_url('pricing'); ?>" class="tp-btn tp-btn-gold tp-btn-lg"><?php echo tp_icon('zap', 17); ?> <?php tp_et('Unlock VIP Access'); ?> →</a>
      <p style="color:var(--white5);font-size:12px;margin-top:16px"><?php tp_et('No wallet?'); ?> <a href="<?php echo tp_url('topup'); ?>" style="color:var(--gold)"><?php tp_et('Top up here'); ?> →</a></p>
    </div>
  </div>
  <?php endif; ?>

  <?php if ($isVip && !empty($current)):
    $sb=''; foreach($current as $t){if($t->booking_code){$sb=$t->booking_code;break;}} ?>
  <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:12px;background:rgba(245,166,35,.07);border:1px solid var(--goldline);border-radius:12px;padding:14px 20px;margin-bottom:16px">
    <div style="display:flex;align-items:center;gap:10px">
      <span class="slip-badge"><?php echo tp_icon('star', 11); ?> VIP SLIP <?php echo $label; ?></span>
      <span style="color:var(--white4);font-size:12px"><?php echo count($current); ?> <?php tp_et('games'); ?></span>
    </div>
    <?php if($sb): ?><span style="background:rgba(245,166,35,.1);border:1px solid var(--goldline);border-radius:7px;padding:5px 12px;font-size:13px;font-weight:700;color:var(--gold);font-family:monospace"><?php tp_e($sb); ?></span><?php endif; ?>
  </div>
  <table class="tp-table" cellspacing="0">
    <thead class="tp-table-head"><tr><th>#</th><th><?php tp_et('Match'); ?></th><th><?php tp_et('Tip'); ?></th><th style="text-align:center"><?php tp_et('Odds'); ?></th><th><?php tp_et('Confidence'); ?></th><th><?php tp_et('Stake'); ?></th><th><?php tp_et('Kickoff'); ?></th><th><?php tp_et('Result'); ?></th></tr></thead>
    <tbody>
    <?php foreach ($current as $i => $t): $res=$t->result?:'pending'; ?>
    <tr class="<?php tp_e($res); ?>" style="animation-delay:<?php echo $i*60; ?>ms">
      <td><span style="background:var(--golddim);color:var(--gold);border:1px solid var(--goldline);border-radius:6px;padding:3px 8px;font-size:10px;font-weight:700">VIP <?php echo $i+1; ?></span></td>
      <td>
        <div class="match-name">
          <?php if($t->is_banker): ?><span class="badge-banker"><?php echo tp_icon('star', 10); ?> <?php tp_et('BANKER'); ?></span><?php endif; ?>
          <?php echo $t->sport==='basketball'?'<span style="color:#fb923c">'.tp_icon('basketball',14).'</span> ':''; ?>
          <?php echo TipsterBadges::img((string)$t->sport, (string)$t->home); tp_e($t->home); ?> <span style="color:var(--white5);font-size:11px;margin:0 4px">VS</span> <?php echo TipsterBadges::img((string)$t->sport, (string)$t->away); tp_e($t->away); ?> <a href="<?php tp_e(TipsterShare::tipUrl((int)$t->id)); ?>" title="Share this tip" aria-label="Share this tip" style="text-decoration:none;font-size:12px;margin-left:6px"><?php echo tp_icon('external-link', 14); ?></a>
        </div>
        <?php if($t->league): ?><div class="match-league"><?php tp_e($t->league); ?></div><?php endif; ?>
      </td>
      <td data-label="Tip"><span class="badge-tip"><?php tp_e($t->tip_val); ?></span></td>
      <td data-label="Odds" style="text-align:center"><div class="tip-odds"><?php tp_e($t->odds); ?></div></td>
      <td data-label="Confidence">
        <?php if ($t->confidence): ?>
        <div class="conf-ring" style="--pct:<?php echo $t->confidence; ?>%"><span><?php echo $t->confidence; ?></span></div>
        <?php else: ?><span style="color:var(--white5)">—</span><?php endif; ?>
      </td>
      <td data-label="Stake"><span class="stake <?php tp_e($t->stake?:'medium'); ?>"><?php tp_e(strtoupper($t->stake?:'MED')); ?></span></td>
      <td data-label="Kickoff">
        <div class="tip-ko">
          <div class="date"><?php echo $t->kickoff?htmlspecialchars(date('D d M',strtotime($t->kickoff))):'—'; ?></div>
          <div class="time"><?php echo $t->kickoff?htmlspecialchars(date('H:i',strtotime($t->kickoff))).' GMT':''; ?></div>
          <?php if($res!=='pending'&&$t->home_score!==null): ?><div class="score">FT <?php echo $t->home_score.' – '.$t->away_score; ?></div><?php endif; ?>
        </div>
      </td>
      <td data-label="Result"><?php if($res==='won')echo'<span class="res-won">WON '.tp_icon('check',13).'</span>';elseif($res==='lost')echo'<span class="res-lost">LOST '.tp_icon('x',13).'</span>';elseif($res==='void')echo'<span class="res-void">VOID</span>';else echo'<span class="res-pend">PENDING</span>'; ?></td>
    </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php echo TipsterTips::pager('slip', $page, $total); ?>
  <?php elseif($isVip): ?>
  <div class="tp-empty"><div class="icon"><?php echo tp_icon('star', 44); ?></div><p><?php tp_et('No VIP tips posted yet — check back soon!'); ?></p></div>
  <?php endif; ?>
</section>
<?php require TIPSTER_ROOT.'/templates/partials/footer.php'; ?>
