<?php
if (!defined('TIPSTER_ROOT')) exit;
$isVip  = TipsterAccess::isVip();
$sport  = tp_get('sport','all');
$filter = ['access'=>'free'];
if ($sport !== 'all') $filter['sport'] = $sport;
$list = TipsterTips::slips($filter, (int)($_GET['slip'] ?? 1));
[$current, $page, $total, $label] = [$list['tips'], $list['page'], $list['total'], $list['label']];
require TIPSTER_ROOT.'/templates/partials/header.php';
?>
<section class="tp-section" style="padding-top:40px">
  <div class="tp-section-header">
    <div class="tp-section-left">
      <div class="tp-section-label"><?php tp_et('Free Tips'); ?></div>
      <div class="tp-section-title"><?php tp_et('ALL TIPS'); ?></div>
    </div>
    <div style="display:flex;gap:8px;flex-wrap:wrap">
      <?php foreach(['all'=>'All Sports','football'=>'Football','basketball'=>'Basketball'] as $k=>$v): ?>
      <a href="<?php echo tp_url('tips'.($k!=='all'?'?sport='.$k:'')); ?>"
         class="tp-filter" style="font-size:12px;font-weight:700;padding:7px 16px;border-radius:999px;
                background:<?php echo $sport===$k?'var(--gold)':'rgba(255,255,255,.05)'; ?>;
                color:<?php echo $sport===$k?'var(--ink)':'var(--white4)'; ?>;
                border:1px solid <?php echo $sport===$k?'var(--gold)':'var(--border)'; ?>;
                text-decoration:none"><?php if($k!=='all') echo tp_icon($k,14).' '; echo $v;?></a>
      <?php endforeach; ?>
    </div>
  </div>

  <?php if (!empty($current)):
    $sb=''; foreach($current as $t){if($t->booking_code){$sb=$t->booking_code;break;}} ?>
  <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:12px;background:rgba(240,180,41,.06);border:1px solid rgba(240,180,41,.2);border-radius:12px;padding:14px 20px;margin-bottom:16px">
    <div style="display:flex;align-items:center;gap:10px"><span class="slip-badge">SLIP <?php echo $label; ?></span><span style="color:var(--white4);font-size:12px"><?php echo count($current); ?> <?php tp_et('games'); ?></span></div>
    <?php if($sb): ?><span style="background:rgba(240,180,41,.1);border:1px solid rgba(240,180,41,.3);border-radius:7px;padding:5px 12px;font-size:13px;font-weight:700;color:var(--gold);font-family:monospace"><?php tp_e($sb); ?></span><?php endif; ?>
  </div>

  <table class="tp-table" cellspacing="0">
    <thead class="tp-table-head"><tr><th>#</th><th><?php tp_et('Match'); ?></th><th><?php tp_et('Tip'); ?></th><th style="text-align:center"><?php tp_et('Odds'); ?></th><th><?php tp_et('Conf'); ?></th><th><?php tp_et('Stake'); ?></th><th><?php tp_et('Kickoff'); ?></th><th><?php tp_et('Result'); ?></th></tr></thead>
    <tbody>
    <?php foreach ($current as $i => $t): $res=$t->result?:'pending'; ?>
    <tr class="<?php tp_e($res); ?>" style="animation-delay:<?php echo $i*60; ?>ms">
      <td><span style="background:rgba(240,180,41,.12);color:var(--gold);border:1px solid rgba(240,180,41,.3);border-radius:6px;padding:3px 8px;font-size:10px;font-weight:700">Tip <?php echo $i+1; ?></span></td>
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
      <td data-label="Conf">
        <?php if ($t->confidence): $pct = $t->confidence.'%'; ?>
        <div class="conf-ring" style="--pct:<?php echo $pct; ?>"><span><?php echo $t->confidence; ?></span></div>
        <?php else: ?><span style="color:var(--white5);font-size:12px">—</span><?php endif; ?>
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
  <?php else: ?>
  <div class="tp-empty"><div class="icon"><?php echo tp_icon('bar-chart-3', 44); ?></div><p><?php tp_et('No free tips posted yet — check back soon!'); ?></p></div>
  <?php endif; ?>
</section>
<?php require TIPSTER_ROOT.'/templates/partials/footer.php'; ?>
