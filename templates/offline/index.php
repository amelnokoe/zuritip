<?php if (!defined('TIPSTER_ROOT')) exit; $tp_page = ['title'=>'Offline','noindex'=>true]; ?>
<?php require TIPSTER_ROOT.'/templates/partials/header.php'; ?>
<main style="min-height:55vh;display:flex;align-items:center;justify-content:center;text-align:center;padding:40px 20px">
  <div class="glass" style="max-width:440px;padding:40px 28px">
    <div style="color:var(--gold);margin-bottom:14px"><?php echo tp_icon('wifi-off', 44); ?></div>
    <h1 style="font-size:26px;margin-bottom:10px"><?php tp_et('You\'re offline'); ?></h1>
    <p style="color:var(--white3);margin-bottom:22px"><?php tp_et('Tips, wallet and account details are only shown while you\'re connected, so nothing private is stored on your device. Reconnect and try again.'); ?></p>
    <a href="#" onclick="location.reload();return false" class="tp-btn tp-btn-gold"><?php echo tp_icon('refresh-cw',16); ?> <?php tp_et('Try again'); ?></a>
  </div>
</main>
<?php require TIPSTER_ROOT.'/templates/partials/footer.php'; ?>
