<?php
if (!defined('TIPSTER_ROOT')) exit;

// The key is REQUIRED (the old code ran for anyone when no key had been saved).
$cronKey  = (string)TipsterDB::getSetting('cron_secret_key','');
$provided = tp_get('key');
if ($cronKey === '' || !hash_equals($cronKey, $provided)) { http_response_code(403); echo 'Forbidden'; exit; }

$log = [];
$p   = TipsterConfig::get('db_prefix','tp_');

// 1. VIP expiry reminders (users whose VIP ends tomorrow)
try {
    $tomorrow = date('Y-m-d', strtotime('+1 day'));
    $expiring = TipsterDB::rows("SELECT id FROM `{$p}users` WHERE DATE(vip_expiry)=?", [$tomorrow]);
    foreach ($expiring as $u) { try { TipsterMailer::sendExpiryReminder((int)$u->id); } catch (\Throwable $e) {} }
    $log[] = 'Expiry reminders: '.count($expiring);
} catch (\Throwable $e) { $log[] = 'Expiry reminder error: '.$e->getMessage(); }

// 2. Housekeeping
try { $log[] = 'Expired sessions removed: '.TipsterDB::query("DELETE FROM `{$p}sessions` WHERE expires_at < NOW()")->rowCount(); } catch (\Throwable $e) { $log[] = 'Session cleanup error'; }
try { TipsterDB::query("DELETE FROM `{$p}login_attempts` WHERE created_at < ?", [date('Y-m-d H:i:s', time()-86400)]); } catch (\Throwable $e) {}
try { TipsterDB::query("DELETE FROM `{$p}audit_log` WHERE created_at < ?", [date('Y-m-d H:i:s', time()-86400*365)]); } catch (\Throwable $e) {}

// Automatic results, only when the owner has switched it on
if (TipsterDB::getSetting('auto_results','0') === '1') { try { $log[] = 'Results: '.TipsterResults::run(); } catch (\Throwable $e) { $log[] = 'Results error: '.$e->getMessage(); } }

// 3. License re-validation (renews the signed token; weekly)
try { $r = TipsterLicense::refresh(false); $log[] = 'License: '.$r['message']; } catch (\Throwable $e) { $log[] = 'License refresh error'; }

try { TipsterModules::boot(); TipsterHooks::action('cron'); $log[] = 'Modules cron hooks ran.'; } catch (\Throwable $e) { $log[] = 'Module cron error'; }

try { $log[] = TipsterBackup::scheduled(); } catch (\Throwable $e) { $log[] = 'Backup error: '.$e->getMessage(); }
try { if (!TipsterDB::getSetting('update_checked_at','') || time() - strtotime(TipsterDB::getSetting('update_checked_at')) > 6*86400) { $u = TipsterUpdater::check(); $log[] = 'Update check: '.(!empty($u['available']) ? 'v'.$u['latest'].' available' : ($u['message'] ?? 'up to date')); } } catch (\Throwable $e) {}
TipsterDB::setSetting('cron_last_run', tp_now());

$log[] = 'Cron OK: '.date('Y-m-d H:i:s');
header('Content-Type: text/plain; charset=utf-8');
echo implode("\n", $log);
exit;
