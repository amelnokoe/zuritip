<?php if (!defined('TIPSTER_ROOT')) exit;
$__site = TipsterDB::getSetting('site_name','Naval Stakes');
$__company = $__legal = [];
foreach (TipsterCms::menu('footer') as $_m) { if (in_array($_m->slug, ['about','contact'], true)) $__company[] = $_m; else $__legal[] = $_m; }
try { $__m = (array)json_decode((string)TipsterDB::val("SELECT settings FROM `".TipsterConfig::get('db_prefix','tp_')."modules` WHERE slug='zuri-social-connect'"), true); } catch (\Throwable $e) { $__m = []; }
$__social = array_filter((array)($__m['links'] ?? []), static fn($v) => is_string($v) && preg_match('#^https?://#', $v));
?>
<footer class="tp-footer ft">
  <div class="ft-top">
    <div class="ft-brand">
      <a href="<?php echo tp_url(); ?>"><?php if ($__logo = tp_logo_url()): ?><img src="<?php tp_e($__logo); ?>" alt="<?php tp_e($__site); ?>" width="132" height="44"><?php else: ?><strong><?php tp_e($__site); ?></strong><?php endif; ?></a>
      <p><?php tp_et('Football and basketball predictions, analysis and VIP tips.'); ?></p>
      <?php if ($__social): ?><div class="ft-social"><?php foreach ($__social as $k => $v): ?><a href="<?php tp_e($v); ?>" target="_blank" rel="noopener"<?php if ($k === 'x'): ?> aria-label="X"<?php endif; ?>><?php echo tp_icon(['telegram'=>'send','x'=>'x-social','twitter'=>'x-social'][$k] ?? 'external-link', 15); ?><?php if ($k !== 'x'): ?> <?php tp_e(ucfirst($k)); endif; ?></a><?php endforeach; ?></div><?php endif; ?>
    </div>
    <nav class="ft-col" aria-label="Explore">
      <h2><?php tp_et('Explore'); ?></h2>
      <a href="<?php echo tp_url('tips'); ?>"><?php tp_et('Free Tips'); ?></a>
      <a href="<?php echo tp_url('vip-tips'); ?>"><?php tp_et('VIP Tips'); ?></a>
      <?php if (TipsterDB::getSetting('ai_enabled','0') === '1'): ?><a href="<?php echo tp_url('ai'); ?>"><?php tp_et('AI'); ?></a><?php endif; ?>
      <a href="<?php echo tp_url('pricing'); ?>"><?php tp_et('Plans'); ?></a>
    </nav>
    <?php if ($__company || TipsterCms::hasPosts()): ?><nav class="ft-col" aria-label="Company">
      <h2><?php tp_et('Company'); ?></h2>
      <?php foreach ($__company as $_m): ?><a href="<?php echo tp_url($_m->slug); ?>"><?php tp_e($_m->title); ?></a><?php endforeach; ?>
      <?php if (TipsterCms::hasPosts()): ?><a href="<?php echo tp_url('blog'); ?>"><?php tp_et('Blog'); ?></a><?php endif; ?>
    </nav><?php endif; ?>
    <?php if ($__legal): ?><nav class="ft-col" aria-label="Legal">
      <h2><?php tp_et('Legal'); ?></h2>
      <?php foreach ($__legal as $_m): ?><a href="<?php echo tp_url($_m->slug); ?>"><?php tp_e($_m->title); ?></a><?php endforeach; ?>
    </nav><?php endif; ?>
  </div>
  <div class="ft-bottom">
    <div class="ft-copy">© <?php echo date('Y'); ?> <?php tp_e($__site); ?> · <span class="zy-brand"><?php tp_e(tp_brand()); ?></span></div>
    <span class="ft-age">18+ · <?php tp_et('Bet responsibly'); ?></span>
    <?php echo TipsterI18n::switcher('tp-lang--up'); ?>
  </div>
</footer>

<nav class="tp-tabbar" aria-label="Quick navigation">
  <a href="<?php echo tp_url(); ?>" class="<?php echo TipsterApp::requestPath()==='/' ? 'active':''; ?>"><?php echo tp_icon('home',20); ?><?php tp_et('Home'); ?></a>
  <a href="<?php echo tp_url('tips'); ?>" class="<?php echo tp_is_active('/tips'); ?>"><?php echo tp_icon('football',20); ?><?php tp_et('Tips'); ?></a>
  <a href="<?php echo tp_url('vip-tips'); ?>" class="<?php echo tp_is_active('/vip-tips'); ?>"><?php echo tp_icon('crown',20); ?>VIP</a>
  <a href="<?php echo tp_url('pricing'); ?>" class="<?php echo tp_is_active('/pricing'); ?>"><?php echo tp_icon('wallet-cards',20); ?><?php tp_et('Plans'); ?></a>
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
<?php $__me = TipsterAuth::currentUser();
if ($__me && ($__me->role ?? '') === 'member' && empty($__me->phone) && !in_array(TipsterApp::requestPath(), ['/account', '/auth'], true)) { $phoneCard = true; require TIPSTER_ROOT.'/templates/partials/phone_form.php'; }
if ($__me && TipsterAccess::isVip() && TipsterPush::enabled() && !in_array(TipsterApp::requestPath(), ['/account', '/auth', '/vip-tips'], true)) { $pushCard = true; require TIPSTER_ROOT.'/templates/partials/push_card.php'; } ?>
<?php echo TipsterHooks::capture('footer'); ?>
</body>
</html>
