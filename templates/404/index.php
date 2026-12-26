<?php if (!defined('TIPSTER_ROOT')) exit; ?>
<?php require TIPSTER_ROOT.'/templates/partials/header.php'; ?>
<div style="min-height:60vh;display:flex;align-items:center;justify-content:center;text-align:center;padding:60px 20px;position:relative;z-index:2">
  <div>
    <div style="font-family:var(--font-display);font-size:140px;line-height:1;color:rgba(255,255,255,.04);letter-spacing:10px;position:absolute;left:50%;transform:translateX(-50%)">404</div>
    <div style="margin-bottom:16px;position:relative;color:var(--gold)"><?php echo tp_icon('target',56); ?></div>
    <h1 style="font-family:var(--font-display);font-size:48px;letter-spacing:3px;color:var(--white);margin-bottom:12px;position:relative"><?php tp_et('PAGE NOT FOUND'); ?></h1>
    <p style="color:var(--white4);font-size:15px;margin-bottom:32px;position:relative"><?php tp_et('That page doesn\'t exist — the odds were against it.'); ?></p>
    <div style="display:flex;gap:12px;justify-content:center;flex-wrap:wrap;position:relative">
      <a href="<?php echo tp_url(); ?>" class="tp-btn tp-btn-gold tp-btn-lg">← <?php tp_et('Back to Home'); ?></a>
      <a href="<?php echo tp_url('tips'); ?>" class="tp-btn tp-btn-outline tp-btn-lg"><?php tp_et('Today\'s Tips'); ?></a>
    </div>
  </div>
</div>
<?php require TIPSTER_ROOT.'/templates/partials/footer.php'; ?>
