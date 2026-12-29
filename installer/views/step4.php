<?php $db = $_SESSION['install_db'] ?? []; $site = $_SESSION['install_site'] ?? []; ?>
<h2>Ready to install</h2>
<p>Review, then press Install. Tables are created, your admin account is added and the configuration file is written. Nothing existing is overwritten.</p>
<div class="cred-box">
  <div><span>Database</span><span><?php tp_e(($db['name'] ?? '').' @ '.($db['host'] ?? '')); ?></span></div>
  <div><span>MySQL version</span><span><?php tp_e($db['version'] ?? ''); ?></span></div>
  <div><span>Table prefix</span><span><?php tp_e($db['prefix'] ?? ''); ?></span></div>
  <div><span>Site</span><span><?php tp_e($site['siteName'] ?? ''); ?></span></div>
  <div><span>Admin</span><span><?php tp_e($site['adminEmail'] ?? ''); ?></span></div>
  <div><span>Address</span><span><?php tp_e(TIPSTER_URL); ?></span></div>
</div>
<?php if (!empty($_SESSION['install_manual_config'])): ?>
<div class="alert error">config/config.php could not be written automatically. Create it with exactly this content, then press Install again:</div>
<pre class="code"><?php tp_e($_SESSION['install_manual_config']); ?></pre>
<?php endif; ?>
<form method="POST" action="<?php echo tp_url('install/4'); ?>">
  <?php echo TipsterCSRF::field(); ?>
  <details><summary>Advanced: licensing server (KSN Studio staff / testing)</summary>
    <div class="wz-field" style="margin-top:12px"><label class="wz-label">License API URL</label><input class="wz-input" name="zynkara_api" placeholder="<?php tp_e(TipsterLicense::defaultApi()); ?>"></div>
    <div class="wz-field"><label class="wz-label">Server public key (base64)</label><input class="wz-input" name="zynkara_public_key" placeholder="leave empty to use the built-in key" style="font-family:var(--font-mono);font-size:12px"></div>
  </details>
  <button type="submit" class="wz-btn">Install Naval Stakes</button>
  <a class="wz-btn wz-btn-outline" href="<?php echo tp_url('install/3'); ?>">Back</a>
</form>
