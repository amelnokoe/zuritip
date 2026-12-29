<?php
$done = $_SESSION['install_done'] ?? [];
$cronUrl = tp_url('cron/run?key='.($done['cron'] ?? ''));
// Self-test: can the public web read config/ ?
$exposed = false;
if (function_exists('curl_init')) { $ch = curl_init(tp_url('config/config.php')); curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>4,CURLOPT_SSL_VERIFYPEER=>false,CURLOPT_NOBODY=>false]); $b = curl_exec($ch); $c = curl_getinfo($ch,CURLINFO_HTTP_CODE); curl_close($ch); $exposed = ($c === 200 && strpos((string)$b,'db_pass') !== false); }
?>
<div style="text-align:center;padding:6px 0 14px">
  <div style="color:var(--green);margin-bottom:10px"><?php echo tp_icon('circle-check', 56); ?></div>
  <h2>Installation complete</h2>
  <p>Naval Stakes is ready. Sign in with <strong><?php tp_e($done['admin_email'] ?? ''); ?></strong>.</p>
</div>
<?php if (!empty($done['license_msg'])): ?><div class="wz-tip"><?php tp_e($done['license_msg']); ?></div><?php endif; ?>
<div class="cred-box">
  <div><span>Website</span><span><?php tp_e(tp_url()); ?></span></div>
  <div><span>Admin</span><span><?php tp_e(tp_url('admin')); ?></span></div>
  <div><span>Post tips</span><span><?php tp_e(tp_url('canvas')); ?></span></div>
</div>
<ul class="check-list">
  <li><span class="ck <?php echo $exposed ? 'ck-err' : 'ck-ok'; ?>"><?php echo tp_icon($exposed ? 'x' : 'check', 13); ?></span><div>Configuration folder is <?php echo $exposed ? 'PUBLICLY READABLE' : 'protected from the web'; ?><?php if ($exposed): ?><small>Enable .htaccess (AllowOverride All) or ask your host — then reinstall. Your DB password is exposed.</small><?php endif; ?></div></li>
  <li><span class="ck ck-ok"><?php echo tp_icon('check', 13); ?></span><div>Installer is locked<small>It cannot run again while <code>storage/.installed</code> exists.</small></div></li>
</ul>
<details><summary>Set up the scheduled task (VIP expiry emails, license refresh)</summary>
  <p style="margin-top:10px;font-size:13px">cPanel → Cron Jobs → every 5 minutes, command:</p>
  <pre class="code">*/5 * * * * curl -s "<?php tp_e($cronUrl); ?>" &gt; /dev/null 2&gt;&amp;1</pre>
  <p style="font-size:12px;color:var(--white4)">XAMPP/localhost: skip this, or open the URL manually.</p>
</details>
<a class="wz-btn" style="display:block;text-align:center;text-decoration:none" href="<?php echo tp_url('auth?tab=login'); ?>">Sign in to admin</a>
