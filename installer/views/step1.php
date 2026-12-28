<?php $blocked = false; foreach ($req as $c) if ($c['required'] && !$c['ok']) $blocked = true; ?>
<h2>Server check</h2>
<p>Making sure this server can run Naval Stakes. Anything red must be fixed first — each item says how.</p>
<ul class="check-list">
<?php foreach ($req as $c): $cls = $c['ok'] ? 'ck-ok' : ($c['required'] ? 'ck-err' : 'ck-warn'); ?>
  <li><span class="ck <?php echo $cls; ?>"><?php echo tp_icon($c['ok'] ? 'check' : ($c['required'] ? 'x' : 'alert-triangle'), 13); ?></span>
    <div><?php tp_e($c['label']); ?><?php if (!$c['ok'] && $c['fix']): ?><small><?php tp_e($c['fix']); ?></small><?php endif; ?></div></li>
<?php endforeach; ?>
</ul>
<?php if ($envName === 'xampp'): ?>
<div class="wz-tip"><strong>XAMPP tip:</strong> start <em>Apache</em> and <em>MySQL</em> in the XAMPP Control Panel. The default database login is user <code>root</code> with an empty password — the installer can create the database for you.</div>
<?php elseif ($envName === 'cpanel'): ?>
<div class="wz-tip"><strong>cPanel tip:</strong> first create a database and a user in <em>MySQL® Databases</em>, then add the user to the database with <em>ALL PRIVILEGES</em>. cPanel prefixes both names with your account name (e.g. <code>myacct_tips</code>).</div>
<?php endif; ?>
<form method="POST" action="<?php echo tp_url('install/1'); ?>">
  <?php echo TipsterCSRF::field(); ?>
  <button type="submit" class="wz-btn"><?php echo $blocked ? 'Re-check' : 'Continue'; ?></button>
</form>
