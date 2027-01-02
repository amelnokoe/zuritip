<?php
if (!defined('TIPSTER_ROOT')) exit;

/* ── PHP 7.4 polyfills (hosting still runs 7.4 in places) ───────── */
if (!function_exists('str_starts_with')) { function str_starts_with($h,$n){ return $n === '' || strncmp($h,$n,strlen($n)) === 0; } }
if (!function_exists('str_contains'))    { function str_contains($h,$n){ return $n === '' || strpos($h,$n) !== false; } }

/* ── Error handling: never leak details, always log ─────────────── */
@ini_set('display_errors', '0');
@ini_set('log_errors', '1');
@is_dir(TIPSTER_STORAGE.'/logs') || @mkdir(TIPSTER_STORAGE.'/logs', 0755, true);
@ini_set('error_log', TIPSTER_STORAGE.'/logs/php-error.log');
set_exception_handler(function($e) {
    error_log('[tipster] '.get_class($e).': '.$e->getMessage().' @ '.$e->getFile().':'.$e->getLine());
    if (!headers_sent()) { http_response_code(500); }
    $debug = class_exists('TipsterConfig') && TipsterConfig::get('debug', false);
    echo '<!doctype html><meta charset="utf-8"><title>Error</title><body style="font-family:system-ui;padding:40px;background:#07090f;color:#c8d0e0"><h2>Something went wrong</h2><p>The error has been logged. If this keeps happening, contact support.</p>'
        .($debug ? '<pre>'.htmlspecialchars($e->getMessage()).'</pre>' : '').'</body>';
    exit;
});

/* ── Autoloader ─────────────────────────────────────────────────── */
spl_autoload_register(function($class) {
    static $map = null;
    if ($map === null) {
        $map = [
            'TipsterApp'          => '/core/App.php',
            'TipsterRouter'       => '/core/Router.php',
            'TipsterConfig'       => '/core/Config.php',
            'TipsterCSRF'         => '/core/CSRF.php',
            'TipsterFlash'        => '/core/Flash.php',
            'TipsterDB'           => '/includes/db/DB.php',
            'TipsterMigrator'     => '/includes/db/Migrator.php',
            'TipsterAuth'         => '/includes/auth/Auth.php',
            'TipsterAppApi'       => '/includes/api/AppApi.php',
            'TipsterPinGate'      => '/includes/auth/PinGate.php',
            'TipsterLicense'      => '/includes/license/License.php',
            'TipsterDomains'      => '/includes/license/Domains.php',
            'TipsterShare'        => '/includes/share/Share.php',
            'TipsterAccess'       => '/includes/Access.php',
            'TipsterPayment'      => '/includes/payment/Payment.php',
            'TipsterPaystack'     => '/includes/payment/Paystack.php',
            'TipsterFlutterwave'  => '/includes/payment/Flutterwave.php',
            'TipsterMailer'       => '/includes/mail/Mailer.php',
            'TipsterTips'         => '/includes/Tips.php',
            'TipsterSms'          => '/includes/sms/Sms.php',
            'TipsterPush'         => '/includes/push/Push.php',
            'TipsterTelegram'     => '/includes/vip/Telegram.php',
            'TipsterBanger'       => '/includes/vip/Banger.php',
            'TipsterWins'         => '/includes/push/Wins.php',
            'TipsterResults'      => '/includes/Results.php',
            'TipsterPwa'          => '/includes/Pwa.php',
            'TipsterHooks'        => '/includes/modules/Hooks.php',
            'TipsterModules'      => '/includes/modules/Modules.php',
            'TipsterModuleContext'=> '/includes/modules/Context.php',
            'TipsterModulePackage'=> '/includes/modules/Package.php',
            'TipsterMarket'       => '/includes/modules/Market.php',
            'TipsterDeploymentAgent' => '/includes/modules/DeploymentAgent.php',
            'TipsterCms'          => '/includes/cms/Cms.php',
            'TipsterSupport'      => '/includes/support/Support.php',
            'TipsterRoles'        => '/includes/auth/Roles.php',
            'TipsterSeo'          => '/includes/seo/Seo.php',
            'TipsterTwoFactor'    => '/includes/auth/TwoFactor.php',
            'TipsterGoogle'       => '/includes/auth/Google.php',
            'TipsterI18n'         => '/includes/i18n/I18n.php',
            'TipsterBackup'       => '/includes/system/Backup.php',
            'TipsterHealth'       => '/includes/system/Health.php',
            'TipsterUpdater'      => '/includes/system/Updater.php',
            'TipsterMarkdown'     => '/includes/cms/Markdown.php',
            'TipsterInstaller'    => '/installer/Installer.php',
            'TipsterPasswordReset' => '/includes/auth/PasswordReset.php',
            'TipsterPages'        => '/includes/cms/Pages.php',
            'TipsterContact'      => '/includes/cms/Contact.php',
            'TipsterAi'           => '/includes/ai/Store.php',
            'TipsterAiClient'     => '/includes/ai/Client.php',
            'TipsterDrafts'       => '/includes/ai/Drafts.php',
            'TipsterMcp'          => '/includes/ai/Mcp.php',
            'TipsterMcpAuth'      => '/includes/ai/Oauth.php',
            'TipsterMcpTools'     => '/includes/ai/Tools.php',
            'TipsterBadges'       => '/includes/ai/Badges.php',
            'TipsterAiSports'     => '/includes/ai/Sports.php',
            'TipsterAiEngine'     => '/includes/ai/Engine.php',
            'TipsterAiApi'        => '/includes/ai/Api.php',
            'TipsterAdmin'        => '/admin/Admin.php',
        ];
    }
    if (isset($map[$class])) require_once TIPSTER_ROOT.$map[$class];
});

/* ── Session ────────────────────────────────────────────────────── */
if (session_status() === PHP_SESSION_NONE) {
    // Own save path avoids shared-host session sweeping & permission problems.
    $sp = TIPSTER_STORAGE.'/sessions';
    if (!is_dir($sp)) @mkdir($sp, 0700, true);
    if (is_dir($sp) && is_writable($sp)) session_save_path($sp);
    session_name('tp_php');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => TIPSTER_BASE ?: '/',
        'secure'   => TIPSTER_HTTPS,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

/* ── Helpers ────────────────────────────────────────────────────── */
function tp_t(string $s): string { return TipsterI18n::t($s); }
function tp_et(string $s): void { echo htmlspecialchars(TipsterI18n::t($s), ENT_QUOTES, 'UTF-8'); }
function tp_e($val) { echo htmlspecialchars((string)$val, ENT_QUOTES, 'UTF-8'); }
function tp_h($val): string { return htmlspecialchars((string)$val, ENT_QUOTES, 'UTF-8'); }
function tp_json($data, int $code = 200): void {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data);
    exit;
}
/** Logo address usable anywhere: absolute URLs stay, uploaded files (relative path) get the site URL. */
function tp_logo_url(): string { $l = trim((string)TipsterDB::getSetting('logo_url','')); if ($l === '') return tp_url('public/icons/naval-logo.png'); return preg_match('#^https?://#i', $l) ? $l : tp_url(ltrim($l, '/')); }
function tp_redirect(string $url): void { header('Location: '.$url); exit; }
function tp_url(string $path = ''): string { return TIPSTER_URL.'/'.ltrim($path,'/'); }
function tp_asset(string $path): string {
    $f = TIPSTER_ROOT.'/'.ltrim($path,'/');          // cache-bust on every file change, not only on version bumps
    return tp_url($path).'?v='.TIPSTER_VER.(is_file($f) ? '.'.filemtime($f) : '');
}
function tp_post(string $key, $default = ''): string {
    return (isset($_POST[$key]) && is_string($_POST[$key])) ? trim(strip_tags($_POST[$key])) : (string)$default;
}
function tp_get(string $key, $default = ''): string {
    return (isset($_GET[$key]) && is_string($_GET[$key])) ? trim(strip_tags($_GET[$key])) : (string)$default;
}
function tp_slugify(string $s): string { return trim(strtolower(preg_replace('/[^a-z0-9]+/i','-',trim($s))), '-'); }
function tp_now(): string { return date('Y-m-d H:i:s'); }
function tp_is_local(): bool {
    $h = strtolower(preg_replace('/:\d+$/', '', TIPSTER_HOST));
    return $h === 'localhost' || $h === '127.0.0.1' || $h === '[::1]' || substr($h,-10) === '.localhost' || substr($h,-5) === '.test';
}
/** Only allow same-site relative redirects (blocks open-redirect via ?next=). */
function tp_safe_next(string $next, string $fallback = ''): string {
    $next = trim($next);
    if ($next === '') return $fallback ?: tp_url('account');
    if (strpos($next, TIPSTER_URL) === 0) return $next;
    if ($next[0] === '/' && substr($next,0,2) !== '//' && strpos($next,'\\') === false) return TIPSTER_URL.preg_replace('#^'.preg_quote(TIPSTER_BASE,'#').'#','',$next);
    return $fallback ?: tp_url('account');
}
function tp_client_ip(): string { return $_SERVER['REMOTE_ADDR'] ?? ''; }
function tp_brand(): string { return 'Built by KSN Studio. Powered by iCode'; }

/** Lucide icon from the local sprite (public/icons/sprite.svg). */
function tp_icon(string $name, int $size = 18, string $class = ''): string {
    $name = preg_replace('/[^a-z0-9\-]/', '', strtolower($name));
    return '<svg class="tp-i '.htmlspecialchars($class,ENT_QUOTES).'" width="'.$size.'" height="'.$size.'" aria-hidden="true" focusable="false"><use href="'.tp_asset('public/icons/sprite.svg').'#'.$name.'"/></svg>';
}
