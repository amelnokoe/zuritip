<?php if (!defined('TIPSTER_ROOT')) exit; require TIPSTER_ROOT.'/templates/partials/header.php';
$__u = TipsterAuth::currentUser(); $__key = TipsterContact::siteKey(); $_SESSION['contact_shown'] = time(); ?>
<main class="ct">
  <?php if ($draft): ?><div class="cms-draft"><?php echo tp_icon('eye',16); ?> Draft preview — visitors cannot see this page yet.</div><?php endif; ?>
  <header class="ct-head"><h1><?php tp_e($row->title); ?></h1></header>
  <div class="ct-grid">
    <form class="ct-card" id="ct-form" novalidate>
      <h2>Send us a message</h2>
      <?php echo TipsterCSRF::field(); ?>
      <div class="ct-row">
        <label>Your name<input name="name" maxlength="80" autocomplete="name" required value="<?php tp_e($__u->name ?? ''); ?>"></label>
        <label>Email<input name="email" type="email" maxlength="190" autocomplete="email" required value="<?php tp_e($__u->email ?? ''); ?>"></label>
      </div>
      <label>Topic<select name="topic"><?php foreach (TipsterContact::TOPICS as $k => $v): ?><option value="<?php tp_e($k); ?>"><?php tp_e($v); ?></option><?php endforeach; ?></select></label>
      <label id="ct-ref" hidden>Transaction reference<input name="reference" maxlength="100"></label>
      <label>Message<textarea name="message" rows="6" maxlength="3000" required></textarea></label>
      <div class="ct-hp" aria-hidden="true"><label>Website<input name="website" tabindex="-1" autocomplete="off"></label></div>
      <?php if ($__key): ?><div class="cf-turnstile" data-sitekey="<?php tp_e($__key); ?>" data-theme="dark" data-size="flexible"></div>
      <script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script><?php endif; ?>
      <p class="ct-status" id="ct-status" role="status" aria-live="polite"></p>
      <button class="tp-btn tp-btn-gold" type="submit"><?php echo tp_icon('send',15); ?> Send message</button>
      <p class="ct-small">We use these details only to answer you. <a href="<?php echo tp_url('privacy'); ?>">Privacy Policy</a></p>
    </form>
    <aside class="ct-card cms-body"><?php echo $html; ?></aside>
  </div>
</main>
<style>
.ct{max-width:980px;margin:0 auto;padding:clamp(28px,5vw,60px) 20px 64px}
.ct-head{text-align:center;margin-bottom:28px}
.ct-head h1{font-family:var(--font-display);font-size:clamp(30px,3vw + 18px,48px);color:var(--white);margin:0;text-wrap:balance}
.ct-grid{display:grid;grid-template-columns:minmax(0,3fr) minmax(0,2fr);gap:16px;align-items:start}
.ct-card{background:linear-gradient(180deg,rgba(255,255,255,.055),rgba(255,255,255,.025));border:1px solid var(--glass-border);border-radius:18px;padding:clamp(18px,3vw,28px)}
form.ct-card{display:flex;flex-direction:column;gap:14px}
.ct-card h2{font-family:var(--font-display);font-size:20px;color:var(--white);margin:0}
.ct-row{display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:14px}
.ct label{display:flex;flex-direction:column;gap:6px;font-size:13px;font-weight:600;color:var(--white2)}
.ct label[hidden]{display:none}
.ct input,.ct select,.ct textarea{width:100%;box-sizing:border-box;background:var(--ink2);border:1px solid var(--glass-border);border-radius:11px;color:var(--white);font:inherit;font-size:16px;font-weight:400;padding:12px 14px}
.ct textarea{resize:vertical}
.ct input:focus,.ct select:focus,.ct textarea:focus{outline:none;border-color:var(--gold);box-shadow:0 0 0 3px var(--golddim)}
.ct .tp-btn{min-height:48px}
.ct-hp{position:absolute;left:-9999px}
.ct-status{margin:0;font-size:14px;min-height:0}
.ct-status.ok{color:var(--green)}.ct-status.bad{color:var(--red)}
.ct-small{margin:0;font-size:12px;color:var(--white3);text-align:center}
.ct-small a{color:var(--gold)}
@media(max-width:760px){.ct-grid{grid-template-columns:1fr}}
</style>
<script>
(function(){
  var f=document.getElementById('ct-form'),s=document.getElementById('ct-status'),ref=document.getElementById('ct-ref');
  f.topic.addEventListener('change',function(){ref.hidden=f.topic.value!=='payment';});
  f.addEventListener('submit',function(e){
    e.preventDefault();
    var b=f.querySelector('button'); b.disabled=true; s.className='ct-status'; s.textContent='Sending…';
    fetch(<?php echo json_encode(tp_url('api/contact')); ?>,{method:'POST',body:new FormData(f),credentials:'same-origin'})
      .then(function(r){return r.json();})
      .then(function(d){s.textContent=d.message;s.className='ct-status '+(d.success?'ok':'bad');if(d.success){f.message.value='';f.reference.value='';}})
      .catch(function(){s.textContent='Your message could not be sent. Check your connection and try again.';s.className='ct-status bad';})
      .finally(function(){b.disabled=false;if(window.turnstile)turnstile.reset();});
  });
})();
</script>
<?php require TIPSTER_ROOT.'/templates/partials/footer.php'; ?>
