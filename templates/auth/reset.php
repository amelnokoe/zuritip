<?php if (!defined('TIPSTER_ROOT')) exit;
$token = (string)tp_get('token'); $mode = $token === '' ? 'forgot' : (TipsterAccounts::lookup($token, 'reset') ? 'reset' : 'expired');
$tp_page = ['title'=>'Reset password', 'noindex'=>true];
require TIPSTER_ROOT.'/templates/partials/header.php'; ?>
<section class="tp-section" style="max-width:460px;margin:0 auto">
  <div class="tp-card">
    <div class="tp-card-title"><?php echo tp_icon('key-round', 16); ?> <?php tp_et($mode === 'reset' ? 'Choose a new password' : 'Reset your password'); ?></div>
    <?php if ($mode === 'expired'): ?>
      <p style="margin-bottom:14px">This link has expired or was already used.</p>
      <a class="tp-btn tp-btn-gold" href="<?php echo tp_url('reset-password'); ?>">Ask for a new link</a>
    <?php else: ?>
      <form id="tp-reset-form" style="display:grid;gap:12px">
        <?php echo TipsterCSRF::field(); ?>
        <?php if ($mode === 'reset'): ?>
          <input type="hidden" name="token" value="<?php tp_e($token); ?>">
          <label>New password<input class="tp-input" type="password" name="password" minlength="8" required autocomplete="new-password" style="display:block;width:100%;margin-top:6px"></label>
        <?php else: ?>
          <label>Email<input class="tp-input" type="email" name="email" required autocomplete="email" style="display:block;width:100%;margin-top:6px"></label>
        <?php endif; ?>
        <button type="submit" class="tp-btn tp-btn-gold"><?php echo $mode === 'reset' ? 'Save password' : 'Send reset link'; ?></button>
        <div id="tp-reset-msg" role="status" style="font-size:13px"></div>
      </form>
      <script>
      document.getElementById('tp-reset-form').addEventListener('submit',function(e){
        e.preventDefault(); var m=document.getElementById('tp-reset-msg'); m.textContent='Working…';
        fetch(<?php echo json_encode(tp_url('api/auth/'.($mode === 'reset' ? 'reset' : 'forgot'))); ?>,{method:'POST',body:new FormData(this),credentials:'same-origin'})
          .then(function(r){return r.json();}).then(function(j){ m.textContent=j.message||''; if(j.redirect) setTimeout(function(){location.href=j.redirect;},1200); })
          .catch(function(){ m.textContent='Something went wrong. Please try again.'; });
      });
      </script>
    <?php endif; ?>
  </div>
</section>
<?php require TIPSTER_ROOT.'/templates/partials/footer.php'; ?>
