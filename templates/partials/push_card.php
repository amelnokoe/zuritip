<?php if (!defined('TIPSTER_ROOT')) exit;
/* Lets a VIP member switch browser notifications on for this device. $pushCard = true floats it as a dismissible reminder. */
if (!TipsterAuth::currentUser() || !TipsterPush::enabled()) return;
$vipCard = TipsterAccess::isVip();
if (!$vipCard && !TipsterPush::freeWins()) return;
TipsterPush::migrate();
if (TipsterPush::publicKey() === '') return;   // the server could not make its signing key
$float = !empty($pushCard);
$pushCard = false;
?>
<style>.ns-push[hidden],.ns-push [hidden]{display:none!important}</style>
<div class="ns-push<?php echo $float ? ' ns-push-float' : ''; ?>" hidden data-key="<?php tp_e(TipsterPush::publicKey()); ?>" data-offer="<?php tp_et($vipCard ? 'Get an alert on this device when a new VIP prediction is posted and when VIP wins.' : 'Get an alert on this device when a VIP slip wins.'); ?>" data-url="<?php tp_e(tp_url('api/account/push')); ?>"
  style="<?php echo $float ? 'position:fixed;left:12px;right:12px;top:72px;max-width:420px;margin:0 auto;z-index:900;' : 'margin-bottom:16px;'; ?>background:#0f1424;border:1px solid rgba(245,166,35,.4);border-radius:12px;padding:14px">
  <div style="font-weight:700;margin-bottom:4px"><?php echo tp_icon('crown', 14); ?> <?php tp_et($vipCard ? 'Never miss a VIP prediction' : 'Know when VIP wins'); ?></div>
  <div class="ns-push-text" role="status" style="font-size:13px;margin-bottom:10px"></div>
  <button type="button" class="tp-btn tp-btn-gold ns-push-on" hidden><?php tp_et('Turn on notifications'); ?></button>
  <button type="button" class="tp-btn tp-btn-outline ns-push-off" hidden><?php tp_et('Turn off'); ?></button>
  <?php if ($float): ?><button type="button" class="tp-btn tp-btn-outline ns-push-later"><?php tp_et('Later'); ?></button><?php endif; ?>
</div>
<script src="<?php echo tp_asset('public/js/push.js'); ?>" defer></script>
