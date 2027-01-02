<?php if (!defined('TIPSTER_ROOT')) exit; TipsterAuth::requireStaff(); ?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Admin — <?php tp_e(TipsterDB::getSetting('site_name','Naval Stakes')); ?></title>
<meta name="robots" content="noindex,nofollow"><meta name="theme-color" content="#07080d">
<link rel="stylesheet" href="<?php echo tp_asset('public/css/fonts.css'); ?>">
<style>
:root{--ink:#09090b;--ink2:#111117;--ink3:#18181f;--gold:#f5a623;--golddim:rgba(245,166,35,.1);--goldline:rgba(245,166,35,.25);--electric:#00d4ff;--green:#10b981;--red:#f43f5e;--white:#fafafa;--white2:#e4e4e7;--white3:#a1a1aa;--white4:#71717a;--white5:#3f3f46;--border:rgba(255,255,255,.06);--sidebar:220px}
*{box-sizing:border-box;margin:0;padding:0}body{font-family:var(--font-body);background:var(--ink);color:var(--white2);display:flex;min-height:100vh;font-size:14px}
.adm-sidebar{width:var(--sidebar);background:var(--ink2);border-right:1px solid var(--border);display:flex;flex-direction:column;position:fixed;top:0;left:0;height:100vh;z-index:100;overflow-y:auto}
.adm-logo{padding:20px 20px 16px;border-bottom:1px solid var(--border)}
.adm-logo-text{font-family:var(--font-display);font-size:22px;letter-spacing:2px;color:var(--gold)}
.adm-logo-sub{font-size:10px;color:var(--white4);margin-top:2px;font-weight:600}
.adm-nav{padding:12px 0;flex:1}
.adm-nav-section{font-size:9px;font-weight:800;color:var(--white5);text-transform:uppercase;letter-spacing:1.5px;padding:12px 20px 6px}
.adm-nav a{display:flex;align-items:center;gap:10px;padding:9px 20px;font-size:13px;font-weight:600;color:var(--white4);text-decoration:none;transition:all .15s;border-radius:0}
.adm-nav a:hover{color:var(--white);background:rgba(255,255,255,.04)}
.adm-nav a.active{color:var(--gold);background:var(--golddim);border-right:2px solid var(--gold)}
.adm-nav a .nav-icon{font-size:16px;width:20px;text-align:center;flex-shrink:0}
.adm-sidebar-footer{padding:16px 20px;border-top:1px solid var(--border)}
.adm-sidebar-user{font-size:12px;color:var(--white4);margin-bottom:10px}
.adm-sidebar-user strong{color:var(--white2);display:block;margin-bottom:2px}
.adm-main{margin-left:var(--sidebar);flex:1;display:flex;flex-direction:column;min-height:100vh}
.adm-topbar{height:56px;background:rgba(9,9,11,.95);border-bottom:1px solid var(--border);display:flex;align-items:center;justify-content:space-between;padding:0 28px;position:sticky;top:0;z-index:50;backdrop-filter:blur(12px)}
.adm-topbar-title{font-family:var(--font-display);font-size:18px;letter-spacing:1.5px;color:var(--white3)}
.adm-topbar-right{display:flex;align-items:center;gap:12px}
.adm-content{padding:28px;flex:1}
.adm-page-title{font-family:var(--font-display);font-size:28px;letter-spacing:1.5px;color:var(--white);margin-bottom:22px}
.adm-stats{display:grid;grid-template-columns:repeat(auto-fill,minmax(170px,1fr));gap:14px}
.adm-stat-card{background:var(--ink2);border:1px solid var(--border);border-radius:12px;padding:18px;display:flex;align-items:center;gap:14px}
.adm-stat-icon{width:44px;height:44px;border-radius:10px;display:flex;align-items:center;justify-content:center;font-size:20px;flex-shrink:0}
.adm-stat-val{font-family:var(--font-display);font-size:26px;letter-spacing:1px;line-height:1}
.adm-stat-lbl{font-size:11px;color:var(--white4);margin-top:3px;font-weight:600}
.adm-card{background:var(--ink2);border:1px solid var(--border);border-radius:14px;padding:22px}
.adm-card-header{display:flex;align-items:center;justify-content:space-between;margin-bottom:18px;flex-wrap:wrap;gap:10px}
.adm-card-title{font-family:var(--font-display);font-size:20px;letter-spacing:1px;color:var(--white)}
.adm-table{width:100%;border-collapse:collapse}
.adm-table th{font-size:9px;font-weight:800;text-transform:uppercase;letter-spacing:1.5px;color:var(--white5);padding:10px 14px;text-align:left;background:rgba(255,255,255,.02);border-bottom:1px solid var(--border)}
.adm-table td{padding:12px 14px;border-bottom:1px solid rgba(255,255,255,.04);vertical-align:middle;font-size:13px}
.adm-table tr:last-child td{border:none}
.adm-table tr:hover td{background:rgba(255,255,255,.02)}
.adm-badge{display:inline-flex;align-items:center;padding:3px 10px;border-radius:100px;font-size:10px;font-weight:800;letter-spacing:.5px}
.adm-badge-gold{background:var(--golddim);color:var(--gold);border:1px solid var(--goldline)}
.adm-badge-green{background:rgba(16,185,129,.1);color:#34d399;border:1px solid rgba(16,185,129,.2)}
.adm-badge-red{background:rgba(244,63,94,.1);color:#fb7185;border:1px solid rgba(244,63,94,.2)}
.adm-badge-blue{background:rgba(0,212,255,.08);color:var(--electric);border:1px solid rgba(0,212,255,.2)}
.adm-badge-gray{background:rgba(255,255,255,.05);color:var(--white4);border:1px solid var(--border)}
.adm-btn{display:inline-flex;align-items:center;gap:6px;padding:8px 16px;border-radius:8px;font-size:12px;font-weight:700;border:none;cursor:pointer;font-family:var(--font-body);text-decoration:none;transition:all .15s;letter-spacing:.3px}
.adm-btn-gold{background:var(--gold);color:var(--ink)}
.adm-btn-gold:hover{background:#fbbf24}
.adm-btn-green{background:rgba(16,185,129,.15);color:#34d399;border:1px solid rgba(16,185,129,.2)}
.adm-btn-green:hover{background:rgba(16,185,129,.25)}
.adm-btn-red{background:rgba(244,63,94,.1);color:#fb7185;border:1px solid rgba(244,63,94,.2)}
.adm-btn-red:hover{background:rgba(244,63,94,.2)}
.adm-btn-ghost{background:rgba(255,255,255,.05);color:var(--white3);border:1px solid var(--border)}
.adm-btn-ghost:hover{background:rgba(255,255,255,.09)}
.adm-btn-sm{padding:5px 10px;font-size:11px}
.adm-field{margin-bottom:16px}
.adm-label{display:block;font-size:10px;font-weight:800;color:var(--white4);text-transform:uppercase;letter-spacing:.8px;margin-bottom:6px}
.adm-input,.adm-select,.adm-textarea{width:100%;background:rgba(255,255,255,.04);border:1px solid rgba(255,255,255,.1);border-radius:8px;padding:10px 12px;color:var(--white);font-size:13px;font-family:var(--font-body);transition:border .15s}
.adm-input:focus,.adm-select:focus,.adm-textarea:focus{outline:none;border-color:var(--gold);box-shadow:0 0 0 2px rgba(245,166,35,.1)}
.adm-select option{background:var(--ink2)}
.adm-grid-2{display:grid;grid-template-columns:1fr 1fr;gap:14px}
.adm-grid-3{display:grid;grid-template-columns:1fr 1fr 1fr;gap:14px}
.adm-alert{padding:11px 14px;border-radius:8px;font-size:13px;font-weight:600;display:none}
.adm-alert.success{background:rgba(16,185,129,.08);color:#34d399;border:1px solid rgba(16,185,129,.2)}
.adm-alert.error{background:rgba(244,63,94,.08);color:#fb7185;border:1px solid rgba(244,63,94,.2)}
.adm-empty{text-align:center;padding:40px;color:var(--white4);font-size:14px}
.adm-spin{display:inline-block;width:12px;height:12px;border:2px solid rgba(255,255,255,.2);border-top-color:currentColor;border-radius:50%;animation:spin .6s linear infinite}
@keyframes spin{to{transform:rotate(360deg)}}
.adm-tabs{display:flex;gap:4px;margin-bottom:22px;border-bottom:1px solid var(--border);padding-bottom:0}
.adm-tab{padding:9px 18px;font-size:12px;font-weight:700;color:var(--white4);cursor:pointer;border-bottom:2px solid transparent;margin-bottom:-1px;transition:all .15s;text-decoration:none}
.adm-tab.active,.adm-tab:hover{color:var(--gold);border-color:var(--gold)}
.adm-section-title{font-size:11px;font-weight:800;color:var(--gold);text-transform:uppercase;letter-spacing:1.5px;margin:22px 0 14px;padding-bottom:8px;border-bottom:1px solid var(--border)}
.adm-toggle{display:flex;align-items:center;gap:10px;cursor:pointer}
.adm-toggle input{display:none}
.adm-toggle-track{width:40px;height:20px;background:rgba(255,255,255,.1);border-radius:100px;position:relative;transition:background .2s}
.adm-toggle-track::after{content:'';position:absolute;width:14px;height:14px;background:#fff;border-radius:50%;top:3px;left:3px;transition:transform .2s}
.adm-toggle input:checked+.adm-toggle-track{background:var(--gold)}
.adm-toggle input:checked+.adm-toggle-track::after{transform:translateX(20px)}
.adm-nav-group{margin:2px 0}.adm-nav-toggle{display:flex;align-items:center;gap:9px;width:100%;background:none;border:0;color:inherit;font:inherit;cursor:pointer;padding:9px 14px;border-radius:8px;text-align:left;min-height:40px}.adm-nav-toggle:hover,.adm-nav-toggle.active{background:rgba(255,255,255,.05)}.adm-nav-toggle>span{flex:1}.adm-nav-toggle>.tp-i:last-child{transition:transform .2s}.adm-nav-group.open>.adm-nav-toggle>.tp-i:last-child{transform:rotate(180deg)}.adm-nav-count{font-style:normal;font-size:10px;font-weight:800;background:rgba(255,255,255,.1);border-radius:99px;padding:1px 7px}.adm-nav-sub{margin:2px 0 4px 14px;padding-left:8px;border-left:1px solid rgba(255,255,255,.1)}.adm-nav-sub[hidden]{display:none}.adm-nav-sub a{font-size:12.5px;padding-top:7px;padding-bottom:7px}.adm-nav-sublist{max-height:min(46vh,320px);overflow-y:auto;overscroll-behavior:contain}.adm-nav-filter{width:calc(100% - 8px);margin:4px 0;background:rgba(255,255,255,.05);border:1px solid rgba(255,255,255,.1);border-radius:8px;padding:7px 10px;color:inherit;font-size:12px}.adm-nav-none{font-size:12px;opacity:.6;padding:8px 14px}
@media(prefers-reduced-motion:reduce){.adm-nav-toggle>.tp-i:last-child{transition:none}}
@media(max-width:768px){.adm-sidebar{display:none}.adm-main{margin-left:0}.adm-grid-2,.adm-grid-3{grid-template-columns:1fr}}
</style>
<link rel="stylesheet" href="<?php echo tp_asset('public/css/glass.css'); ?>">
<link rel="stylesheet" href="<?php echo tp_asset('public/css/admin-ui.css'); ?>">
<?php echo TipsterHooks::capture('admin_head'); ?>
</head>
<body>
<?php if ($__dev = TipsterLicense::devBuild()): ?><div style="position:fixed;left:50%;bottom:10px;transform:translateX(-50%);z-index:9999;background:#7f1d1d;color:#fff;font:600 12px/1.3 system-ui,sans-serif;padding:7px 14px;border-radius:100px;box-shadow:0 6px 20px rgba(0,0,0,.4);pointer-events:none">DEVELOPER TEST BUILD — licence checks waived until <?php tp_e($__dev["until"]); ?></div><?php endif; ?>
<?php
$_current = $_SERVER['REQUEST_URI']??'';
function adm_active(string $seg):string { return strpos($_SERVER['REQUEST_URI']??'',$seg)!==false?'active':''; }
$_u = TipsterAuth::currentUser();
?>
<aside class="adm-sidebar">
  <div class="adm-logo">
    <div class="adm-logo-text"><img src="<?php tp_e(tp_logo_url()); ?>" alt="Naval Stakes" style="height:48px;width:auto"></div>
    <div class="adm-logo-sub">Admin Control Panel</div>
  </div>
  <nav class="adm-nav">
    <div class="adm-nav-section">Overview</div>
    <a href="<?php echo tp_url('admin'); ?>" class="<?php echo adm_active('/admin') && !adm_active('/admin/') ? 'active' : ''; ?>"><?php echo tp_icon('layout-dashboard'); ?> Dashboard</a>
    <div class="adm-nav-section">Tips</div>
<?php if (TipsterAuth::can('tips')): ?>    <a href="<?php echo tp_url('canvas'); ?>" class="<?php echo adm_active('/canvas'); ?>"><?php echo tp_icon('pencil'); ?> Canvas / Post Tips</a><?php endif; ?>
<?php if (TipsterAuth::can('tips')): ?>    <a href="<?php echo tp_url('admin/tips'); ?>" class="<?php echo adm_active('/admin/tips'); ?>"><?php echo tp_icon('list-checks'); ?> Manage Tips</a><?php endif; ?>
<?php if (TipsterAuth::can('tips')): ?>    <a href="<?php echo tp_url('admin/banger'); ?>" class="<?php echo adm_active('/admin/banger'); ?>"><?php echo tp_icon('star'); ?> Naval Banger</a><?php endif; ?>
<?php if (TipsterAuth::can('tips')): $__res = TipsterResults::openCount(); ?>    <a href="<?php echo tp_url('admin/results'); ?>" class="<?php echo adm_active('/admin/results'); ?>"><?php echo tp_icon('list-checks'); ?> Results<?php if ($__res): ?> <span class="adm-badge adm-badge-gold" style="margin-left:auto"><?php echo $__res; ?></span><?php endif; ?></a><?php endif; ?>
<?php if (TipsterAuth::can('tips')): ?>    <a href="<?php echo tp_url('admin/ai-post'); ?>" class="<?php echo adm_active('/admin/ai-post'); ?>"><?php echo tp_icon('camera'); ?> Post with AI</a><?php endif; ?>
<?php if (TipsterAuth::can('tips')): ?>    <a href="<?php echo tp_url('admin/ai'); ?>" class="<?php echo preg_match('#/admin/ai(\?|$)#', $_SERVER['REQUEST_URI'] ?? '') ? 'active' : ''; ?>"><?php echo tp_icon('naval-ai'); ?> Naval AI</a><?php endif; ?>
<?php if (TipsterAuth::can('cms')): ?>    <a href="<?php echo tp_url('admin/cms'); ?>" class="<?php echo adm_active('/admin/cms'); ?>"><?php echo tp_icon('file-text'); ?> Pages &amp; Blog</a><?php endif; ?>
<?php if (TipsterAuth::can('seo')): ?>    <a href="<?php echo tp_url('admin/seo'); ?>" class="<?php echo adm_active('/admin/seo'); ?>"><?php echo tp_icon('search'); ?> SEO</a><?php endif; ?>
<?php if (TipsterAuth::can('cms')): ?>    <a href="<?php echo tp_url('admin/media'); ?>" class="<?php echo adm_active('/admin/media'); ?>"><?php echo tp_icon('camera'); ?> Media</a><?php endif; ?>
    <div class="adm-nav-section">Finance</div>
<?php if (TipsterAuth::can('transactions')): ?>    <a href="<?php echo tp_url('admin/transactions'); ?>" class="<?php echo adm_active('transactions'); ?>"><?php echo tp_icon('credit-card'); ?> Transactions</a><?php endif; ?>
<?php if (TipsterAuth::can('members')): ?>    <a href="<?php echo tp_url('admin/members'); ?>" class="<?php echo adm_active('members'); ?>"><?php echo tp_icon('users'); ?> Members / VIP</a><?php endif; ?>
<?php if (TipsterAuth::can('settings')): ?>    <a href="<?php echo tp_url('admin/sms'); ?>" class="<?php echo adm_active('/admin/sms'); ?>"><?php echo tp_icon('smartphone'); ?> SMS</a><?php endif; ?>
    <div class="adm-nav-section">System</div>
<?php if (TipsterAuth::can('settings')): ?>    <a href="<?php echo tp_url('admin/settings?tab=brand'); ?>" class="<?php echo adm_active('settings'); ?>"><?php echo tp_icon('settings'); ?> Settings</a><?php endif; ?>
<a href="<?php echo tp_url('admin/security'); ?>" class="<?php echo adm_active('/admin/security'); ?>"><?php echo tp_icon('lock'); ?> Security</a>
<?php if (TipsterAuth::can('roles')): ?>    <a href="<?php echo tp_url('admin/team'); ?>" class="<?php echo adm_active('/admin/team'); ?>"><?php echo tp_icon('users'); ?> Team &amp; roles</a><?php endif; ?>
<?php if (TipsterAuth::can('languages')): ?>    <a href="<?php echo tp_url('admin/languages'); ?>" class="<?php echo adm_active('/admin/languages'); ?>"><?php echo tp_icon('globe'); ?> Languages</a><?php endif; ?>
<?php if (TipsterAuth::can('license')): ?>    <a href="<?php echo tp_url('admin/license'); ?>" class="<?php echo adm_active('/admin/license'); ?>"><?php echo tp_icon('key-round'); ?> License</a><?php endif; ?>
<?php if (TipsterAuth::can('system')): ?>    <a href="<?php echo tp_url('admin/system'); ?>" class="<?php echo adm_active('/admin/system'); ?>"><?php echo tp_icon('database'); ?> Backups &amp; updates<?php if (version_compare(TipsterDB::getSetting('update_latest','0'), TIPSTER_VER, '>')): ?> <span class="adm-badge adm-badge-gold" style="margin-left:auto">new</span><?php endif; ?></a><?php endif; ?>
<?php if (TipsterAuth::can('audit')): ?>    <a href="<?php echo tp_url('admin/audit'); ?>" class="<?php echo adm_active('/admin/audit'); ?>"><?php echo tp_icon('history'); ?> Audit log</a><?php endif; ?>
<?php if (TipsterAuth::can('support')): ?>    <a href="<?php echo tp_url('admin/support'); ?>" class="<?php echo adm_active('/admin/support'); ?>"><?php echo tp_icon('life-buoy'); ?> Support <span class="adm-badge adm-badge-gold" id="sup-badge" style="display:none;margin-left:auto"></span></a><?php endif; ?>
<?php
$_modItems = TipsterHooks::filter('admin_nav', []);
$_canMods  = TipsterAuth::can('modules');
if ($_canMods || $_modItems):
  $_modActive = adm_active('/admin/modules') || array_filter($_modItems, fn($i) => adm_active('/admin/'.$i['key']));
?>
    <div class="adm-nav-group<?php echo $_modActive ? ' open' : ''; ?>" id="adm-mods" data-count="<?php echo count($_modItems); ?>">
      <button type="button" class="adm-nav-toggle<?php echo $_modActive ? ' active' : ''; ?>" aria-expanded="<?php echo $_modActive ? 'true' : 'false'; ?>" aria-controls="adm-mods-list">
        <?php echo tp_icon('puzzle'); ?> <span>Modules</span><?php if ($_modItems): ?><em class="adm-nav-count"><?php echo count($_modItems); ?></em><?php endif; ?><?php echo tp_icon('chevron-down', 14); ?>
      </button>
      <div class="adm-nav-sub" id="adm-mods-list"<?php echo $_modActive ? '' : ' hidden'; ?>>
<?php if ($_canMods): ?>        <a href="<?php echo tp_url('admin/modules'); ?>" class="<?php echo adm_active('/admin/modules') ? 'active' : ''; ?>"><?php echo tp_icon('settings-2', 15); ?> Manage modules</a><?php endif; ?>
<?php if (count($_modItems) > 7): ?>        <input type="search" class="adm-nav-filter" placeholder="Find a module…" aria-label="Find a module" autocomplete="off"><?php endif; ?>
        <div class="adm-nav-sublist">
<?php foreach ($_modItems as $_it): ?>
          <a href="<?php echo tp_h($_it['url']); ?>" data-label="<?php echo tp_h(mb_strtolower($_it['label'])); ?>" class="<?php echo adm_active('/admin/'.$_it['key']); ?>"><?php echo tp_icon($_it['icon'] ?? 'puzzle', 15); ?> <?php tp_e($_it['label']); ?></a>
<?php endforeach; ?>
          <div class="adm-nav-none" hidden>No module matches.</div>
        </div>
      </div>
    </div>
<?php endif; ?>
    <div class="adm-nav-section">Site</div>
    <a href="<?php echo tp_url(''); ?>" target="_blank" rel="noopener"><?php echo tp_icon('globe'); ?> View Site</a>
  </nav>
  <div class="adm-sidebar-footer">
    <div class="adm-sidebar-user"><strong><?php tp_e($_u?$_u->name:'Admin'); ?></strong><?php tp_e($_u?$_u->email:''); ?></div>
    <a href="#" class="adm-btn adm-btn-ghost adm-btn-sm tp-logout" style="width:100%;justify-content:center"><?php echo tp_icon('log-out',14); ?> Sign Out</a>
    <div style="font-size:10px;color:var(--white5);margin-top:12px;text-align:center"><?php tp_e(tp_brand()); ?> · v<?php echo TIPSTER_VER; ?></div>
  </div>
</aside>
<script>
(function(){var g=document.getElementById('adm-mods');if(!g)return;var b=g.querySelector('.adm-nav-toggle'),l=document.getElementById('adm-mods-list'),k='tp_adm_mods_open';
function set(o){g.classList.toggle('open',o);b.setAttribute('aria-expanded',o?'true':'false');l.hidden=!o;try{localStorage.setItem(k,o?'1':'0')}catch(e){}}
try{if(!g.classList.contains('open')&&localStorage.getItem(k)==='1')set(true)}catch(e){}
b.addEventListener('click',function(){set(l.hidden)});
var f=g.querySelector('.adm-nav-filter');if(f)f.addEventListener('input',function(){var q=f.value.trim().toLowerCase(),n=0;g.querySelectorAll('.adm-nav-sublist a').forEach(function(a){var m=!q||a.dataset.label.indexOf(q)>-1;a.hidden=!m;if(m)n++});g.querySelector('.adm-nav-none').hidden=n>0});
})();
</script>
<main class="adm-main">
  <div class="adm-topbar">
    <div style="display:flex;align-items:center"><button class="adm-burger" type="button" aria-label="Menu"><?php echo tp_icon('menu',20); ?></button><div class="adm-topbar-title">Admin Panel</div></div>
    <div class="adm-topbar-right">
      <span style="font-size:11px;color:var(--white4)"><?php echo date('D d M Y'); ?></span>
<?php if (TipsterAuth::can('tips')): ?>      <a href="<?php echo tp_url('canvas'); ?>" class="adm-btn adm-btn-gold adm-btn-sm"><?php echo tp_icon('plus',14); ?> Post Tip</a><?php endif; ?>
    </div>
  </div>
<?php $_lic = TipsterLicense::current(); if (TipsterAuth::can('license') && in_array($_lic['state'], ['trial','locked','invalid','stale'], true) && strpos($_current,'/admin/license')===false): ?>
<div class="zy-banner <?php echo in_array($_lic['state'],['locked','invalid'],true)?'bad':'warn'; ?>"><span><?php echo tp_icon('key-round',16); ?> <?php tp_e($_lic['message']); ?></span><a class="adm-btn adm-btn-gold adm-btn-sm" href="<?php echo tp_url('admin/license'); ?>">Manage license</a></div>
<?php endif; ?>
<?php if (TipsterAuth::can('license') && !empty($_lic['notice']) && strpos($_current,'/admin/license')===false): ?>
<div class="zy-banner <?php echo $_lic['notice']['level']==='bad'?'bad':'warn'; ?>"><span><?php echo tp_icon('clock',16); ?> <?php tp_e($_lic['notice']['text']); ?></span><a class="adm-btn adm-btn-gold adm-btn-sm" href="<?php echo tp_url('admin/license'); ?>">Subscription</a></div>
<?php endif; ?>
<script>
window.TP = {
  csrf:'<?php echo TipsterCSRF::token(); ?>',
  base:<?php echo json_encode(TIPSTER_BASE); ?>,
  apiBase:'<?php echo tp_url('api'); ?>',
  authUrl:'<?php echo tp_url('auth'); ?>',
  isLogged:true,isVip:true,
  symbol:'<?php echo addslashes(TipsterAccess::symbol()); ?>'
};
</script>
