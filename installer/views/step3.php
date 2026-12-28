<?php $f = $_SESSION['install_form_site'] ?? []; ?>
<h2>Your site &amp; admin account</h2>
<p>These can all be changed later in Admin → Settings.</p>
<form method="POST" action="<?php echo tp_url('install/3'); ?>" autocomplete="off">
  <?php echo TipsterCSRF::field(); ?>
  <div class="wz-row">
    <div class="wz-field"><label class="wz-label">Site name</label><input class="wz-input" name="site_name" value="<?php tp_e($f['site_name'] ?? 'Naval Stakes'); ?>" required></div>
    <div class="wz-field"><label class="wz-label">Currency</label>
      <select class="wz-input" name="currency"><?php foreach (['GHS'=>'GHS — Ghana Cedi','NGN'=>'NGN — Naira','KES'=>'KES — Shilling','ZAR'=>'ZAR — Rand','USD'=>'USD — Dollar','USDT'=>'USDT — Tether'] as $c=>$l): ?>
        <option value="<?php echo $c; ?>" <?php echo ($f['currency'] ?? 'GHS') === $c ? 'selected' : ''; ?>><?php echo $l; ?></option><?php endforeach; ?></select></div>
  </div>
  <div class="wz-row">
    <div class="wz-field"><label class="wz-label">Admin name</label><input class="wz-input" name="admin_name" value="<?php tp_e($f['admin_name'] ?? ''); ?>" required></div>
    <div class="wz-field"><label class="wz-label">Admin email</label><input class="wz-input" type="email" name="admin_email" value="<?php tp_e($f['admin_email'] ?? ''); ?>" required></div>
  </div>
  <div class="wz-row">
    <div class="wz-field"><label class="wz-label">Password <span style="text-transform:none;font-weight:400">(8+ chars)</span></label><input class="wz-input" type="password" name="admin_pass" minlength="8" required></div>
    <div class="wz-field"><label class="wz-label">Repeat password</label><input class="wz-input" type="password" name="admin_pass2" minlength="8" required></div>
  </div>
  <div class="wz-field">
    <label class="wz-label">License key <span style="text-transform:none;font-weight:400">(optional now)</span></label>
    <input class="wz-input" name="license_key" value="<?php tp_e($f['license_key'] ?? ''); ?>" placeholder="ZYN-XXXX-XXXX-XXXX-XXXX" style="font-family:var(--font-mono);text-transform:uppercase">
    <div style="font-size:12px;color:var(--white4);margin-top:6px">Domain: <?php tp_e(TIPSTER_HOST); ?> · You can skip this and activate later in Admin → License.<?php if (tp_is_local()): ?> Localhost runs in development mode without a license.<?php endif; ?></div>
  </div>
  <button type="submit" class="wz-btn">Continue</button>
  <a class="wz-btn wz-btn-outline" href="<?php echo tp_url('install/2'); ?>">Back</a>
</form>
