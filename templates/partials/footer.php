<?php if (!defined('TIPSTER_ROOT')) exit; ?>
<footer class="tp-footer">
  <div class="tp-footer-brand">
    <div class="dot"></div>
    <?php tp_e(TipsterDB::getSetting('site_name','Naval Stakes')); ?>
  </div>
  <div class="tp-footer-copy">
    © <?php echo date('Y'); ?> <?php tp_e(TipsterDB::getSetting('site_name','Naval Stakes')); ?>
    &nbsp;·&nbsp; <span class="zy-brand"><?php tp_e(tp_brand()); ?></span>
  </div>
  <div class="tp-footer-links">
    <?php foreach (TipsterCms::menu('footer') as $_m): ?><a href="<?php echo tp_url($_m->slug); ?>"><?php tp_e($_m->title); ?></a><?php endforeach; ?>
    <?php if (TipsterCms::hasPosts()): ?><a href="<?php echo tp_url('blog'); ?>"><?php tp_et('Blog'); ?></a><?php endif; ?>
  </div>
  <?php echo TipsterI18n::switcher(); ?>
</footer>

<nav class="tp-tabbar" aria-label="Quick navigation">
  <a href="<?php echo tp_url(); ?>" class="<?php echo TipsterApp::requestPath()==='/' ? 'active':''; ?>"><?php echo tp_icon('home',20); ?><?php tp_et('Home'); ?></a>
  <a href="<?php echo tp_url('tips'); ?>" class="<?php echo tp_is_active('/tips'); ?>"><?php echo tp_icon('circle-dot',20); ?><?php tp_et('Tips'); ?></a>
  <a href="<?php echo tp_url('vip-tips'); ?>" class="<?php echo tp_is_active('/vip-tips'); ?>"><?php echo tp_icon('star',20); ?>VIP</a>
  <a href="<?php echo tp_url('pricing'); ?>" class="<?php echo tp_is_active('/pricing'); ?>"><?php echo tp_icon('gem',20); ?><?php tp_et('Plans'); ?></a>
  <a href="<?php echo tp_url(TipsterAuth::isLoggedIn() ? 'account' : 'auth?tab=login'); ?>" class="<?php echo tp_is_active('/account'); ?>"><?php echo tp_icon('user',20); ?><?php tp_et('Account'); ?></a>
</nav>

<script>
window.TP = {
  csrf:     <?php echo json_encode(TipsterCSRF::token()); ?>,
  base:     <?php echo json_encode(TIPSTER_BASE ?: ''); ?>,
  apiBase:  <?php echo json_encode(tp_url('api')); ?>,
  authUrl:  <?php echo json_encode(tp_url('auth')); ?>,
  topupUrl: <?php echo json_encode(tp_url('topup')); ?>,
  isLogged: <?php echo TipsterAuth::isLoggedIn() ? 'true' : 'false'; ?>,
  isVip:    <?php echo TipsterAccess::isVip() ? 'true' : 'false'; ?>,
  symbol:   <?php echo json_encode(TipsterAccess::symbol()); ?>,
  winRate:  <?php echo json_encode(TipsterDB::getSetting('win_rate',78)); ?>,
  streak:   <?php echo json_encode(TipsterDB::getSetting('hot_streak',7)); ?>,
  sw:       <?php echo json_encode(tp_url('sw.js')); ?>
};
</script>
<script src="<?php echo tp_asset('public/js/tipster.js'); ?>"></script>
<script src="<?php echo tp_asset('public/js/pwa.js'); ?>" defer></script>
<?php require TIPSTER_ROOT.'/templates/partials/chat.php'; ?>
<?php echo TipsterHooks::capture('footer'); ?>
</body>
</html>
