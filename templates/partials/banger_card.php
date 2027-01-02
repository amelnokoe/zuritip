<?php if (!defined('TIPSTER_ROOT')) exit;
/* A fresh Banger win for everyone, and the way in for VIP members. */
try {
    $bWin = TipsterBanger::freshWin();
    $bOffer = TipsterBanger::active() || (TipsterAccess::isVip() && TipsterBanger::enabled());
} catch (\Throwable $e) { error_log('[banger] '.$e->getMessage()); return; }
if (!$bWin && !$bOffer) return;
require TIPSTER_ROOT.'/templates/partials/banger_style.php';
?>
<?php if ($bWin): ?>
<style>.ns-win[hidden]{display:none}.ns-confetti{position:fixed;inset:0;width:100%;height:100%;pointer-events:none;z-index:1000}</style>
<aside class="ns-win bng-box" data-win="banger-<?php echo (int)$bWin->id; ?>" aria-label="<?php tp_et('Naval Banger win'); ?>"><div class="bng-in" style="text-align:center">
  <button type="button" class="ns-win-x" aria-label="<?php tp_et('Close'); ?>" style="position:absolute;top:10px;right:12px;width:30px;height:30px;border-radius:50%;border:1px solid rgba(255,255,255,.18);background:rgba(255,255,255,.06);color:#fff;font-size:18px;cursor:pointer">&times;</button>
  <span class="bng-tag"><?php tp_et('Naval Banger'); ?></span>
  <div class="bng-title">🔥 <?php tp_et('Banger landed!'); ?></div>
  <div class="bng-odds"><?php tp_e($bWin->odds); ?><small><?php tp_et('total odds'); ?></small></div>
  <p class="bng-text" style="margin-top:10px"><?php echo count($bWin->games).' '.tp_h(tp_t(count($bWin->games) === 1 ? 'game' : 'games')).' · WON · '.tp_h(date('D j M', strtotime($bWin->won_at))); ?></p>
  <?php if (TipsterBanger::active()): ?><p class="bng-text" style="margin-top:6px;color:#fff;font-weight:700"><?php tp_et('Congratulations!'); ?></p>
  <?php else: ?><a class="bng-btn" href="<?php echo tp_url(TipsterAccess::isVip() ? 'naval-banger' : 'pricing'); ?>"><?php tp_et(TipsterAccess::isVip() ? 'Join Naval Banger' : 'Join VIP'); ?></a><?php endif; ?>
</div></aside>
<?php if (empty($GLOBALS['ns_win_js'])): $GLOBALS['ns_win_js'] = true; ?><script src="<?php echo tp_asset('public/js/win.js'); ?>" defer></script><?php endif; ?>
<?php endif; ?>
<?php if ($bOffer): $bMine = TipsterBanger::active(); ?>
<aside class="bng-box" aria-label="Naval Banger"><div class="bng-in" style="display:flex;align-items:center;justify-content:space-between;gap:14px;flex-wrap:wrap">
  <div style="flex:1;min-width:200px"><span class="bng-tag"><?php tp_et($bMine ? 'You are in' : 'VIP only'); ?></span>
    <div class="bng-title" style="font-size:26px;margin:8px 0 2px">🔥 <?php tp_et('Naval Banger'); ?></div>
    <p class="bng-text"><?php if ($bMine) tp_et('Your high-value slips are waiting.'); else echo tp_h(tp_t('A step above VIP.')).' '.tp_h(TipsterBanger::money()).' / '.tp_h(tp_t('one week')); ?></p></div>
  <a class="bng-btn" style="margin-top:0" href="<?php echo tp_url('naval-banger'); ?>"><?php tp_et($bMine ? 'Open Bangers' : 'See Banger'); ?> →</a>
</div></aside>
<?php endif; ?>
