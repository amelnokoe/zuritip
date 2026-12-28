<?php
if (!defined('TIPSTER_ROOT')) exit;

/**
 * Versioned, idempotent schema migrations.
 * Each statement runs on its own so a failure is reported (the old installer ran one
 * multi-statement exec() that silently ignored errors after the first statement).
 * Existing installs (v4.0.0) are detected and upgraded without touching their data.
 */
class TipsterMigrator {
    const LATEST = 10;

    public static function run(): void {
        $pdo = TipsterDB::pdo();
        $p   = TipsterConfig::get('db_prefix', 'tp_');

        $pdo->exec("CREATE TABLE IF NOT EXISTS `{$p}settings` (`key` varchar(120) NOT NULL, `value` longtext, PRIMARY KEY (`key`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $cur = (int)TipsterDB::getSetting('db_version', 0);
        if ($cur >= self::LATEST) return;

        $lockName = 'tp_migrate_'.md5($p.TipsterConfig::get('db_name',''));
        $got = (int)$pdo->query("SELECT GET_LOCK('".$lockName."', 10)")->fetchColumn();
        try {
            $cur = (int)TipsterDB::getSetting('db_version', 0);   // re-read after lock
            // Safety net: snapshot the database before changing an existing install's schema.
            if ($cur >= 1 && class_exists('TipsterBackup') && defined('TIPSTER_STORAGE')) {
                try { $b = TipsterBackup::create('db', 'pre-migration'); if (!$b['success']) error_log('[tipster] pre-migration backup failed: '.$b['message']); }
                catch (\Throwable $e) { error_log('[tipster] pre-migration backup error: '.$e->getMessage()); }
            }
            for ($v = $cur + 1; $v <= self::LATEST; $v++) {
                foreach (self::statements($v, $p) as $sql) {
                    try { $pdo->exec($sql); }
                    catch (\PDOException $e) {
                        // Tolerate "already exists" style errors (duplicate column / key) for re-runs.
                        $c = (string)($e->errorInfo[1] ?? '');
                        if (in_array($c, ['1060','1061','1050','1091'], true)) continue;
                        throw new \RuntimeException("Migration v{$v} failed: ".$e->getMessage()."\nSQL: ".substr($sql,0,200));
                    }
                }
                TipsterDB::setSetting('db_version', (string)$v);
            }
        } finally {
            if ($got) $pdo->query("SELECT RELEASE_LOCK('".$lockName."')");
        }
    }

    private static function statements(int $v, string $p): array {
        $E = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4';
        if ($v === 1) return [
"CREATE TABLE IF NOT EXISTS `{$p}users` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT, `name` varchar(120) NOT NULL, `email` varchar(255) NOT NULL,
  `phone` varchar(40) DEFAULT NULL, `password` varchar(255) NOT NULL, `role` varchar(30) NOT NULL DEFAULT 'member',
  `status` varchar(20) NOT NULL DEFAULT 'active', `wallet` decimal(12,2) NOT NULL DEFAULT 0.00,
  `vip_expiry` datetime DEFAULT NULL, `token` varchar(64) DEFAULT NULL, `token_expiry` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL, PRIMARY KEY (`id`), UNIQUE KEY `email` (`email`)) $E",
"CREATE TABLE IF NOT EXISTS `{$p}sessions` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT, `user_id` bigint(20) NOT NULL, `token` varchar(64) NOT NULL,
  `ip` varchar(45) DEFAULT NULL, `ua` varchar(255) DEFAULT NULL, `expires_at` datetime NOT NULL, `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`), UNIQUE KEY `token` (`token`), KEY `user_id` (`user_id`)) $E",
"CREATE TABLE IF NOT EXISTS `{$p}tips` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT, `home` varchar(120) NOT NULL, `away` varchar(120) NOT NULL,
  `league` varchar(120) DEFAULT NULL, `league_id` int(11) DEFAULT NULL, `sport` varchar(30) NOT NULL DEFAULT 'football',
  `tip_val` varchar(120) NOT NULL, `odds` decimal(6,2) NOT NULL DEFAULT 1.00, `kickoff` datetime DEFAULT NULL,
  `access` varchar(10) NOT NULL DEFAULT 'free', `result` varchar(20) NOT NULL DEFAULT 'pending',
  `home_score` tinyint DEFAULT NULL, `away_score` tinyint DEFAULT NULL, `confidence` tinyint DEFAULT NULL,
  `stake` varchar(10) DEFAULT 'medium', `is_banker` tinyint(1) NOT NULL DEFAULT 0, `booking_code` varchar(120) DEFAULT NULL,
  `posted_by` bigint(20) DEFAULT NULL, `published_at` datetime NOT NULL,
  PRIMARY KEY (`id`), KEY `access` (`access`), KEY `result` (`result`), KEY `kickoff` (`kickoff`)) $E",
"CREATE TABLE IF NOT EXISTS `{$p}transactions` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT, `user_id` bigint(20) NOT NULL, `type` varchar(30) NOT NULL DEFAULT 'topup',
  `plan_id` varchar(60) DEFAULT NULL, `amount` decimal(12,2) NOT NULL DEFAULT 0.00, `method` varchar(60) NOT NULL DEFAULT '',
  `reference` varchar(255) DEFAULT NULL, `gateway_ref` varchar(255) DEFAULT NULL, `status` varchar(20) NOT NULL DEFAULT 'pending',
  `notes` text DEFAULT NULL, `meta` longtext DEFAULT NULL, `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`), KEY `user_id` (`user_id`), KEY `status` (`status`)) $E",
"CREATE TABLE IF NOT EXISTS `{$p}leagues` (
  `id` int(11) NOT NULL AUTO_INCREMENT, `name` varchar(120) NOT NULL, `slug` varchar(120) NOT NULL,
  `region` varchar(80) DEFAULT NULL, `sport` varchar(30) NOT NULL DEFAULT 'football', `sort_order` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`), UNIQUE KEY `slug` (`slug`)) $E",
"CREATE TABLE IF NOT EXISTS `{$p}license` (
  `id` int(11) NOT NULL AUTO_INCREMENT, `key` varchar(64) NOT NULL, `type` varchar(20) NOT NULL DEFAULT 'standard',
  `domain` varchar(255) DEFAULT NULL, `activated_at` datetime DEFAULT NULL, `expires_at` datetime DEFAULT NULL,
  `status` varchar(20) NOT NULL DEFAULT 'inactive', `meta` longtext DEFAULT NULL,
  PRIMARY KEY (`id`), UNIQUE KEY `key` (`key`)) $E",
        ];

        if ($v === 2) return [
            // v4.1 licensing: signed token from the KSN Studio licensing server
            "ALTER TABLE `{$p}license` MODIFY `key` varchar(64) NOT NULL",
            "ALTER TABLE `{$p}license` ADD COLUMN `token` text DEFAULT NULL",
            "ALTER TABLE `{$p}license` ADD COLUMN `install_id` varchar(64) DEFAULT NULL",
            "ALTER TABLE `{$p}license` ADD COLUMN `last_check` datetime DEFAULT NULL",
            "ALTER TABLE `{$p}license` ADD COLUMN `grace_until` datetime DEFAULT NULL",
            "ALTER TABLE `{$p}transactions` ADD KEY `reference` (`reference`(100))",
            "CREATE TABLE IF NOT EXISTS `{$p}login_attempts` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT, `ip` varchar(45) NOT NULL, `email` varchar(255) DEFAULT NULL,
  `created_at` datetime NOT NULL, PRIMARY KEY (`id`), KEY `ip` (`ip`), KEY `created_at` (`created_at`)) $E",
            "CREATE TABLE IF NOT EXISTS `{$p}audit_log` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT, `user_id` bigint(20) DEFAULT NULL, `action` varchar(80) NOT NULL,
  `detail` text DEFAULT NULL, `ip` varchar(45) DEFAULT NULL, `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`), KEY `action` (`action`), KEY `created_at` (`created_at`)) $E",
        ];
        if ($v === 3) return [
            // v4.2 module system
            "CREATE TABLE IF NOT EXISTS `{$p}modules` (
  `slug` varchar(60) NOT NULL, `name` varchar(120) NOT NULL, `version` varchar(30) NOT NULL DEFAULT '0',
  `status` varchar(20) NOT NULL DEFAULT 'disabled', `signed` tinyint(1) NOT NULL DEFAULT 0, `source` varchar(20) NOT NULL DEFAULT 'upload',
  `settings` longtext DEFAULT NULL, `last_error` text DEFAULT NULL, `installed_at` datetime NOT NULL, `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`slug`)) $E",
        ];
        if ($v === 4) return [
            // v4.3 CMS
            "CREATE TABLE IF NOT EXISTS `{$p}cms_pages` (
  `id` int(11) NOT NULL AUTO_INCREMENT, `type` varchar(10) NOT NULL DEFAULT 'page', `slug` varchar(160) NOT NULL, `title` varchar(255) NOT NULL,
  `body` longtext DEFAULT NULL, `excerpt` varchar(300) DEFAULT NULL, `status` varchar(12) NOT NULL DEFAULT 'draft',
  `seo_title` varchar(160) DEFAULT NULL, `seo_description` varchar(320) DEFAULT NULL, `og_image` varchar(500) DEFAULT NULL, `noindex` tinyint(1) NOT NULL DEFAULT 0,
  `in_nav` tinyint(1) NOT NULL DEFAULT 0, `in_footer` tinyint(1) NOT NULL DEFAULT 0, `sort_order` int(11) NOT NULL DEFAULT 0,
  `author_id` bigint(20) DEFAULT NULL, `published_at` datetime DEFAULT NULL, `created_at` datetime NOT NULL, `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`), UNIQUE KEY `type_slug` (`type`,`slug`), KEY `status` (`status`)) $E",
            "CREATE TABLE IF NOT EXISTS `{$p}cms_revisions` (
  `id` int(11) NOT NULL AUTO_INCREMENT, `page_id` int(11) NOT NULL, `title` varchar(255) NOT NULL, `body` longtext DEFAULT NULL,
  `user_id` bigint(20) DEFAULT NULL, `created_at` datetime NOT NULL, PRIMARY KEY (`id`), KEY `page_id` (`page_id`)) $E",
            "CREATE TABLE IF NOT EXISTS `{$p}cms_media` (
  `id` int(11) NOT NULL AUTO_INCREMENT, `filename` varchar(255) NOT NULL, `orig_name` varchar(160) DEFAULT NULL, `mime` varchar(60) DEFAULT NULL,
  `size` int(11) DEFAULT 0, `width` int(11) DEFAULT 0, `height` int(11) DEFAULT 0, `alt` varchar(200) DEFAULT NULL, `created_at` datetime NOT NULL, PRIMARY KEY (`id`)) $E",
            // Starter legal/contact pages so the footer has no dead links. noindex until the owner edits them.
            "INSERT IGNORE INTO `{$p}cms_pages` (`type`,`slug`,`title`,`body`,`status`,`noindex`,`in_footer`,`sort_order`,`published_at`,`created_at`,`updated_at`) VALUES
 ('page','terms','Terms','# Terms\n\nReplace this text with your own terms of service. Tips are opinions, not guarantees.','published',1,1,10,NOW(),NOW(),NOW()),
 ('page','privacy','Privacy','# Privacy\n\nReplace this text with your privacy policy: what data you collect, why, and how users can contact you.','published',1,1,20,NOW(),NOW(),NOW()),
 ('page','responsible-gambling','Responsible Gambling','# Responsible Gambling\n\nBetting involves risk. Only stake what you can afford to lose. Replace this text with local help-line details.','published',1,1,30,NOW(),NOW(),NOW()),
 ('page','contact','Contact','# Contact\n\nReplace this text with your email, phone or WhatsApp details.','published',1,1,40,NOW(),NOW(),NOW())",
        ];
        if ($v === 5) return [
            // v4.7 advanced SEO
            "ALTER TABLE `{$p}cms_pages` ADD COLUMN `focus_keyword` varchar(120) DEFAULT NULL",
            "ALTER TABLE `{$p}cms_pages` ADD COLUMN `canonical_url` varchar(500) DEFAULT NULL",
            "ALTER TABLE `{$p}cms_pages` ADD COLUMN `seo_score` tinyint(4) DEFAULT NULL",
            "CREATE TABLE IF NOT EXISTS `{$p}seo_redirects` (
  `id` int(11) NOT NULL AUTO_INCREMENT, `from_path` varchar(255) NOT NULL, `to_url` varchar(600) DEFAULT NULL, `code` smallint(6) NOT NULL DEFAULT 301,
  `hits` int(11) NOT NULL DEFAULT 0, `created_at` datetime NOT NULL, PRIMARY KEY (`id`), UNIQUE KEY `from_path` (`from_path`)) $E",
            "CREATE TABLE IF NOT EXISTS `{$p}seo_404` (
  `id` int(11) NOT NULL AUTO_INCREMENT, `path` varchar(255) NOT NULL, `hits` int(11) NOT NULL DEFAULT 1, `referrer` varchar(255) DEFAULT NULL,
  `first_seen` datetime NOT NULL, `last_seen` datetime NOT NULL, PRIMARY KEY (`id`), UNIQUE KEY `path` (`path`), KEY `last_seen` (`last_seen`)) $E",
        ];
        if ($v === 6) return [
            // v4.9 two-factor + custom roles
            "ALTER TABLE `{$p}users` ADD COLUMN `totp_secret` text DEFAULT NULL",
            "ALTER TABLE `{$p}users` ADD COLUMN `totp_enabled` tinyint(1) NOT NULL DEFAULT 0",
            "ALTER TABLE `{$p}users` ADD COLUMN `totp_last` bigint(20) NOT NULL DEFAULT 0",
            "ALTER TABLE `{$p}users` ADD COLUMN `totp_recovery` text DEFAULT NULL",
            "ALTER TABLE `{$p}users` ADD COLUMN `auth_epoch` int(11) NOT NULL DEFAULT 0",
            "CREATE TABLE IF NOT EXISTS `{$p}roles` (
  `slug` varchar(30) NOT NULL, `label` varchar(60) NOT NULL, `description` varchar(255) DEFAULT NULL, `perms` text NOT NULL, `created_at` datetime NOT NULL, PRIMARY KEY (`slug`)) $E",
        ];
        if ($v === 7) return [
            // v4.10 username sign-in + Google sign-in (existing members keep email login; username stays empty for them)
            "ALTER TABLE `{$p}users` ADD COLUMN `username` varchar(32) DEFAULT NULL",
            "ALTER TABLE `{$p}users` ADD UNIQUE KEY `username` (`username`)",
            "ALTER TABLE `{$p}users` ADD COLUMN `google_id` varchar(64) DEFAULT NULL",
            "ALTER TABLE `{$p}users` ADD UNIQUE KEY `google_id` (`google_id`)",
        ];
        if ($v === 8) return [
            // v4.14 per-tipster social sharing image
            "ALTER TABLE `{$p}users` ADD COLUMN `share_image` varchar(64) DEFAULT NULL",
        ];
        if ($v === 9) return array_merge([
            // password reset links, the site's own address for them, and the pages the app links to
            "CREATE TABLE IF NOT EXISTS `{$p}user_tokens` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT, `user_id` bigint(20) NOT NULL, `purpose` varchar(10) NOT NULL, `token_hash` varchar(64) NOT NULL,
  `expires_at` datetime NOT NULL, PRIMARY KEY (`id`), UNIQUE KEY `token_hash` (`token_hash`), KEY `user_id` (`user_id`)) $E",
            "INSERT IGNORE INTO `{$p}settings` (`key`,`value`) VALUES ('site_url', ".TipsterDB::pdo()->quote(TIPSTER_URL).")",
        ], TipsterPages::seedSql(TipsterDB::pdo(), $p));
        if ($v === 10) return [
            // score feed, account links; scores no longer stop at 127, email confirmation
            "ALTER TABLE `{$p}tips` MODIFY `home_score` smallint DEFAULT NULL",
            "ALTER TABLE `{$p}tips` MODIFY `away_score` smallint DEFAULT NULL",
            "ALTER TABLE `{$p}tips` ADD COLUMN `fixture_id` bigint(20) DEFAULT NULL",
            "ALTER TABLE `{$p}tips` ADD COLUMN `market` varchar(30) DEFAULT NULL",
            "ALTER TABLE `{$p}tips` ADD COLUMN `pick_side` varchar(10) DEFAULT NULL",
            "ALTER TABLE `{$p}tips` ADD COLUMN `line` decimal(5,2) DEFAULT NULL",
            "ALTER TABLE `{$p}tips` ADD COLUMN `settled_by` varchar(10) DEFAULT NULL",
            "ALTER TABLE `{$p}users` ADD COLUMN `email_verified_at` datetime DEFAULT NULL",
        ];
        return [];
    }
}
