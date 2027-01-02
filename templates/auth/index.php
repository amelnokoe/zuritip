<?php
if (!defined('TIPSTER_ROOT')) exit;
if (TipsterAuth::isLoggedIn()) { tp_redirect(tp_url('account')); return; }
require TIPSTER_ROOT.'/templates/partials/header.php';
$google = TipsterGoogle::enabled();
$errs = [
  'google_cancelled'=>'Google sign-in was cancelled.', 'google_state'=>'That Google sign-in expired. Please try again.',
  'google_failed'=>'Google sign-in failed. Please try again or use your username and password.',
  'google_unverified'=>'Your Google email address is not verified, so it cannot be used to sign in.',
  'google_blocked'=>'This account is not active. Please contact support.', 'google_off'=>'Google sign-in is not available on this site.',
  'google_throttled'=>'Too many attempts. Please wait a few minutes.',
];
$gErr = $errs[(string)tp_get('err','')] ?? '';
$gBtn = function (string $label) { ?>
  <a class="pa-google" href="<?php tp_e(tp_url('auth/google')); ?>">
    <svg width="18" height="18" viewBox="0 0 48 48" aria-hidden="true"><path fill="#EA4335" d="M24 9.5c3.5 0 6.6 1.2 9.1 3.6l6.8-6.8C35.9 2.4 30.4 0 24 0 14.6 0 6.5 5.4 2.6 13.2l7.9 6.1C12.4 13.6 17.7 9.5 24 9.5z"/><path fill="#4285F4" d="M46.5 24.5c0-1.6-.1-3.1-.4-4.5H24v9h12.7c-.6 3-2.3 5.5-4.8 7.2l7.6 5.9c4.4-4.1 7-10.1 7-17.6z"/><path fill="#FBBC05" d="M10.5 28.7a14.5 14.5 0 0 1 0-9.4l-7.9-6.1a24 24 0 0 0 0 21.6l7.9-6.1z"/><path fill="#34A853" d="M24 48c6.5 0 11.9-2.1 15.9-5.8l-7.6-5.9c-2.1 1.4-4.9 2.3-8.3 2.3-6.3 0-11.6-4.1-13.5-9.8l-7.9 6.1C6.5 42.6 14.6 48 24 48z"/></svg>
    <span><?php echo htmlspecialchars($label, ENT_QUOTES, "UTF-8"); ?></span>
  </a>
  <div class="pa-or"><span><?php tp_et('or'); ?></span></div>
<?php };
?>
<div class="tp-auth-wrap">
  <div class="tp-auth-box pa-box">
    <div class="pa-logo"><img src="<?php tp_e(tp_logo_url()); ?>" alt="Naval Stakes" style="height:72px;width:auto"></div>

    <!-- LOGIN -->
    <div class="tp-auth-panel pa-card" id="tp-panel-login">
      <h1 class="pa-h"><?php tp_et('Log in to your account'); ?></h1>
      <p class="pa-sub"><?php tp_et('Welcome back. Enter your username and password.'); ?></p>
      <?php if ($gErr): ?><div class="tp-alert error" style="display:block;margin:0 0 14px"><?php echo tp_icon('circle-x', 14); ?> <?php tp_e($gErr); ?></div><?php endif; ?>
      <?php if ($google) $gBtn(tp_t('Continue with Google')); ?>
      <form id="tp-login-form" novalidate>
        <?php echo TipsterCSRF::field(); ?>
        <div class="pa-field"><label for="login-user"><?php tp_et('Username'); ?></label><input class="pa-input" id="login-user" type="text" placeholder="<?php tp_et('Username or email'); ?>" required autocomplete="username" autocapitalize="none" spellcheck="false"></div>
        <div class="pa-field"><label for="login-pass"><?php tp_et('Password'); ?></label>
          <div class="tp-pass-row"><input class="pa-input" id="login-pass" type="password" placeholder="<?php tp_et('Your password'); ?>" required autocomplete="current-password"><button type="button" class="tp-pass-toggle" aria-label="<?php tp_et('Show password'); ?>"><?php echo tp_icon('eye', 18); ?></button></div>
        </div>
        <label class="pa-check"><input type="checkbox" id="login-rem"> <span><?php tp_et('Remember me'); ?></span></label>
        <p class="pa-forgot"><a href="<?php echo tp_url('reset-password'); ?>"><?php tp_et('Forgot password?'); ?></a></p>
        <button type="submit" class="pa-btn" id="tp-login-btn"><?php tp_et('Log in'); ?></button>
        <div id="tp-login-msg" class="tp-alert" style="display:none"></div>
      </form>
      <p class="pa-switch"><?php tp_et("Don't have an account?"); ?> <a href="?tab=register" data-auth-tab="register"><?php tp_et('Sign up'); ?></a></p>
      <p style="text-align:center;font-size:11px;opacity:.65;margin:14px 0 0"><?php tp_e(tp_brand()); ?></p>
    </div>

    <!-- REGISTER -->
    <div class="tp-auth-panel pa-card" id="tp-panel-register" style="display:none">
      <h1 class="pa-h"><?php tp_et('Create your account'); ?></h1>
      <p class="pa-sub"><?php tp_et('Pick a username and password to get started.'); ?></p>
      <?php if ($google) $gBtn(tp_t('Sign up with Google')); ?>
      <form id="tp-reg-form" novalidate>
        <?php echo TipsterCSRF::field(); ?>
        <div class="pa-field"><label for="reg-user"><?php tp_et('Username'); ?></label><input class="pa-input" id="reg-user" type="text" placeholder="e.g. smartpunter" required autocomplete="username" autocapitalize="none" spellcheck="false" maxlength="24"><small class="pa-hint"><?php tp_et('3–24 characters: letters, numbers, _ or .'); ?></small></div>
        <div class="pa-field"><label for="reg-email"><?php tp_et('Email address'); ?></label><input class="pa-input" id="reg-email" type="email" placeholder="you@email.com" required autocomplete="email"></div>
        <div class="pa-field"><label for="reg-phone"><?php tp_et('Phone number'); ?></label><input class="pa-input" id="reg-phone" type="tel" placeholder="0241234567" autocomplete="tel"<?php echo TipsterSms::phoneRequired() ? ' required' : ''; ?>></div>
        <label class="pa-check"><input type="checkbox" id="reg-sms"> <span><?php tp_et('Send me SMS alerts about predictions and results'); ?></span></label>
        <div class="pa-field"><label for="reg-pass"><?php tp_et('Password'); ?></label>
          <div class="tp-pass-row"><input class="pa-input" id="reg-pass" type="password" placeholder="<?php tp_et('At least 8 characters'); ?>" required autocomplete="new-password"><button type="button" class="tp-pass-toggle" aria-label="<?php tp_et('Show password'); ?>"><?php echo tp_icon('eye', 18); ?></button></div>
          <div class="tp-pass-strength"><div class="tp-pass-fill" style="width:0%"></div></div>
          <small class="pa-hint"><?php tp_et('Strength'); ?>: <span id="pass-str-lbl"></span></small>
        </div>
        <button type="submit" class="pa-btn" id="tp-reg-btn"><?php tp_et('Create account'); ?></button>
        <div id="tp-reg-msg" class="tp-alert" style="display:none"></div>
      </form>
      <p class="pa-switch"><?php tp_et('Already have an account?'); ?> <a href="?tab=login" data-auth-tab="login"><?php tp_et('Log in'); ?></a></p>
      <p style="text-align:center;font-size:11px;opacity:.65;margin:14px 0 0"><?php tp_e(tp_brand()); ?></p>
    </div>
  </div>
</div>
<?php require TIPSTER_ROOT.'/templates/partials/footer.php'; ?>
