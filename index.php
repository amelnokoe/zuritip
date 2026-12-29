<?php
/**
 * Zuri Tip — Standalone Edition
 * Version: 4.1.0
 * Built by KSN Studio. Powered by iCode
 */
if (version_compare(PHP_VERSION, '8.0.0', '<')) {
    http_response_code(500);
    exit('Naval Stakes requires PHP 8.0 or newer. Your server runs PHP '.PHP_VERSION.'.');
}

define('TIPSTER_ROOT',    __DIR__);
define('TIPSTER_VER', '4.17.0');
define('TIPSTER_STORAGE', TIPSTER_ROOT.'/storage');

$__https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')
        || (($_SERVER['SERVER_PORT'] ?? '') == 443);
$__host  = preg_replace('/[^a-zA-Z0-9.\-:\[\]]/', '', $_SERVER['HTTP_HOST'] ?? 'localhost');
$__base  = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/index.php')), '/');
define('TIPSTER_HTTPS', $__https);
define('TIPSTER_HOST',  $__host);
define('TIPSTER_BASE',  $__base);                                   // '' or '/sub/folder'
define('TIPSTER_URL',   ($__https ? 'https' : 'http').'://'.$__host.$__base);

// Maintenance gate: while a core update is being applied only the updater's own health ping may pass.
$__lock = TIPSTER_STORAGE.'/.updating';
if (is_file($__lock) && time() - filemtime($__lock) < 300) {
    $__tok = trim((string)@file_get_contents($__lock));
    if ($__tok === '' || !hash_equals($__tok, $_SERVER['HTTP_X_TIPSTER_UPDATE'] ?? '')) { http_response_code(503); header('Retry-After: 30'); exit('Updating — back in a moment.'); }
}

require_once TIPSTER_ROOT.'/core/bootstrap.php';

$app = new TipsterApp();
$app->run();
