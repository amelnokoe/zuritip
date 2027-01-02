<?php
if (!defined('TIPSTER_ROOT')) exit;
$_site    = TipsterDB::getSetting('site_name','Naval Stakes');
$_logo    = tp_logo_url();
$_user    = TipsterAuth::currentUser();
$_isVip   = TipsterAccess::isVip();
$_isAdmin = TipsterAuth::isStaff();
$_sym     = TipsterAccess::symbol();
$_cur     = TipsterAccess::currency();
$_csrf    = TipsterCSRF::token();
$_currentUrl = strtok($_SERVER['REQUEST_URI']??'/',  '?');
if (!function_exists('tp_is_active')) {
    function tp_is_active(string $path): string {
        return strpos(TipsterApp::requestPath(), $path) !== false ? 'active' : '';
    }
}

/* ── SEO (native). Templates may set $tp_page = ['title'=>..,'description'=>..,'noindex'=>true,'image'=>..] before including the header ── */
$tp_page    = isset($tp_page) && is_array($tp_page) ? $tp_page : [];
$_path      = TipsterApp::requestPath();
$_private   = preg_match('#^/(account|topup|vip-tips|auth|admin|canvas|install|offline)#', $_path) === 1;
$_seoTitle  = $tp_page['title'] ?? (TipsterDB::getSetting('seo_title','') ?: $_site.' — Expert Betting Tips');
$_seoDesc   = $tp_page['description'] ?? (TipsterDB::getSetting('seo_description','') ?: TipsterDB::getSetting('site_tagline','Daily football and basketball betting tips, banker picks and VIP predictions.'));
$_seoImg    = $tp_page['image'] ?? TipsterShare::siteImage();
$_noindex   = !empty($tp_page['noindex']) || $_private || TipsterDB::getSetting('seo_noindex','0') === '1';
$_canonical = tp_url(ltrim($_path,'/'));
$_theme     = TipsterDB::getSetting('pwa_theme_color','#07080d');
$_ga        = preg_replace('/[^A-Za-z0-9\-]/','',TipsterDB::getSetting('ga_measurement_id',''));
$_gsc       = TipsterDB::getSetting('gsc_verification','');
$_lic       = TipsterLicense::current();
?><!DOCTYPE html>
<html lang="<?php echo tp_h(TipsterI18n::code()); ?>" dir="<?php echo TipsterI18n::dir(); ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
<title><?php tp_e($_seoTitle); ?></title>
<meta name="description" content="<?php tp_e($_seoDesc); ?>">
<meta name="robots" content="<?php echo $_noindex ? 'noindex,nofollow' : 'index,follow,max-image-preview:large'; ?>">
<link rel="canonical" href="<?php tp_e($tp_page['canonical'] ?? $_canonical); ?>">
<?php if ($_gsc): ?><meta name="google-site-verification" content="<?php tp_e($_gsc); ?>"><?php endif; ?>
<meta property="og:type" content="<?php echo !empty($tp_page['article']) ? 'article' : 'website'; ?>"><meta property="og:site_name" content="<?php tp_e($_site); ?>">
<meta property="og:title" content="<?php tp_e($_seoTitle); ?>"><meta property="og:description" content="<?php tp_e($_seoDesc); ?>">
<meta property="og:url" content="<?php tp_e($_canonical); ?>"><meta property="og:image" content="<?php tp_e($_seoImg); ?>">
<?php if (!empty($tp_page['image_w']) && !empty($tp_page['image_h'])): ?><meta property="og:image:width" content="<?php echo (int)$tp_page['image_w']; ?>"><meta property="og:image:height" content="<?php echo (int)$tp_page['image_h']; ?>"><?php endif; ?>
<meta name="twitter:image" content="<?php tp_e($_seoImg); ?>">
<meta name="twitter:card" content="summary_large_image">
<?php if ($_tw = TipsterDB::getSetting('seo_twitter','')): ?><meta name="twitter:site" content="@<?php tp_e($_tw); ?>"><?php endif; ?>
<?php if ($_bing = TipsterDB::getSetting('bing_verification','')): ?><meta name="msvalidate.01" content="<?php tp_e($_bing); ?>"><?php endif; ?>
<meta name="theme-color" content="<?php tp_e($_theme); ?>">
<link rel="manifest" href="<?php echo tp_url('manifest.webmanifest'); ?>">
<link rel="icon" type="image/png" sizes="192x192" href="<?php echo tp_url('public/img/icon-192.png'); ?>">
<link rel="apple-touch-icon" href="<?php echo tp_url('public/img/apple-touch-icon.png'); ?>">
<meta name="apple-mobile-web-app-capable" content="yes"><meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
<link rel="preload" href="<?php echo tp_url('public/fonts/inter-latin-400-normal.woff2'); ?>" as="font" type="font/woff2" crossorigin>
<link rel="preload" href="<?php echo tp_url('public/fonts/manrope-latin-800-normal.woff2'); ?>" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="<?php echo tp_asset('public/css/fonts.css'); ?>">
<link rel="stylesheet" href="<?php echo tp_asset('public/css/tipster.css'); ?>">
<link rel="stylesheet" href="<?php echo tp_asset('public/css/glass.css'); ?>">
<?php if (!$_noindex): ?>
<?php if (!empty($tp_page['article'])): $_a = $tp_page['article']; ?>
<script type="application/ld+json"><?php echo json_encode(['@context'=>'https://schema.org','@type'=>'Article','headline'=>$_a->title,'datePublished'=>date('c',strtotime($_a->published_at ?: $_a->created_at)),'dateModified'=>date('c',strtotime($_a->updated_at ?: $_a->created_at)),'mainEntityOfPage'=>$_canonical,'image'=>[$_seoImg],'publisher'=>['@type'=>'Organization','name'=>$_site]], JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE); ?></script>
<?php else: ?>
<script type="application/ld+json"><?php echo json_encode(['@context'=>'https://schema.org','@type'=>'WebSite','name'=>$_site,'url'=>tp_url()], JSON_UNESCAPED_SLASHES); ?></script>
<?php endif; ?>
<?php if ($_org = TipsterSeo::orgJsonLd()): ?><script type="application/ld+json"><?php echo json_encode($_org, JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_HEX_TAG); ?></script><?php endif; ?>
<?php if (!empty($tp_page['breadcrumbs'])): ?><script type="application/ld+json"><?php echo json_encode(TipsterSeo::breadcrumbJsonLd($tp_page['breadcrumbs']), JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_HEX_TAG); ?></script><?php endif; ?>
<?php endif; ?>
<?php if ($_ga): ?>
<script async src="https://www.googletagmanager.com/gtag/js?id=<?php echo $_ga; ?>"></script>
<script>window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments)}gtag('js',new Date());gtag('config','<?php echo $_ga; ?>');</script>
<?php endif; ?>
<?php echo TipsterHooks::capture('head'); ?>
</head>
<body>
<div class="tp-topline"></div>

<nav class="tp-nav" aria-label="Main">
  <a class="tp-nav-logo" href="<?php echo tp_url(); ?>">
    <?php if ($_logo): ?>
      <img src="<?php tp_e($_logo); ?>" alt="<?php tp_e($_site); ?>" width="132" height="44" style="height:44px;width:auto;">
    <?php else: ?>
      <div class="logo-icon"><?php echo tp_icon('target', 18); ?></div><?php tp_e($_site); ?>
    <?php endif; ?>
  </a>

  <div class="tp-nav-links">
    <a href="<?php echo tp_url('tips'); ?>"      class="<?php echo tp_is_active('/tips'); ?>"><?php echo tp_icon('football',15); ?> <?php tp_et('Tips'); ?></a>
    <a href="<?php echo tp_url('vip-tips'); ?>"  class="<?php echo tp_is_active('/vip-tips'); ?>"><?php echo tp_icon('crown',15); ?> <?php tp_et('VIP Tips'); ?></a>
    <?php if (TipsterAccess::isVip() || TipsterBanger::active()): ?><a href="<?php echo tp_url('naval-banger'); ?>" class="<?php echo tp_is_active('/naval-banger'); ?>"><?php echo tp_icon('star',15); ?> <?php tp_et('Banger'); ?></a><?php endif; ?>
    <?php if (TipsterDB::getSetting('ai_enabled','0') === '1'): ?><a href="<?php echo tp_url('ai'); ?>" class="<?php echo tp_is_active('/ai'); ?>"><?php echo tp_icon('naval-ai',15); ?> <?php tp_et('AI'); ?></a><?php endif; ?>
    <a href="<?php echo tp_url('pricing'); ?>"   class="<?php echo tp_is_active('/pricing'); ?>"><?php echo tp_icon('wallet-cards',15); ?> <?php tp_et('Plans'); ?></a>
    <?php foreach (TipsterCms::menu('nav') as $_m): ?><a href="<?php echo tp_url($_m->slug); ?>" class="<?php echo tp_is_active('/'.$_m->slug); ?>"><?php tp_e($_m->title); ?></a><?php endforeach; ?>
    <?php if ($_isAdmin): ?>
    <a href="<?php echo tp_url('admin'); ?>"     class="<?php echo tp_is_active('/admin'); ?>" style="color:var(--electric)"><?php echo tp_icon('layout-dashboard',15); ?> <?php tp_et('Admin'); ?></a>
    <a href="<?php echo tp_url('canvas'); ?>"    class="<?php echo tp_is_active('/canvas'); ?>" style="color:var(--electric)"><?php echo tp_icon('pencil',15); ?> <?php tp_et('Canvas'); ?></a>
    <?php endif; ?>
  </div>

  <div class="tp-nav-right">
    <?php if ($_user): ?>
      <?php if ($_isVip): ?><span class="tp-vip-tag"><?php echo tp_icon('crown',13); ?> VIP</span><?php endif; ?>
      <a href="<?php echo tp_url('account'); ?>" class="tp-btn tp-btn-ghost tp-btn-sm"><?php echo tp_icon('user',15); ?> <?php tp_e(explode(' ',$_user->name)[0]); ?></a>
      <a href="#" class="tp-btn tp-btn-outline tp-btn-sm tp-logout"><?php tp_et('Logout'); ?></a>
    <?php else: ?>
      <a href="<?php echo tp_url('auth?tab=login'); ?>" class="tp-btn tp-btn-outline tp-btn-sm"><?php tp_et('Login'); ?></a>
      <a href="<?php echo tp_url('pricing'); ?>" class="tp-btn tp-btn-gold tp-btn-sm"><?php echo tp_icon('crown',15); ?> <?php tp_et('Get VIP'); ?></a>
    <?php endif; ?>
    <?php echo TipsterI18n::switcher('tp-lang--top'); ?>
    <button class="tp-burger" type="button" aria-label="Open menu" aria-expanded="false" data-tp-menu><?php echo tp_icon('menu',22); ?></button>
  </div>
</nav>

<div class="tp-drawer-bg" data-tp-menu-close></div>
<aside class="tp-drawer" id="tp-drawer" aria-label="Menu">
  <div class="tp-drawer-head">
    <a class="tp-drawer-brand" href="<?php echo tp_url(); ?>"><?php if ($_logo): ?><img src="<?php tp_e($_logo); ?>" alt="<?php tp_e($_site); ?>" width="108" height="36"><?php else: tp_e($_site); endif; ?></a>
    <button class="tp-drawer-x" type="button" aria-label="Close menu" data-tp-menu-close><?php echo tp_icon('x',20); ?></button>
  </div>

  <?php if ($_user): ?>
  <a class="tp-drawer-user" href="<?php echo tp_url('account'); ?>">
    <span class="tp-drawer-avatar" aria-hidden="true"><?php tp_e(mb_strtoupper(mb_substr($_user->name,0,1))); ?></span>
    <span class="tp-drawer-who"><strong><?php tp_e($_user->name); ?></strong><small class="<?php echo $_isVip?'vip':''; ?>"><?php if ($_isVip): echo tp_icon('crown',12); ?> <?php tp_et('VIP member'); else: tp_et('Free account'); endif; ?></small></span>
    <?php echo tp_icon('chevron-right',18); ?>
  </a>
  <?php endif; ?>

  <nav class="tp-drawer-group" aria-label="Browse">
    <a href="<?php echo tp_url(); ?>" class="<?php echo trim(TipsterApp::requestPath(),'/')===''?'active':''; ?>"><?php echo tp_icon('home',19); ?> <?php tp_et('Home'); ?></a>
    <a href="<?php echo tp_url('tips'); ?>" class="<?php echo tp_is_active('/tips'); ?>"><?php echo tp_icon('football',19); ?> <?php tp_et('Free Tips'); ?></a>
    <a href="<?php echo tp_url('vip-tips'); ?>" class="<?php echo tp_is_active('/vip-tips'); ?>"><?php echo tp_icon('crown',19); ?> <?php tp_et('VIP Tips'); ?></a>
    <?php if (TipsterAccess::isVip() || TipsterBanger::active()): ?><a href="<?php echo tp_url('naval-banger'); ?>" class="<?php echo tp_is_active('/naval-banger'); ?>"><?php echo tp_icon('star',19); ?> <?php tp_et('Naval Banger'); ?></a><?php endif; ?>
    <?php if (TipsterDB::getSetting('ai_enabled','0') === '1'): ?><a href="<?php echo tp_url('ai'); ?>" class="<?php echo tp_is_active('/ai'); ?>"><?php echo tp_icon('naval-ai',19); ?> <?php tp_et('AI'); ?></a><?php endif; ?>
    <a href="<?php echo tp_url('pricing'); ?>" class="<?php echo tp_is_active('/pricing'); ?>"><?php echo tp_icon('wallet-cards',19); ?> <?php tp_et('Plans'); ?></a>
    <?php foreach (TipsterCms::menu('nav') as $_m): ?><a href="<?php echo tp_url($_m->slug); ?>" class="<?php echo tp_is_active('/'.$_m->slug); ?>"><?php echo tp_icon('file-text',19); ?> <?php tp_e($_m->title); ?></a><?php endforeach; ?>
    <?php foreach (TipsterCms::menu('footer') as $_m): if (!in_array($_m->slug, ['about','contact'], true)) continue; ?><a href="<?php echo tp_url($_m->slug); ?>" class="<?php echo tp_is_active('/'.$_m->slug); ?>"><?php echo tp_icon($_m->slug === 'contact' ? 'mail' : 'info',19); ?> <?php tp_e($_m->title); ?></a><?php endforeach; ?>
  </nav>

  <?php if ($_user): ?>
  <nav class="tp-drawer-group" aria-label="Account">
    <a href="<?php echo tp_url('topup'); ?>" class="<?php echo tp_is_active('/topup'); ?>"><?php echo tp_icon('wallet',19); ?> <?php tp_et('Top Up'); ?></a>
    <a href="<?php echo tp_url('account'); ?>" class="<?php echo tp_is_active('/account'); ?>"><?php echo tp_icon('user',19); ?> <?php tp_et('My Account'); ?></a>
    <?php if ($_isAdmin): ?><a href="<?php echo tp_url('admin'); ?>"><?php echo tp_icon('layout-dashboard',19); ?> <?php tp_et('Admin'); ?></a><?php endif; ?>
  </nav>
  <?php endif; ?>

  <div class="tp-drawer-foot">
    <?php if ($_user): ?>
      <a href="#" class="tp-btn tp-btn-outline tp-logout"><?php echo tp_icon('log-out',17); ?> <?php tp_et('Logout'); ?></a>
    <?php else: ?>
      <a href="<?php echo tp_url('pricing'); ?>" class="tp-btn tp-btn-gold"><?php echo tp_icon('crown',17); ?> <?php tp_et('Get VIP'); ?></a>
      <a href="<?php echo tp_url('auth?tab=login'); ?>" class="tp-btn tp-btn-outline"><?php echo tp_icon('log-in',17); ?> <?php tp_et('Login / Register'); ?></a>
    <?php endif; ?>
  </div>
</aside>

<?php if (in_array(TipsterApp::requestPath(), ['/', '/tips', '/pricing', '/vip-tips'], true)) require TIPSTER_ROOT.'/templates/partials/win_banner.php'; ?>
<?php if (in_array(TipsterApp::requestPath(), ['/', '/tips', '/pricing', '/vip-tips', '/account'], true)) require TIPSTER_ROOT.'/templates/partials/banger_card.php'; ?>
<?php if (in_array(TipsterApp::requestPath(), ['/', '/tips', '/vip-tips', '/account'], true)) require TIPSTER_ROOT.'/templates/partials/telegram_card.php'; ?>
<?php $f = TipsterFlash::get(); if ($f): ?>
<div class="tp-alert tp-flash-auto <?php tp_e($f['type']); ?>" style="margin:12px 16px;position:relative;z-index:10"><?php tp_e($f['msg']); ?></div>
<?php endif; ?>
<?php if ($_isAdmin && in_array($_lic['state'], ['trial','locked','invalid','stale'], true)): ?>
<div class="zy-banner <?php echo in_array($_lic['state'],['locked','invalid'],true) ? 'bad' : 'warn'; ?>">
  <span><?php echo tp_icon('key-round',16); ?> <?php tp_e($_lic['message']); ?></span>
  <a class="tp-btn tp-btn-gold tp-btn-sm" href="<?php echo tp_url('admin/license'); ?>"><?php tp_et('Manage license'); ?></a>
</div>
<?php endif; ?>
