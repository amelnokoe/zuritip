<?php
if (!defined('TIPSTER_ROOT')) exit;

class TipsterAdmin {
    public static function dashboard(array $p = []): void {
        TipsterAuth::requireStaff();
        $prefix = TipsterConfig::get('db_prefix','tp_');
        $stats = [
            'tips_today'  => TipsterDB::val("SELECT COUNT(*) FROM `{$prefix}tips` WHERE DATE(published_at)=CURDATE()"),
            'tips_total'  => TipsterDB::val("SELECT COUNT(*) FROM `{$prefix}tips`"),
            'vip_members' => TipsterDB::val("SELECT COUNT(*) FROM `{$prefix}users` WHERE vip_expiry > NOW()"),
            'total_users' => TipsterDB::val("SELECT COUNT(*) FROM `{$prefix}users`"),
            'pending_tx'  => TipsterDB::val("SELECT COUNT(*) FROM `{$prefix}transactions` WHERE status='pending'"),
            'total_rev'   => TipsterDB::val("SELECT COALESCE(SUM(amount),0) FROM `{$prefix}transactions` WHERE status='completed' AND type='subscription'"),
        ];
        $today_tips = TipsterDB::rows("SELECT * FROM `{$prefix}tips` WHERE DATE(published_at)=CURDATE() ORDER BY kickoff ASC LIMIT 20");
        require TIPSTER_ROOT.'/templates/admin/dashboard.php';
    }

    public static function canvas(array $p = []): void {
        TipsterAuth::requirePerm('tips');
        $prefix  = TipsterConfig::get('db_prefix','tp_');
        $leagues = TipsterDB::rows("SELECT * FROM `{$prefix}leagues` ORDER BY region ASC, sort_order ASC");
        $today   = TipsterDB::rows("SELECT * FROM `{$prefix}tips` WHERE DATE(published_at)=CURDATE() ORDER BY kickoff ASC LIMIT 30");
        require TIPSTER_ROOT.'/templates/admin/canvas.php';
    }

    public static function page(array $params = []): void {
        TipsterAuth::requireStaff();
        $page = $params['page'] ?? 'dashboard';
        TipsterTwoFactor::enforce($page);
        if (isset(TipsterRoles::PAGES[$page]) && TipsterRoles::PAGES[$page] !== '') TipsterAuth::requirePerm(TipsterRoles::PAGES[$page]);
        switch ($page) {
            case 'transactions': self::transactions(); break;
            case 'members':      self::members();      break;
            case 'settings':     self::settings();     break;
            case 'license':      self::licensePage();  break;
            case 'audit':        self::auditPage();    break;
            case 'modules':      self::modulesPage();  break;
            case 'support':      TipsterSupport::page();   break;
            case 'support-file': TipsterSupport::file();   break;
            case 'system':       self::systemPage();       break;
            case 'backup-download': TipsterBackup::stream((string)tp_get('f')); break;
            case 'team':         self::teamPage();         break;
            case 'security':     TipsterTwoFactor::page(); break;
            case 'languages':    TipsterI18n::adminPage(); break;
            case 'seo':          TipsterSeo::adminPage();  break;
            case 'seo-export':   TipsterSeo::export(tp_get('what')); break;
            case 'cms':          TipsterCms::adminList();  break;
            case 'cms-edit':     TipsterCms::adminEdit();  break;
            case 'media':        TipsterCms::adminMedia(); break;
            case 'tips':         self::manageTips();   break;
            default: self::dashboard(); break;
        }
    }

    public static function handlePost(array $params = []): void {
        TipsterAuth::requireStaff();
        $page = $params['page'] ?? '';
        if ($page === 'settings') self::saveSettings();
        else self::page($params);
    }

    /* ── Transactions page ───────────────────────────── */
    private static function transactions(): void {
        $prefix = TipsterConfig::get('db_prefix','tp_');
        $status = tp_get('status','all');
        $where  = $status !== 'all' ? "WHERE t.status=?" : 'WHERE 1=1';
        $args   = $status !== 'all' ? [$status] : [];
        $txs = TipsterDB::rows(
            "SELECT t.*,u.name,u.email FROM `{$prefix}transactions` t 
             LEFT JOIN `{$prefix}users` u ON t.user_id=u.id 
             $where ORDER BY t.created_at DESC LIMIT 200", $args
        );
        require TIPSTER_ROOT.'/templates/admin/transactions.php';
    }

    /* ── Members page ────────────────────────────────── */
    private static function members(): void {
        $prefix = TipsterConfig::get('db_prefix','tp_');
        $filter = tp_get('filter','vip');
        $where  = $filter === 'vip' ? "WHERE vip_expiry > NOW()" : "WHERE 1=1";
        $users  = TipsterDB::rows("SELECT * FROM `{$prefix}users` $where ORDER BY created_at DESC LIMIT 200");
        require TIPSTER_ROOT.'/templates/admin/members.php';
    }

    /* ── Manage tips ─────────────────────────────────── */
    private static function manageTips(): void {
        $prefix = TipsterConfig::get('db_prefix','tp_');
        $tips   = TipsterDB::rows("SELECT * FROM `{$prefix}tips` ORDER BY published_at DESC LIMIT 2000");
        require TIPSTER_ROOT.'/templates/admin/tips.php';
    }

    /* ── Settings ────────────────────────────────────── */
    private static function settings(): void {
        $tab  = tp_get('tab','brand');
        $sets = TipsterDB::rows("SELECT * FROM `".TipsterConfig::get('db_prefix','tp_')."settings`");
        $cfg  = [];
        foreach ($sets as $s) $cfg[$s->key] = $s->value;
        require TIPSTER_ROOT.'/templates/admin/settings.php';
    }

    private static function saveSettings(): void {
        // handled by ajaxSaveSettings
        self::settings();
    }

    private static function licensePage(): void {
        $lic = TipsterLicense::current();
        require TIPSTER_ROOT.'/templates/admin/license.php';
    }

    private static function auditPage(): void {
        $p = TipsterConfig::get('db_prefix','tp_');
        $logs = TipsterDB::rows("SELECT a.*,u.email FROM `{$p}audit_log` a LEFT JOIN `{$p}users` u ON u.id=a.user_id ORDER BY a.id DESC LIMIT 200");
        require TIPSTER_ROOT.'/templates/admin/audit.php';
    }

    public static function ajaxLicenseActivate(): void {
        TipsterCSRF::verify(); TipsterAuth::requirePerm('license');
        $r = TipsterLicense::activate(tp_post('license_key'), TIPSTER_HOST);
        TipsterDB::audit('license.activate', $r['success'] ? 'ok' : ($r['message'] ?? 'failed'));
        tp_json($r);
    }
    public static function ajaxLicenseDeactivate(): void {
        TipsterCSRF::verify(); TipsterAuth::requirePerm('license');
        $r = TipsterLicense::deactivate();
        TipsterDB::audit('license.deactivate', $r['message'] ?? '');
        tp_json($r);
    }
    /** Settings → Brand: upload a logo file (JPG/PNG/GIF/WebP, max 5 MB) or remove it. */
    public static function ajaxLogo(): void {
        TipsterCSRF::verify(); TipsterAuth::requirePerm('settings');
        if (tp_post('remove') === '1') { TipsterDB::setSetting('logo_url', ''); TipsterDB::audit('settings.logo', 'removed'); tp_json(['success'=>true,'message'=>'Logo removed.','url'=>'']); }
        $r = TipsterCms::uploadImage();
        if (!empty($r['success'])) {
            $rel = ltrim(substr((string)$r['url'], strlen(tp_url(''))), '/');
            TipsterDB::setSetting('logo_url', $rel); TipsterDB::audit('settings.logo', $rel);
            $r = ['success'=>true,'message'=>'Logo uploaded and applied.','url'=>tp_url($rel),'path'=>$rel];
        }
        tp_json($r);
    }
    /** Image shown when the site is shared on social media: an upload, or (empty) the website logo. */
    public static function ajaxSocialImage(): void {
        TipsterCSRF::verify(); TipsterAuth::requirePerm('settings');
        if (tp_post('remove') !== '1') {
            $r = TipsterShare::saveSite($_FILES['file'] ?? []);
            if (empty($r['success'])) tp_json($r);
        } else TipsterDB::setSetting('seo_og_image', '');
        TipsterDB::audit('settings.social_image', TipsterDB::getSetting('seo_og_image',''));
        tp_json(['success'=>true,'message'=>tp_post('remove') === '1' ? 'Now using your website logo.' : 'Share image saved.','url'=>TipsterShare::siteImage()]);
    }
    public static function ajaxLicenseServer(): void {
        TipsterCSRF::verify(); TipsterAuth::requirePerm('license');
        $save = tp_post('mode') === 'save'; $r = TipsterLicense::connectServer((string)($_POST['url'] ?? ''), $save);
        if ($save && $r['success']) TipsterDB::audit('license.server', trim((string)($_POST['url'] ?? '')) ?: 'cleared');
        tp_json($r);
    }
    public static function ajaxLicenseRefresh(): void {
        TipsterCSRF::verify(); TipsterAuth::requirePerm('license');
        tp_json(TipsterLicense::refresh(true));
    }

    public static function teamPage(): void {
        $p = TipsterConfig::get('db_prefix','tp_'); $in = "'".implode("','", array_keys(TipsterRoles::all()))."'";
        $staff = TipsterDB::rows("SELECT id,name,email,role,status,totp_enabled FROM `{$p}users` WHERE role IN ({$in}) ORDER BY FIELD(role,'admin') DESC, name");
        require TIPSTER_ROOT.'/templates/admin/team.php';
    }
    public static function ajaxRoles(array $p = []): void {
        TipsterCSRF::verify(); TipsterAuth::requirePerm('roles'); $a = $p['action'] ?? '';
        if ($a === 'save') tp_json(TipsterRoles::saveCustom(tp_post('slug'), tp_post('label'), tp_post('description'), (array)($_POST['perms'] ?? [])));
        if ($a === 'delete') tp_json(TipsterRoles::deleteCustom(strtolower(tp_post('slug'))));
        tp_json(['success'=>false,'message'=>'Unknown action.'], 404);
    }
    public static function ajaxRole(): void {
        TipsterCSRF::verify(); TipsterAuth::requirePerm('roles');
        $p = TipsterConfig::get('db_prefix','tp_'); $uid = (int)tp_post('user_id');
        if (!$uid && tp_post('email') !== '') { $u = TipsterDB::row("SELECT id FROM `{$p}users` WHERE email=?", [strtolower(trim(tp_post('email')))]); if (!$u) tp_json(['success'=>false,'message'=>'No member with that email. They must register first.']); $uid = (int)$u->id; }
        tp_json(TipsterRoles::assign($uid, tp_post('role')));
    }

    /* ── System: backups, updates, health ─────────────── */
    public static function systemPage(): void {
        $backups = TipsterBackup::all(); $health = TipsterHealth::run();
        $cfg = ['auto'=>TipsterDB::getSetting('backup_auto','1'),'keep'=>(int)TipsterDB::getSetting('backup_keep',7),'interval'=>(int)TipsterDB::getSetting('backup_interval_hours',24)];
        $latest = TipsterDB::getSetting('update_latest',''); $checked = TipsterDB::getSetting('update_checked_at','');
        require TIPSTER_ROOT.'/templates/admin/system.php';
    }

    public static function ajaxSystem(array $p = []): void {
        TipsterCSRF::verify(); TipsterAuth::requirePerm('system');
        $a = $p['action'] ?? '';
        switch ($a) {
            case 'backup-create': tp_json(TipsterBackup::create(in_array(tp_post('type'),['db','full'],true) ? tp_post('type') : 'db', 'manual'));
            case 'backup-delete': tp_json(TipsterBackup::delete(tp_post('name')));
            case 'restore-db':    if (tp_post('confirm') !== 'RESTORE') tp_json(['success'=>false,'message'=>'Type RESTORE to confirm.']); tp_json(TipsterBackup::restoreDb(tp_post('name')));
            case 'restore-files': if (tp_post('confirm') !== 'RESTORE') tp_json(['success'=>false,'message'=>'Type RESTORE to confirm.']); tp_json(TipsterBackup::restoreFiles(tp_post('name')));
            case 'update-check':  tp_json(TipsterUpdater::check());
            case 'update-apply':  tp_json(TipsterUpdater::apply());
            case 'rollback':      tp_json(TipsterUpdater::rollback(tp_post('name')));
            case 'health':        tp_json(['success'=>true,'items'=>TipsterHealth::run()]);
            case 'backup-settings':
                TipsterDB::setSetting('backup_auto', tp_post('auto') === '1' ? '1' : '0');
                TipsterDB::setSetting('backup_keep', (string)max(1, min(60, (int)tp_post('keep'))));
                TipsterDB::setSetting('backup_interval_hours', (string)max(1, min(720, (int)tp_post('interval'))));
                TipsterDB::audit('backup.settings', ''); tp_json(['success'=>true,'message'=>'Saved.']);
        }
        tp_json(['success'=>false,'message'=>'Unknown action.'], 404);
    }
    /* ── Modules ─────────────────────────────────────── */
    public static function modulesPage(): void {
        $mods = TipsterModules::all(); $rows = [];
        foreach ($mods as $m) {
            $man = TipsterModules::manifest($m->slug) ?: [];
            $rows[] = ['row'=>$m,'man'=>$man,'state'=>TipsterModules::stateOf($m->slug),'backups'=>TipsterModulePackage::backups($m->slug)];
        }
        $lic = TipsterLicense::current();
        $canUnsigned = TipsterModulePackage::allowUnsigned();
        require TIPSTER_ROOT.'/templates/admin/modules.php';
    }

    public static function ajaxModules(array $p = []): void {
        TipsterCSRF::verify(); TipsterAuth::requirePerm('modules');
        $a = $p['action'] ?? ''; $slug = strtolower(tp_post('slug'));
        switch ($a) {
            case 'catalog': tp_json(TipsterMarket::catalog(tp_post('force') === '1'));
            case 'toggle':  tp_json(TipsterModules::setEnabled($slug, tp_post('on') === '1'));
            case 'market-install': tp_json(TipsterMarket::installFromMarket($slug));
            case 'market-buy':     tp_json(TipsterMarket::buy($slug, strtolower(trim(tp_post('email')))));
            case 'market-order':   tp_json(TipsterMarket::orderStatus(tp_post('reference'), $slug));
            case 'uninstall': tp_json(TipsterModulePackage::uninstall($slug, tp_post('purge') === '1'));
            case 'rollback':  tp_json(TipsterModulePackage::rollback($slug, tp_post('file')));
            case 'upload':
                $f = $_FILES['package'] ?? null;
                if (!$f || $f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) tp_json(['success'=>false,'message'=>'Upload failed (check upload_max_filesize in php.ini).']);
                if ($f['size'] > 30000000) tp_json(['success'=>false,'message'=>'Package is larger than 30 MB.']);
                $tmp = TipsterModulePackage::tmpDir().'/up-'.bin2hex(random_bytes(6)).'.zip';
                if (!move_uploaded_file($f['tmp_name'], $tmp)) tp_json(['success'=>false,'message'=>'Could not store the upload (storage/tmp not writable).']);
                $r = TipsterModulePackage::install($tmp, 'upload'); @unlink($tmp); tp_json($r);
        }
        tp_json(['success'=>false,'message'=>'Unknown action.'], 404);
    }
    /* ── AJAX: Save settings ─────────────────────────── */
    public static function ajaxSaveSettings(): void {
        TipsterCSRF::verify();
        TipsterAuth::requirePerm('settings');
        $allowed = [
            'site_name','logo_url','currency','trial_enabled','auto_results','feed_api_key',
            'price_daily','price_weekly','price_monthly',
            'pay_mode','paystack_public_key','paystack_secret_key',
            'pm_flutter_enabled','flutter_public_key','flutter_secret_key','flutter_webhook_secret',
            'pm_momo_enabled','pm_momo_number','pm_momo_name','pm_momo_note','pm_chipper_note','pm_eversend_note','google_enabled','google_client_id','google_client_secret',
            'pm_airtel_enabled','pm_airtel_number','pm_airtel_name',
            'pm_usdt_enabled','pm_usdt_address','pm_usdt_network',
            'pm_bank_enabled','pm_bank_details','pm_chipper_enabled','pm_chipper_number','pm_chipper_name','pm_chipper_steps','pm_eversend_enabled','pm_eversend_number','pm_eversend_name','pm_eversend_steps',
            'emails_enabled','admin_email','smtp_host','smtp_user','smtp_pass','smtp_port','smtp_from',
            'email_welcome_subject','email_welcome_body',
            'email_subscription_subject','email_subscription_body',
            'email_topup_confirmed_subject','email_topup_confirmed_body',
            'email_expiry_reminder_subject','email_expiry_reminder_body',
            'free_tips_limit','site_tagline','cron_secret_key','seo_title','seo_description','seo_keywords','seo_og_image','seo_robots_extra','ga_measurement_id','gsc_verification','pwa_theme_color','pwa_short_name',
        ];
        if (isset($_POST['pay_mode']) && !in_array($_POST['pay_mode'], ['manual','paystack','both'], true)) tp_json(['success'=>false,'message'=>'Choose how members pay.']);
        foreach ($allowed as $key) {
            if (array_key_exists($key, $_POST)) {
                if (in_array($key, ['google_client_secret','feed_api_key'], true) && trim((string)$_POST[$key]) === '') continue;   // write-only: blank keeps the saved secret
                if (is_string($_POST[$key])) TipsterDB::setSetting($key, trim($_POST[$key]));
            }
        }
        TipsterDB::audit('settings.save');
        tp_json(['success'=>true,'message'=>'Settings saved.']);
    }

    /* ── AJAX: Confirm transaction ───────────────────── */
    public static function ajaxConfirmTx(): void {
        TipsterCSRF::verify();
        TipsterAuth::requirePerm('transactions');
        $tid = intval($_POST['tx_id'] ?? 0);
        $p   = TipsterConfig::get('db_prefix','tp_');
        $tx  = TipsterDB::row("SELECT * FROM `{$p}transactions` WHERE id=?",[$tid]);
        if (!$tx || $tx->status !== 'pending') tp_json(['success'=>false,'message'=>'Not found or already processed.']);
        if (!TipsterPayment::completeTx($tx)) tp_json(['success'=>false,'message'=>'Already processed.']);
        TipsterDB::audit('tx.confirm', "tx #{$tid} amount {$tx->amount}");
        tp_json(['success'=>true,'message'=>'Wallet credited with '.TipsterAccess::symbol().number_format($tx->amount,2).'.']);
    }

    /* ── AJAX: Reject transaction ────────────────────── */
    public static function ajaxRejectTx(): void {
        TipsterCSRF::verify();
        TipsterAuth::requirePerm('transactions');
        $tid    = intval($_POST['tx_id'] ?? 0);
        $reason = tp_post('reason');
        $p      = TipsterConfig::get('db_prefix','tp_');
        $tx     = TipsterDB::row("SELECT * FROM `{$p}transactions` WHERE id=?",[$tid]);
        if (!$tx || $tx->status !== 'pending') tp_json(['success'=>false,'message'=>'Not found.']);
        TipsterDB::update("{$p}transactions",['status'=>'failed','notes'=>$reason?:'Rejected by admin'],['id'=>$tid]);
        TipsterDB::audit('tx.reject', "tx #{$tid}");
        // Notify user
        try {
            $user = TipsterDB::row("SELECT name,email FROM `{$p}users` WHERE id=?",[$tx->user_id]);
            if ($user) {
                $sym  = TipsterAccess::currency();
                $body = "Hi {$user->name},\n\nYour top-up of {$sym} {$tx->amount} has been rejected.".($reason?"\n\nReason: {$reason}":'')."\n\nContact support if you believe this is an error.";
                TipsterMailer::rawSend($user->email,'[Tipster] Top-Up Rejected',$body);
            }
        } catch (\Exception $e) {}
        tp_json(['success'=>true,'message'=>'Transaction rejected.']);
    }

    /* ── AJAX: Grant VIP ─────────────────────────────── */
    public static function ajaxGrantVip(): void {
        TipsterCSRF::verify();
        TipsterAuth::requirePerm('members');
        $uid  = intval($_POST['user_id'] ?? 0);
        $days = intval($_POST['days'] ?? 7);
        if (!$uid) tp_json(['success'=>false,'message'=>'Invalid user.']);
        if ($days < 1 || $days > 3650) tp_json(['success'=>false,'message'=>'Days must be between 1 and 3650.']);
        TipsterAccess::grantVip($uid, $days);
        TipsterDB::audit('vip.grant', "user #{$uid} {$days}d");
        tp_json(['success'=>true,'message'=>"VIP granted for {$days} days."]);
    }

    public static function ajaxRevokeVip(): void {
        TipsterCSRF::verify();
        TipsterAuth::requirePerm('members');
        $uid = intval($_POST['user_id'] ?? 0);
        if (!$uid) tp_json(['success'=>false,'message'=>'Invalid user.']);
        TipsterDB::update(TipsterConfig::get('db_prefix','tp_').'users', ['vip_expiry'=>null], ['id'=>$uid]);
        TipsterDB::audit('vip.revoke', "user #{$uid}");
        tp_json(['success'=>true,'message'=>'VIP removed.']);
    }

    /* ── AJAX: score feed ────────────────────────────── */
    public static function ajaxFeed(array $params = []): void {
        TipsterCSRF::verify();
        $action = $params['action'] ?? '';
        if ($action === 'fixtures') {
            TipsterAuth::requirePerm('tips');
            $date = tp_post('date');
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) tp_json(['success'=>false,'message'=>'Choose a date.']);
            if (!TipsterFeed::configured()) tp_json(['success'=>false,'message'=>'Add the score provider key in Settings, Scores, first.']);
            $list = TipsterFeed::byDate($date);
            if ($list === null) tp_json(['success'=>false,'message'=>TipsterFeed::lastError()]);
            $q = mb_strtolower(trim(tp_post('q')));
            if ($q !== '') $list = array_filter($list, static fn($f) => str_contains(mb_strtolower($f['home'].' '.$f['away'].' '.$f['league'].' '.$f['country']), $q));
            usort($list, static fn($x, $y) => $x['kickoff'] <=> $y['kickoff']);
            $out = array_map(static fn($f) => ['id'=>$f['id'],'home'=>$f['home'],'away'=>$f['away'],'league'=>trim($f['country'].' '.$f['league']),'kickoff'=>date('Y-m-d\\TH:i', $f['kickoff'])], array_slice(array_values($list), 0, 60));
            tp_json(['success'=>true,'fixtures'=>$out,'total'=>count($list)]);
        }
        TipsterAuth::requirePerm('settings');
        if ($action === 'test') tp_json(TipsterFeed::test());
        if ($action === 'run') { $msg = TipsterResults::run(); tp_json(['success'=>true,'message'=>TipsterFeed::lastError() ?: $msg]); }
        tp_json(['success'=>false,'message'=>'Unknown action.'], 404);
    }

    /* ── AJAX: Add wallet ────────────────────────────── */
    public static function ajaxAddWallet(): void {
        TipsterCSRF::verify();
        TipsterAuth::requirePerm('transactions');
        $uid = intval($_POST['user_id'] ?? 0);
        $amt = floatval($_POST['amount'] ?? 0);
        if (!$uid || $amt <= 0) tp_json(['success'=>false,'message'=>'Invalid.']);
        TipsterAccess::credit($uid, $amt);
        TipsterDB::audit('wallet.credit', "user #{$uid} {$amt}");
        $p = TipsterConfig::get('db_prefix','tp_');
        TipsterDB::insert("{$p}transactions",['user_id'=>$uid,'type'=>'topup','amount'=>$amt,'method'=>'admin','reference'=>'Manual credit','status'=>'completed','created_at'=>tp_now()]);
        tp_json(['success'=>true,'message'=>'Added '.TipsterAccess::symbol().$amt.'.']);
    }

    /* ── AJAX: Delete tip ────────────────────────────── */
    public static function ajaxDeleteTip(): void {
        TipsterCSRF::verify();
        TipsterAuth::requirePerm('tips');
        $id = intval($_POST['id'] ?? 0);
        if (!$id) tp_json(['success'=>false,'message'=>'Invalid ID.']);
        $p = TipsterConfig::get('db_prefix','tp_');
        $tip = TipsterDB::row("SELECT * FROM `{$p}tips` WHERE id=?", [$id]);
        if (!$tip) tp_json(['success'=>false,'message'=>'Tip not found.']);
        // Removing a tip after kickoff would change the public record.
        if (TipsterTips::started($tip)) tp_json(['success'=>false,'message'=>'This match has kicked off, so the tip stays on record. Mark it void instead.']);
        TipsterDB::delete("{$p}tips",['id'=>$id]);
        TipsterDB::audit('tip.delete', "tip #{$id} {$tip->home} vs {$tip->away}: {$tip->tip_val}");
        tp_json(['success'=>true,'message'=>'Tip deleted.']);
    }
}
