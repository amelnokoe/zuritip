<?php $f = $_SESSION['install_form_db'] ?? []; $isX = $envName === 'xampp'; ?>
<h2>Database</h2>
<p>We'll test the connection first. If the database doesn't exist and your MySQL user is allowed to create one (XAMPP), it is created automatically.</p>
<form method="POST" action="<?php echo tp_url('install/2'); ?>" autocomplete="off">
  <?php echo TipsterCSRF::field(); ?>
  <div class="wz-row">
    <div class="wz-field"><label class="wz-label" for="h">Host</label><input id="h" class="wz-input" name="db_host" value="<?php tp_e($f['host'] ?? 'localhost'); ?>" required></div>
    <div class="wz-field"><label class="wz-label" for="p">Table prefix</label><input id="p" class="wz-input" name="db_prefix" value="<?php tp_e($f['prefix'] ?? 'tp_'); ?>"></div>
  </div>
  <div class="wz-field"><label class="wz-label" for="n">Database name</label><input id="n" class="wz-input" name="db_name" value="<?php tp_e($f['name'] ?? ($isX ? 'tipster_pro' : '')); ?>" placeholder="<?php echo $isX ? 'tipster_pro' : 'cpuser_tipster'; ?>" required></div>
  <div class="wz-row">
    <div class="wz-field"><label class="wz-label" for="u">Database user</label><input id="u" class="wz-input" name="db_user" value="<?php tp_e($f['user'] ?? ($isX ? 'root' : '')); ?>" required></div>
    <div class="wz-field"><label class="wz-label" for="w">Password</label><input id="w" class="wz-input" type="password" name="db_pass" placeholder="<?php echo $isX ? '(empty on XAMPP)' : ''; ?>"></div>
  </div>
  <button type="submit" class="wz-btn">Test connection &amp; continue</button>
  <a class="wz-btn wz-btn-outline" href="<?php echo tp_url('install/1'); ?>">Back</a>
</form>
