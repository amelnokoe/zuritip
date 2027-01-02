<?php
if (!defined('TIPSTER_ROOT')) exit;

class TipsterApp {
    public function run(): void {
        TipsterConfig::load();
        $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
        $uri    = self::requestPath();

        if (!TipsterConfig::isInstalled() && strpos($uri, '/install') !== 0) {
            tp_redirect(tp_url('install'));
        }

        if (TipsterConfig::isInstalled()) {
            // Apply pending DB migrations automatically (safe, idempotent) after upgrades.
            try { TipsterMigrator::run(); }
            catch (\Throwable $e) {
                error_log('[tipster] migration failed: '.$e->getMessage());
                if (TipsterConfig::get('debug', false)) throw $e;
            }
        }

        $this->registerRoutes();
        TipsterModules::boot();   // module routes are added after core routes: they can never shadow core pages
        TipsterHooks::on('tip_posted', ['TipsterPush', 'posted']);
        // Results are marked from several places (dashboard, assistants, cron), so look once after any of them.
        if (TipsterConfig::isInstalled() && ($method !== 'GET' || strpos($uri, '/cron') === 0)) register_shutdown_function(['TipsterWins', 'check']);
        TipsterRouter::dispatch($method, $uri);
    }

    /** Request path relative to the install folder, e.g. "/tips". Works in sub-folders. */
    public static function requestPath(): string {
        $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
        $path = rawurldecode($path);
        if (TIPSTER_BASE !== '' && ($path === TIPSTER_BASE || strpos($path, TIPSTER_BASE.'/') === 0)) {
            $path = substr($path, strlen(TIPSTER_BASE));
        }
        if (strpos($path, '/index.php') === 0) $path = substr($path, strlen('/index.php'));
        return '/'.trim($path, '/');
    }

    private function registerRoutes(): void {
        $R = 'TipsterRouter';
        $tpl = fn(string $f) => function() use ($f) { require TIPSTER_ROOT.'/templates/'.$f; };

        // Installer
        $R::add('GET',  '/install',        ['TipsterInstaller','showStep']);
        $R::add('POST', '/install',        ['TipsterInstaller','handleStep']);
        $R::add('GET',  '/install/done',   ['TipsterInstaller','showDone']);
        $R::add('GET',  '/install/{step}', ['TipsterInstaller','showStep']);
        $R::add('POST', '/install/{step}', ['TipsterInstaller','handleStep']);

        // Public pages
        $R::add('GET', '/',         $tpl('home/index.php'));
        $R::add('GET', '/tips',     $tpl('tips/index.php'));
        $R::add('GET', '/vip-tips', $tpl('vip/index.php'));
        $R::add('GET', '/vip/telegram', ['TipsterTelegram','go']);
        $R::add('GET', '/naval-banger', $tpl('banger/index.php'));
        $R::add('GET', '/pricing',  $tpl('pricing/index.php'));
        $R::add('GET', '/topup',    $tpl('topup/index.php'));
        $R::add('GET', '/account',  $tpl('account/index.php'));
        $R::add('GET', '/auth',     $tpl('auth/index.php'));
        $R::add('GET', '/tip/{id}',      function ($a) { $tipId = $a['id'] ?? ''; require TIPSTER_ROOT.'/templates/share/tip.php'; });
        $R::add('GET', '/tipster/{key}', function ($a) { $tipsterId = $a['key'] ?? ''; require TIPSTER_ROOT.'/templates/share/tipster.php'; });
        $R::add('POST', '/api/account/share-image',        ['TipsterShare','ajaxSave']);
        $R::add('POST', '/api/account/share-image/remove', ['TipsterShare','ajaxRemove']);
        $R::add('GET', '/auth/google',          ['TipsterGoogle','start']);
        $R::add('GET', '/auth/google/callback', ['TipsterGoogle','callback']);
        $R::add('GET', '/reset-password', $tpl('auth/reset.php'));
        $R::add('POST', '/api/auth/forgot', ['TipsterPasswordReset','ajaxForgot']);
        $R::add('POST', '/api/auth/reset',  ['TipsterPasswordReset','ajaxReset']);
        $R::add('POST', '/api/contact', ['TipsterContact','ajaxSend']);
        $R::add('POST', '/api/admin/page-switch', ['TipsterPages','ajaxToggle']);
        $R::add('GET',  '/ai',                       $tpl('ai/index.php'));
        $R::add('GET',  '/cron/ai',                  ['TipsterAiApi','cron']);
        $R::add('POST', '/api/ai/chat',              ['TipsterAiApi','webChat']);
        $R::add('ANY',  '/mcp',                      ['TipsterMcp','handle']);
        $R::add('GET',  '/.well-known/oauth-protected-resource/mcp',   ['TipsterMcpAuth','resource']);
        $R::add('GET',  '/.well-known/oauth-authorization-server/mcp', ['TipsterMcpAuth','server']);
        $R::add('GET',  '/.well-known/openid-configuration/mcp',       ['TipsterMcpAuth','server']);
        $R::add('GET',  '/mcp/.well-known/openid-configuration',       ['TipsterMcpAuth','server']);
        $R::add('POST', '/mcp/register',             ['TipsterMcpAuth','register']);
        $R::add('ANY',  '/mcp/authorize',            ['TipsterMcpAuth','authorize']);
        $R::add('POST', '/mcp/token',                ['TipsterMcpAuth','token']);
        $R::add('POST', '/api/admin/drafts/{action}', ['TipsterDrafts','admin']);
        $R::add('POST', '/api/admin/ai/{action}',    ['TipsterAiApi','admin']);
        $R::add('POST', '/api/admin/results/{action}', ['TipsterResults','admin']);
        $R::add('GET',  '/api/app/v1/ai',            ['TipsterAiApi','show']);
        $R::add('POST', '/api/app/v1/ai/generate',   ['TipsterAiApi','generate']);
        $R::add('POST', '/api/app/v1/ai/chat',       ['TipsterAiApi','chat']);
        $R::add('GET', '/offline',  $tpl('offline/index.php'));

        // PWA + SEO plumbing
        $R::add('POST', '/api/account/push',   ['TipsterPush','ajax']);
        $R::add('GET',  '/api/push/latest',    ['TipsterPush','latest']);
        $R::add('GET', '/sw.js',               ['TipsterPwa','serviceWorker']);
        $R::add('GET', '/manifest.webmanifest',['TipsterPwa','manifest']);
        $R::add('GET', '/robots.txt',          ['TipsterPwa','robots']);
        $R::add('GET', '/sitemap.xml',         ['TipsterPwa','sitemap']);

        // Admin
        $R::add('GET',  '/admin',          ['TipsterAdmin','dashboard']);
        $R::add('GET',  '/admin/{page}',   ['TipsterAdmin','page']);
        $R::add('POST', '/admin/{page}',   ['TipsterAdmin','handlePost']);
        $R::add('GET',  '/canvas',         ['TipsterAdmin','canvas']);

        // API / AJAX
        $R::add('POST', '/api/auth/login',    ['TipsterAuth','ajaxLogin']);
        $R::add('POST', '/api/auth/pin',      ['TipsterPinGate','ajaxVerify']);
        $R::add('POST', '/api/auth/register', ['TipsterAuth','ajaxRegister']);
        $R::add('POST', '/api/auth/logout',   ['TipsterAuth','ajaxLogout']);
        $R::add('POST', '/api/auth/2fa',      ['TipsterTwoFactor','ajaxLogin']);
        $R::add('POST', '/api/account/2fa/{action}', ['TipsterTwoFactor','ajax']);
        $R::add('POST', '/api/subscribe',     ['TipsterAccess','ajaxSubscribe']);
        $R::add('POST', '/api/topup',         ['TipsterPayment','ajaxTopup']);
        $R::add('POST', '/api/tip/post',      ['TipsterTips','ajaxPost']);
        $R::add('POST', '/api/tip/update',    ['TipsterTips','ajaxUpdate']);
        $R::add('POST', '/api/admin/confirm-tx',    ['TipsterAdmin','ajaxConfirmTx']);
        $R::add('POST', '/api/admin/reject-tx',     ['TipsterAdmin','ajaxRejectTx']);
        $R::add('POST', '/api/admin/grant-vip',     ['TipsterAdmin','ajaxGrantVip']);
        $R::add('POST', '/api/admin/add-wallet',    ['TipsterAdmin','ajaxAddWallet']);
        $R::add('POST', '/api/admin/member-phone',  ['TipsterAdmin','ajaxMemberPhone']);
        $R::add('POST', '/api/admin/sms/{action}',  ['TipsterSms','ajax']);
        $R::add('POST', '/api/admin/banger/{action}', ['TipsterBanger','ajax']);
        $R::add('POST', '/api/account/phone',       ['TipsterSms','ajaxMyPhone']);
        $R::add('POST', '/api/admin/save-settings', ['TipsterAdmin','ajaxSaveSettings']);
        $R::add('POST', '/api/admin/delete-tip',    ['TipsterAdmin','ajaxDeleteTip']);
        $R::add('POST', '/api/admin/license/activate',   ['TipsterAdmin','ajaxLicenseActivate']);
        $R::add('POST', '/api/admin/license/deactivate', ['TipsterAdmin','ajaxLicenseDeactivate']);
        $R::add('POST', '/api/admin/license/refresh',    ['TipsterAdmin','ajaxLicenseRefresh']);
        $R::add('POST', '/api/admin/license/server',     ['TipsterAdmin','ajaxLicenseServer']);
        $R::add('POST', '/api/admin/social-image',       ['TipsterAdmin','ajaxSocialImage']);
        $R::add('POST', '/api/admin/logo',               ['TipsterAdmin','ajaxLogo']);
        $R::add('POST', '/api/admin/modules/{action}',   ['TipsterAdmin','ajaxModules']);
        $R::add('POST', '/api/admin/support/{action}',   ['TipsterSupport','ajax']);

        // Mobile app API (docs/APP-API.md). Signed in with a token header, not the web session.
        $R::add('GET',  '/api/app/v1/feed',           ['TipsterAppApi','feed']);
        $R::add('POST', '/api/app/v1/register',       ['TipsterAppApi','register']);
        $R::add('POST', '/api/app/v1/login',          ['TipsterAppApi','login']);
        $R::add('POST', '/api/app/v1/logout',         ['TipsterAppApi','logout']);
        $R::add('POST', '/api/app/v1/2fa',            ['TipsterAppApi','twoFactor']);
        $R::add('POST', '/api/app/v1/share-image',    ['TipsterAppApi','shareImage']);
        $R::add('POST', '/api/app/v1/delete-account', ['TipsterAppApi','deleteAccount']);
        $R::add('POST', '/api/app/v1/web-link',       ['TipsterAppApi','webLink']);
        $R::add('GET',  '/app-login',                 ['TipsterAppApi','openWebLink']);

        // Payment webhooks / callbacks
        $R::add('POST', '/webhook/paystack',    ['TipsterPaystack','webhook']);
        $R::add('POST', '/webhook/flutterwave', ['TipsterFlutterwave','webhook']);
        $R::add('GET',  '/payment/verify',      ['TipsterPayment','verify']);

        // CMS: blog + admin API. The catch-all page route MUST stay last so it can never shadow a core route.
        $R::add('GET',  '/health-ping', ['TipsterUpdater','pingRoute']);
        $R::add('POST', '/api/admin/system/{action}', ['TipsterAdmin','ajaxSystem']);
        $R::add('POST', '/api/admin/role', ['TipsterAdmin','ajaxRole']);
        $R::add('POST', '/api/admin/roles/{action}', ['TipsterAdmin','ajaxRoles']);
        $R::add('POST', '/api/admin/seo/{action}', ['TipsterSeo','ajax']);
        $R::add('POST', '/api/admin/languages', ['TipsterI18n','ajaxSave']);
        $R::add('GET',  '/language/{code}', ['TipsterI18n','switchRoute']);
        $R::add('GET',  '/blog',        ['TipsterCms','blogIndex']);
        $R::add('GET',  '/blog/{slug}', ['TipsterCms','showPost']);
        $R::add('POST', '/api/admin/cms/{action}', ['TipsterCms','ajax']);

        // Cron (cPanel cron or manual)
        $R::add('GET', '/cron/run', function() { require TIPSTER_ROOT.'/cron/runner.php'; });
        if (TipsterConfig::isInstalled()) $R::add('GET', '/{slug}', ['TipsterCms','showPage']);
    }
}
