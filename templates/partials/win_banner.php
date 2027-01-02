<?php if (!defined('TIPSTER_ROOT')) exit;
/* Latest VIP win or winning run, with confetti once per page load. Active VIP members see no sales line. */
try { $run = TipsterWins::banner(); } catch (\Throwable $e) { $run = null; }
if (!$run) return;
$n = count($run);
$show = array_slice($run, 0, 3);
$older = array_slice($run, 3);
$tier = $n >= 5 ? 'Legendary run' : ($n === 4 ? 'Unstoppable' : ($n === 3 ? 'On fire' : ($n === 2 ? 'Back to back' : '')));
$isVipViewer = TipsterAccess::isVip();
?>
<style>
.ns-win-wrap{padding:18px 12px 0}
.ns-win{position:relative;max-width:640px;margin:0 auto;padding:22px 18px 20px;text-align:center;border-radius:22px;color:#eef2fa;overflow:hidden;
  background:radial-gradient(120% 90% at 50% 0%,rgba(240,180,41,.19),transparent 60%),linear-gradient(180deg,#17140b,#0a0f17);
  border:1px solid rgba(240,180,41,.55);box-shadow:0 0 0 4px rgba(240,180,41,.045),0 14px 38px rgba(240,180,41,.10)}
.ns-win[hidden]{display:none}
.ns-win::before{content:"";position:absolute;top:0;bottom:0;width:40%;left:-60%;background:linear-gradient(100deg,transparent,rgba(255,255,255,.06),transparent);animation:ns-shine 4.5s ease-in-out infinite;pointer-events:none}
@keyframes ns-shine{0%,55%{left:-60%}100%{left:130%}}
.ns-win-tag{display:inline-flex;align-items:center;gap:6px;font-size:10px;font-weight:800;letter-spacing:.22em;text-transform:uppercase;color:#f0b429;border:1px solid rgba(240,180,41,.45);border-radius:30px;padding:5px 14px}
.ns-win h2{margin:12px 0 16px;font-family:var(--font-display);font-size:clamp(30px,8vw,48px);line-height:1;text-transform:uppercase;letter-spacing:.01em;
  background:linear-gradient(180deg,#ffedb8,#f0b429 60%,#dc9d1c);-webkit-background-clip:text;background-clip:text;color:transparent}
.ns-meter{display:flex;justify-content:center;flex-wrap:wrap;gap:6px;margin:-6px 0 16px}
.ns-meter i{width:24px;height:24px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-style:normal;font-size:13px;font-weight:900;color:#17140b;background:linear-gradient(180deg,#f8c955,#eaa522);animation:ns-pop .45s cubic-bezier(.2,1.6,.4,1) both}
.ns-meter i:last-child{box-shadow:0 0 0 3px rgba(240,180,41,.3)}
@keyframes ns-pop{from{transform:scale(.6)}to{transform:scale(1)}}
.ns-older-title{margin:14px 0 8px;font-size:10px;font-weight:800;letter-spacing:.2em;text-transform:uppercase;color:#b9c2d4}
.ns-older{display:flex;flex-wrap:wrap;justify-content:center;gap:6px}
.ns-older span{border:1px solid rgba(240,180,41,.4);border-radius:30px;padding:5px 11px;font-family:var(--font-mono);font-size:11px;font-weight:700;white-space:nowrap}
.ns-older b{color:#f0b429}.ns-older em{font-style:normal;color:#34d399;margin-left:6px}
.ns-tickets{display:flex;flex-wrap:wrap;justify-content:center;gap:10px}
.ns-ticket{position:relative;flex:1 1 0;min-width:0;max-width:240px;border-radius:14px;background:linear-gradient(180deg,#fff9ea,#ffefc2);color:#17140b;padding:12px 10px 10px}
.ns-ticket-code{font-family:var(--font-mono);font-weight:800;font-size:15px;letter-spacing:.14em}
.ns-ticket-odds{font-family:var(--font-display);font-size:38px;line-height:1.05;margin-top:4px}
.ns-ticket-odds small{display:block;font-family:var(--font-body,inherit);font-size:9px;font-weight:800;letter-spacing:.24em;text-transform:uppercase;opacity:.6}
.ns-ticket-tear{position:relative;margin:10px -10px 8px;border-top:2px dashed rgba(23,20,11,.28)}
.ns-ticket-tear::before,.ns-ticket-tear::after{content:"";position:absolute;top:-9px;width:16px;height:16px;border-radius:50%;background:#12110d}
.ns-ticket-tear::before{left:-8px}.ns-ticket-tear::after{right:-8px}
.ns-ticket-won{display:inline-block;background:#0f9f6e;color:#fff;font-size:10px;font-weight:800;letter-spacing:.2em;border-radius:20px;padding:3px 12px}
.ns-ticket-meta{font-size:11px;font-weight:600;opacity:.7;margin-top:6px}
.ns-win-line{margin:16px 0 0;font-size:13px;color:#b9c2d4}
.ns-win-cta{display:inline-flex;align-items:center;justify-content:center;gap:8px;margin-top:12px;width:100%;max-width:320px;padding:14px 20px;border-radius:12px;background:linear-gradient(180deg,#f8c955,#eaa522);color:#17140b;font-weight:800;font-size:15px;letter-spacing:.06em;text-transform:uppercase;text-decoration:none;box-shadow:0 6px 18px rgba(240,165,21,.22)}
.ns-win-cta:hover{filter:brightness(1.07);color:#17140b}
.ns-win-x{position:absolute;top:10px;right:12px;width:30px;height:30px;border-radius:50%;border:1px solid rgba(255,255,255,.14);background:rgba(255,255,255,.05);color:inherit;font-size:18px;line-height:1;cursor:pointer;z-index:2}
.ns-confetti{position:fixed;inset:0;width:100%;height:100%;pointer-events:none;z-index:1000}
@media (max-width:480px){
  .ns-win{padding:18px 12px 16px}.ns-win-tag{letter-spacing:.14em}.ns-win h2{font-size:28px;margin:10px 0 12px}
  .ns-tickets{gap:6px}.ns-ticket-code{font-size:12px;letter-spacing:.06em}.ns-ticket-odds{font-size:27px}.ns-ticket-odds small{letter-spacing:.1em}
  .ns-ticket-meta{font-size:10px}.ns-win-line{margin-top:12px}
}
@media (prefers-reduced-motion:reduce){.ns-win::before{display:none}.ns-meter i{animation:none}}
</style>
<div class="ns-win-wrap"><aside class="ns-win" data-win="<?php tp_e($run[0]['key']); ?>" aria-label="<?php tp_et('VIP win'); ?>">
  <button type="button" class="ns-win-x" aria-label="<?php tp_et('Close'); ?>">&times;</button>
  <span class="ns-win-tag"><?php echo tp_icon('crown', 12); ?> <?php echo $tier ? 'VIP · '.tp_h(tp_t($tier)) : tp_h(tp_t('VIP result')); ?></span>
  <h2><?php echo $n > 1 ? tp_h("$n wins in a row").' 🔥' : tp_h(tp_t('VIP slip won!')); ?></h2>
  <?php if ($n > 1): ?><div class="ns-meter" role="img" aria-label="<?php echo (int)$n; ?> wins in a row"><?php for ($i = 0; $i < min($n, 10); $i++): ?><i style="animation-delay:<?php echo $i * 120; ?>ms">✓</i><?php endfor; ?></div><?php endif; ?>
  <div class="ns-tickets">
  <?php foreach ($show as $s): ?>
    <div class="ns-ticket">
      <div class="ns-ticket-code"><?php tp_e($s['code'][0] === '#' ? 'VIP SLIP' : $s['code']); ?></div>
      <div class="ns-ticket-odds"><?php tp_e($s['odds']); ?><small><?php tp_et('total odds'); ?></small></div>
      <div class="ns-ticket-tear"></div>
      <span class="ns-ticket-won">WON</span>
      <div class="ns-ticket-meta"><?php echo (int)$s['games'].($s['games'] === 1 ? ' game' : ' games'); ?><?php if ($s['won_at']): ?><br><?php tp_e(gmdate('D j M, H:i', strtotime($s['won_at'])).' GMT'); ?><?php endif; ?></div>
    </div>
  <?php endforeach; ?>
  </div>
  <?php if ($older): ?>
    <div class="ns-older-title"><?php tp_et('Also won in this run'); ?></div>
    <div class="ns-older"><?php foreach ($older as $s): ?><span><?php tp_e($s['code'][0] === '#' ? 'VIP SLIP' : $s['code']); ?> <b><?php tp_e($s['odds']); ?></b><em>✓</em></span><?php endforeach; ?></div>
  <?php endif; ?>
  <?php if ($isVipViewer): ?>
    <p class="ns-win-line"><?php tp_et('Congratulations, VIP!'); ?></p>
  <?php else: ?>
    <p class="ns-win-line"><?php tp_et('VIP members had this one. Don\'t miss the next.'); ?></p>
    <a class="ns-win-cta" href="<?php echo tp_url('pricing'); ?>"><?php echo tp_icon('crown', 17); ?> <?php tp_et('Join VIP'); ?></a>
  <?php endif; ?>
</aside></div>
<?php $GLOBALS['ns_win_js'] = true; ?>
<script src="<?php echo tp_asset('public/js/win.js'); ?>" defer></script>
