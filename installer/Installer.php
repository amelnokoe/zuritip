<?php
if (!defined('TIPSTER_ROOT')) exit;

/**
 * Zuri Tip installer — XAMPP (localhost, sub-folder) and cPanel (shared hosting) friendly.
 *   1 Requirements  2 Database  3 Site + admin (+ optional license)  4 Install (auto)  5 Done
 */
class TipsterInstaller {
    private static array $steps = [
        1 => ['title'=>'Check',    'icon'=>'shield-check'],
        2 => ['title'=>'Database', 'icon'=>'database'],
        3 => ['title'=>'Site',     'icon'=>'settings-2'],
        4 => ['title'=>'Install',  'icon'=>'rocket'],
        5 => ['title'=>'Done',     'icon'=>'party-popper'],
    ];

    /* ── Requirements ───────────────────────────────────────────── */
    public static function requirements(): array {
        $r = [];
        $add = function(string $label, bool $ok, string $fix = '', bool $required = true) use (&$r) {
            $r[] = ['label'=>$label,'ok'=>$ok,'fix'=>$fix,'required'=>$required];
        };
        $add('PHP 8.0 or newer (found '.PHP_VERSION.')', version_compare(PHP_VERSION,'8.0.0','>='), 'cPanel: MultiPHP Manager → choose PHP 8.1+. XAMPP: install a current XAMPP.');
        foreach (['pdo'=>'PDO','pdo_mysql'=>'PDO MySQL','mbstring'=>'mbstring','json'=>'JSON','openssl'=>'OpenSSL','curl'=>'cURL','sodium'=>'Sodium (license security)','fileinfo'=>'Fileinfo'] as $ext=>$name) {
            $req = !in_array($ext, ['fileinfo'], true);
            $add($name.' extension', extension_loaded($ext),
                'cPanel: Select PHP Version → Extensions → tick "'.$ext.'". XAMPP: enable "extension='.$ext.'" in php.ini, then restart Apache.', $req);
        }
        foreach (['config'=>'config','storage'=>'storage','storage/sessions'=>'storage/sessions','storage/logs'=>'storage/logs','uploads'=>'uploads'] as $rel=>$name) {
            $dir = TIPSTER_ROOT.'/'.$rel;
            if (!is_dir($dir)) @mkdir($dir, 0755, true);
            $add("Folder “{$name}/” is writable", is_dir($dir) && is_writable($dir),
                'cPanel File Manager: right-click the folder → Change Permissions → 755 (or 775). XAMPP/Windows: right-click → Properties → Security → allow write for your user.');
        }
        $mr = function_exists('apache_get_modules') ? in_array('mod_rewrite', apache_get_modules(), true) : null;
        $add('URL rewriting (mod_rewrite)', $mr !== false, 'XAMPP: enable "LoadModule rewrite_module" in httpd.conf and set AllowOverride All. cPanel: enabled by default.', false);
        $add('A free MySQL/MariaDB database is available', true, '', false);
        return $r;
    }

    public static function env(): string {
        $sw = strtolower($_SERVER['SERVER_SOFTWARE'] ?? '');
        if (strpos(strtolower(TIPSTER_ROOT), 'xampp') !== false || strpos(strtolower(TIPSTER_ROOT), 'htdocs') !== false) return 'xampp';
        if (is_dir('/usr/local/cpanel') || strpos($sw,'litespeed') !== false || preg_match('#^/home\d*/[^/]+/#', TIPSTER_ROOT)) return 'cpanel';
        return 'generic';
    }

    /* ── Routing ────────────────────────────────────────────────── */
    public static function showStep(array $params = []): void {
        if (TipsterConfig::isInstalled()) { tp_redirect(tp_url()); }
        $step  = max(1, min(5, intval($params['step'] ?? 1)));
        if ($step >= 3 && empty($_SESSION['install_db']))   $step = 2;
        if ($step >= 4 && empty($_SESSION['install_site'])) $step = 3;
        if ($step === 5) $step = 4; // Step 5 is only reached by a completed install (below)
        $steps = self::$steps; $flash = TipsterFlash::get(); $req = self::requirements(); $envName = self::env();
        require TIPSTER_ROOT.'/installer/views/layout.php';
    }

    public static function showDone(): void {
        if (empty($_SESSION['install_done'])) { tp_redirect(tp_url()); }
        $step = 5; $steps = self::$steps; $flash = null; $envName = self::env();
        $done = $_SESSION['install_done'] ?? [];
        require TIPSTER_ROOT.'/installer/views/layout.php';
    }

    public static function handleStep(array $params = []): void {
        if (TipsterConfig::isInstalled()) { tp_redirect(tp_url()); }
        $step = max(1, min(5, intval($params['step'] ?? 1)));
        TipsterCSRF::verifyForm(tp_url('install/'.$step));
        switch ($step) {
            case 1: self::processRequirements(); break;
            case 2: self::processDatabase();     break;
            case 3: self::processSite();         break;
            case 4: self::processInstall();      break;
            default: tp_redirect(tp_url('install'));
        }
    }

    private static function processRequirements(): void {
        foreach (self::requirements() as $c) {
            if ($c['required'] && !$c['ok']) { TipsterFlash::set('error','Please fix the red items first, then press Re-check.'); tp_redirect(tp_url('install/1')); }
        }
        tp_redirect(tp_url('install/2'));
    }

    /* ── Step 2: database ───────────────────────────────────────── */
    public static function explainDbError(\PDOException $e, string $host, string $name, string $user): string {
        $code = (int)($e->errorInfo[1] ?? $e->getCode());
        switch ($code) {
            case 1045: return "MySQL rejected the username/password for “{$user}”. On cPanel the user is usually prefixed (e.g. cpuser_dbuser) and must be ADDED to the database with ALL PRIVILEGES. XAMPP default: user “root”, empty password.";
            case 1049: return "Database “{$name}” does not exist. Create it in cPanel → MySQL® Databases (or phpMyAdmin on XAMPP), then try again.";
            case 2002: case 2003: return "Cannot reach MySQL at “{$host}”. XAMPP: start MySQL in the XAMPP Control Panel. Shared hosting: the host is almost always “localhost”.";
            case 1044: return "User “{$user}” has no permission on “{$name}”. cPanel: MySQL® Databases → Add User To Database → ALL PRIVILEGES.";
            default:   return 'Database error: '.$e->getMessage();
        }
    }

    private static function processDatabase(): void {
        $host   = trim($_POST['db_host'] ?? 'localhost') ?: 'localhost';
        $name   = trim($_POST['db_name'] ?? '');
        $user   = trim($_POST['db_user'] ?? '');
        $pass   = is_string($_POST['db_pass'] ?? null) ? $_POST['db_pass'] : '';
        $prefix = strtolower(preg_replace('/[^a-z0-9_]/i','', trim($_POST['db_prefix'] ?? 'tp_'))) ?: 'tp_';
        if (substr($prefix,-1) !== '_') $prefix .= '_';
        $_SESSION['install_form_db'] = compact('host','name','user','prefix');

        if ($name === '' || $user === '') { TipsterFlash::set('error','Database name and user are required.'); tp_redirect(tp_url('install/2')); }
        if (!preg_match('/^[A-Za-z0-9_\-]+$/', $name)) { TipsterFlash::set('error','Database name may only contain letters, numbers, underscore and dash.'); tp_redirect(tp_url('install/2')); }

        $h = $host; $port = '';
        if (strpos($h,':') !== false && strpos($h,'/') === false) { [$h,$port] = explode(':',$h,2); }
        $dsnBase = "mysql:host={$h};".($port !== '' ? "port={$port};" : '');
        $opts = [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT=>8];

        try {
            try { $pdo = new PDO($dsnBase."dbname={$name};charset=utf8mb4", $user, $pass, $opts); }
            catch (\PDOException $e) {
                if ((int)($e->errorInfo[1] ?? 0) !== 1049) throw $e;
                // Database missing: XAMPP/root can create it; shared-hosting users normally cannot.
                $root = new PDO($dsnBase."charset=utf8mb4", $user, $pass, $opts);
                $root->exec("CREATE DATABASE `".str_replace('`','',$name)."` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
                $pdo = new PDO($dsnBase."dbname={$name};charset=utf8mb4", $user, $pass, $opts);
            }
            $ver = (string)$pdo->query('SELECT VERSION()')->fetchColumn();
            $pdo->exec("CREATE TABLE `{$prefix}tp_install_test` (id int) ENGINE=InnoDB");   // can we create tables?
            $pdo->exec("DROP TABLE `{$prefix}tp_install_test`");
            // Refuse to overwrite an existing installation's data.
            $has = $pdo->query("SHOW TABLES LIKE '".addslashes($prefix)."users'")->fetchColumn();
            if ($has && (int)$pdo->query("SELECT COUNT(*) FROM `{$prefix}users`")->fetchColumn() > 0) {
                TipsterFlash::set('error',"Tables with prefix “{$prefix}” already contain users. Choose a different table prefix so existing data is never overwritten.");
                tp_redirect(tp_url('install/2'));
            }
        } catch (\PDOException $e) {
            TipsterFlash::set('error', self::explainDbError($e, $host, $name, $user));
            tp_redirect(tp_url('install/2'));
        }
        $_SESSION['install_db'] = ['host'=>$host,'name'=>$name,'user'=>$user,'pass'=>$pass,'prefix'=>$prefix,'version'=>$ver];
        tp_redirect(tp_url('install/3'));
    }

    /* ── Step 3: site + admin + license (optional) ──────────────── */
    private static function processSite(): void {
        if (empty($_SESSION['install_db'])) tp_redirect(tp_url('install/2'));
        $siteName   = tp_post('site_name','Naval Stakes') ?: 'Naval Stakes';
        $adminName  = tp_post('admin_name','Admin') ?: 'Admin';
        $adminEmail = strtolower(trim(tp_post('admin_email')));
        $adminPass  = is_string($_POST['admin_pass'] ?? null) ? $_POST['admin_pass'] : '';
        $currency   = in_array($_POST['currency'] ?? '', ['GHS','NGN','KES','ZAR','USD','USDT'], true) ? $_POST['currency'] : 'GHS';
        $license    = strtoupper(trim(tp_post('license_key')));
        $_SESSION['install_form_site'] = ['site_name'=>$siteName,'admin_name'=>$adminName,'admin_email'=>$adminEmail,'currency'=>$currency,'license_key'=>$license];

        if (!filter_var($adminEmail, FILTER_VALIDATE_EMAIL)) { TipsterFlash::set('error','Please enter a valid admin email.'); tp_redirect(tp_url('install/3')); }
        if (strlen($adminPass) < 8) { TipsterFlash::set('error','Admin password must be at least 8 characters.'); tp_redirect(tp_url('install/3')); }
        if ($adminPass !== ($_POST['admin_pass2'] ?? '')) { TipsterFlash::set('error','Passwords do not match.'); tp_redirect(tp_url('install/3')); }

        $_SESSION['install_site'] = compact('siteName','adminName','adminEmail','adminPass','currency','license');
        tp_redirect(tp_url('install/4'));
    }

    /* ── Step 4: do the install ─────────────────────────────────── */
    private static function processInstall(): void {
        if (empty($_SESSION['install_db']) || empty($_SESSION['install_site'])) tp_redirect(tp_url('install/2'));
        $db = $_SESSION['install_db']; $site = $_SESSION['install_site'];
        $fail = function(string $msg) { TipsterFlash::set('error', $msg); tp_redirect(tp_url('install/4')); };

        $apiOverride = trim($_POST['zynkara_api'] ?? '');
        $keyOverride = trim($_POST['zynkara_public_key'] ?? '');
        $cfg = [
            'db_host'=>$db['host'],'db_name'=>$db['name'],'db_user'=>$db['user'],'db_pass'=>$db['pass'],'db_prefix'=>$db['prefix'],
            'app_key'=>bin2hex(random_bytes(32)),'debug'=>false,
        ];
        if ($apiOverride !== '' && preg_match('#^https?://#i', $apiOverride)) $cfg['zynkara_api'] = rtrim($apiOverride,'/');
        if ($keyOverride !== '') $cfg['zynkara_public_key'] = $keyOverride;
        $content = "<?php\n// Generated by the Naval Stakes installer on ".date('c')."\nreturn ".var_export($cfg, true).";\n";

        // Apply config in memory first so migrations run even before the file is written.
        foreach ($cfg as $k=>$v) TipsterConfig::set($k, $v);

        try {
            TipsterMigrator::run();
            TipsterDB::seedLeagues();

            $p = $db['prefix'];
            TipsterDB::insert("{$p}users", [
                'name'=>$site['adminName'],'username'=>TipsterAuth::uniqueUsername($site['adminEmail']),'email'=>$site['adminEmail'],'password'=>password_hash($site['adminPass'], PASSWORD_DEFAULT),
                'role'=>'admin','status'=>'active','wallet'=>0,'created_at'=>tp_now(),
            ]);
            $cron = bin2hex(random_bytes(16));
            foreach ([
                'site_name'=>$site['siteName'],'admin_email'=>$site['adminEmail'],'currency'=>$site['currency'],'win_rate'=>'78','hot_streak'=>'7',
                'price_daily'=>'5','price_weekly'=>'25','price_monthly'=>'75','emails_enabled'=>'1','free_tips_limit'=>'5',
                'cron_secret_key'=>$cron,'installed_at'=>tp_now(),'install_id'=>bin2hex(random_bytes(16)),'app_version'=>TIPSTER_VER,
            ] as $k=>$v) TipsterDB::setSetting($k, $v);
        } catch (\Throwable $e) {
            error_log('[tipster-install] '.$e->getMessage());
            $fail('Database setup failed: '.$e->getMessage().' — nothing was written to config/. You can safely retry.');
        }

        // Write config (atomic). If the server forbids it, show the file so it can be pasted by hand.
        $path = TIPSTER_ROOT.'/config/config.php';
        $tmp  = $path.'.tmp';
        $ok   = @file_put_contents($tmp, $content, LOCK_EX) !== false && @rename($tmp, $path);
        if (!$ok) { @unlink($tmp); $ok = @file_put_contents($path, $content, LOCK_EX) !== false; }
        if (!$ok) {
            $_SESSION['install_manual_config'] = $content;
            $fail('Could not write config/config.php. Fix the folder permission (755/775) and press Install again — or create the file manually with the content shown below.');
        }
        @chmod($path, 0640);

        // License (optional at install time — never blocks the install)
        $licenseMsg = '';
        TipsterConfig::load();
        if ($site['license'] !== '') {
            $r = TipsterLicense::activate($site['license'], TIPSTER_HOST);
            $licenseMsg = $r['success'] ? 'License activated.' : 'License not activated yet: '.$r['message'].' You can activate it later in Admin → License.';
        }

        @file_put_contents(TIPSTER_ROOT.'/storage/.installed', date('c'));
        $_SESSION['install_done'] = [
            'admin_email'=>$site['adminEmail'],'cron'=>$cron,'license_msg'=>$licenseMsg,
            'env'=>self::env(),
        ];
        unset($_SESSION['install_db'],$_SESSION['install_site'],$_SESSION['install_form_db'],$_SESSION['install_form_site'],$_SESSION['install_manual_config']);
        session_regenerate_id(true);
        tp_redirect(tp_url('install/done'));
    }
}
