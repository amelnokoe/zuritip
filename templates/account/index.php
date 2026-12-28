<?php
if (!defined('TIPSTER_ROOT')) exit;
TipsterAuth::requireLogin();
$user   = TipsterAuth::currentUser();
$isVip  = TipsterAccess::isVip();
$wallet = TipsterAccess::wallet($user->id);
$sym    = TipsterAccess::symbol();
$expiry = TipsterAccess::getExpiry($user->id);
$p      = TipsterConfig::get('db_prefix','tp_');
$txs    = TipsterDB::rows("SELECT * FROM `{$p}transactions` WHERE user_id=? ORDER BY created_at DESC LIMIT 20",[$user->id]);
$expiryTs = $expiry ? strtotime($expiry) : 0;
$daysLeft = $expiryTs > time() ? ceil(($expiryTs - time()) / 86400) : 0;
$pctLeft  = $daysLeft > 0 ? min(100, round($daysLeft / 30 * 100)) : 0;
$initial  = strtoupper(substr($user->name,0,1));
require TIPSTER_ROOT.'/templates/partials/header.php';
?>
<section class="tp-section" style="padding-top:36px;max-width:900px">
  <!-- Header card -->
  <div class="tp-acct-header">
    <div class="tp-avatar-wrap">
      <div class="tp-avatar"><?php tp_e($initial); ?></div>
      <?php if($isVip): ?><div class="tp-avatar-vip">VIP</div><?php endif; ?>
    </div>
    <div style="flex:1">
      <div class="tp-acct-name"><?php tp_e($user->name); ?></div>
      <div class="tp-acct-email"><?php tp_e($user->email); ?></div>
      <div class="tp-acct-badges">
        <?php if($isVip): ?>
        <span class="tp-badge tp-badge-vip"><?php echo tp_icon('star', 12); ?> <?php tp_et('VIP Member'); ?></span>
        <span class="tp-badge tp-badge-vip" style="background:rgba(16,185,129,.08);border-color:rgba(16,185,129,.2);color:#34d399">Expires <?php echo htmlspecialchars(date('d M Y',$expiryTs)); ?></span>
        <?php else: ?>
        <span class="tp-badge tp-badge-free"><?php tp_et('Free Member'); ?></span>
        <?php endif; ?>
        <span class="tp-badge tp-badge-free">Joined <?php echo htmlspecialchars(date('M Y',strtotime($user->created_at))); ?></span>
      </div>
    </div>
    <div class="tp-wallet-widget">
      <div class="tp-wallet-lbl"><?php tp_et('Wallet Balance'); ?></div>
      <div class="tp-wallet-bal"><?php tp_e($sym.number_format($wallet,2)); ?></div>
      <div class="tp-wallet-sub"><?php tp_e(TipsterAccess::currency()); ?> <?php tp_et('available'); ?></div>
      <a href="<?php echo tp_url('topup'); ?>" class="tp-wallet-cta">+ <?php tp_et('Add Funds'); ?></a>
    </div>
  </div>

  <!-- VIP expiry bar -->
  <?php if($isVip): ?>
  <div class="tp-expiry-strip">
    <div style="font-size:12px;font-weight:700;color:var(--white3)"><?php echo tp_icon('star', 12); ?> <?php tp_et('VIP Access'); ?></div>
    <div style="flex:1;height:6px;background:var(--ink5);border-radius:100px;overflow:hidden">
      <div class="tp-exp-fill" style="width:<?php echo $pctLeft; ?>%"></div>
    </div>
    <div style="font-size:12px;color:var(--white4)"><?php echo $daysLeft; ?> day<?php echo $daysLeft!=1?'s':''; ?> <?php tp_et('remaining'); ?></div>
  </div>
  <?php endif; ?>

  <!-- Stats row -->
  <?php if (empty($user->email_verified_at) && empty($user->google_id) && $user->role === 'member'): ?>
  <div class="tp-card" style="margin-bottom:24px;display:flex;gap:12px;align-items:center;flex-wrap:wrap">
    <?php echo tp_icon('mail', 18); ?><span style="flex:1;min-width:200px;font-size:13px">Please confirm your email address, so you can recover your account.</span>
    <button type="button" class="tp-btn tp-btn-outline" id="tp-confirm-email">Send the link</button>
  </div>
  <script>
  document.getElementById('tp-confirm-email').addEventListener('click',function(){
    var b=this, d=new FormData(); d.append('_csrf', TP.csrf); b.disabled=true;
    fetch(<?php echo json_encode(tp_url('api/account/confirm-email')); ?>,{method:'POST',body:d,credentials:'same-origin'}).then(function(r){return r.json();}).then(function(j){ b.textContent=j.message; });
  });
  </script>
  <?php endif; ?>
  <div class="tp-acct-stats">
    <div class="tp-acct-stat">
      <div class="tp-acct-stat-num"><?php $wr = TipsterResults::winRate(); echo $wr === null ? '—' : $wr.'%'; ?></div>
      <div class="tp-acct-stat-lbl"><?php tp_et('Platform Win Rate'); ?></div>
    </div>
    <div class="tp-acct-stat">
      <div class="tp-acct-stat-num"><?php echo count(array_filter($txs,fn($t)=>$t->type==='subscription'&&$t->status==='completed')); ?></div>
      <div class="tp-acct-stat-lbl"><?php tp_et('Subscriptions'); ?></div>
    </div>
    <div class="tp-acct-stat">
      <div class="tp-acct-stat-num"><?php tp_e($sym.number_format(array_sum(array_map(fn($t)=>$t->type==='topup'&&$t->status==='completed'?(float)$t->amount:0,$txs)),0)); ?></div>
      <div class="tp-acct-stat-lbl"><?php tp_et('Total Topped Up'); ?></div>
    </div>
  </div>

  <!-- Quick actions -->
  <div class="tp-quick-grid">
    <?php foreach ([
      [tp_url('vip-tips'),'star','VIP Tips'],
      [tp_url('tips'),'football','Free Tips'],
      [tp_url('topup'),'wallet','Top Up'],
      [tp_url('pricing'),'gem','VIP Plans'],
    ] as [$url,$icon,$lbl]): ?>
    <a href="<?php tp_e($url); ?>" class="tp-quick-btn">
      <span class="q-icon"><?php echo tp_icon($icon, 24); ?></span>
      <span class="q-label"><?php tp_e($lbl); ?></span>
    </a>
    <?php endforeach; ?>
  </div>

  <!-- Subscription upgrade if not VIP -->
  <?php if(!$isVip): ?>
  <div style="background:linear-gradient(135deg,rgba(245,166,35,.07),var(--ink2));border:1px solid var(--goldline);border-radius:var(--r2);padding:28px 32px;margin-bottom:24px;display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:20px">
    <div>
      <div style="font-family:var(--font-display);font-size:24px;letter-spacing:1px;color:var(--white);margin-bottom:6px"><?php tp_et('UNLOCK VIP ACCESS'); ?></div>
      <div style="font-size:13px;color:var(--white4)">Banker tips, confidence ratings &amp; expert predictions.</div>
    </div>
    <a href="<?php echo tp_url('pricing'); ?>" class="tp-btn tp-btn-gold"><?php echo tp_icon('zap', 15); ?> <?php tp_et('View Plans'); ?> →</a>
  </div>
  <?php endif; ?>

  <!-- Member card -->
  <?php $welcome = tp_get('welcome') === '1';
    $card = ['no'=>(int)$user->id, 'name'=>(string)($user->username ?: $user->name),
      'tier'=>TipsterShare::eligible($user) ? 'Tipster' : (TipsterAccess::isVip((int)$user->id) ? 'VIP member' : 'Member'),
      'since'=>date('F Y', strtotime($user->created_at)), 'site'=>(string)TipsterDB::getSetting('site_name','Naval Stakes'),
      'host'=>(string)parse_url(tp_url(), PHP_URL_HOST), 'logo'=>tp_logo_url()]; ?>
  <div class="tp-card" id="ns-card" style="margin-bottom:24px" data-card="<?php tp_e(json_encode($card)); ?>">
    <div class="tp-card-title"><?php echo tp_icon('id-card', 15); ?> <?php echo $welcome ? 'Welcome. Your card is ready' : 'Your member card'; ?></div>
    <p style="font-size:13px;color:var(--white4);margin-bottom:14px">It is yours alone: number <?php echo (int)$user->id; ?>, with its own pattern. Save it or share it.</p>
    <div class="ns-card-shot"><canvas role="img" aria-label="<?php tp_e($card['tier'].' card for '.$card['name']); ?>"></canvas></div>
    <div class="ns-card-actions">
      <a class="tp-btn tp-btn-gold" data-card-download download="naval-stakes-card.png" hidden><?php echo tp_icon('download', 15); ?> Download</a>
      <button type="button" class="tp-btn tp-btn-outline" data-card-share hidden><?php echo tp_icon('send', 15); ?> Share</button>
      <?php if (TipsterShare::eligible($user)): ?><button type="button" class="tp-btn tp-btn-outline" data-card-use="<?php echo tp_url('api/account/share-image'); ?>" hidden><?php echo tp_icon('check', 15); ?> Use as my share image</button><?php endif; ?>
    </div>
    <div role="status" style="font-size:13px;margin-top:8px"></div>
  </div>
  <script src="<?php echo tp_asset('public/js/card.js'); ?>" defer></script>

  <?php if (TipsterShare::eligible($user)): $me = TipsterShare::poster((int)$user->id); $img = TipsterShare::imageUrl($me); $profile = TipsterShare::profileUrl((int)$user->id); ?>
  <!-- Social share image -->
  <div class="tp-card" style="margin-bottom:24px" id="share-image">
    <div class="tp-card-title"><?php echo tp_icon('send', 15); ?> <?php tp_et('Your social share image'); ?></div>
    <p style="font-size:13px;color:var(--white4);margin-bottom:14px">Shown when your tips or your profile are shared on WhatsApp, Facebook, X or Telegram. Upload your logo or a photo.</p>
    <div class="tp-share">
      <form id="share-form" enctype="multipart/form-data" class="tp-share-form">
        <?php echo TipsterCSRF::field(); ?>
        <fieldset class="tp-share-set"><legend>Style</legend>
          <label class="tp-share-opt"><input type="radio" name="kind" value="logo" checked><span><b>Logo</b><small>Shown whole, centred</small></span></label>
          <label class="tp-share-opt"><input type="radio" name="kind" value="image"><span><b>Photo or banner</b><small>Fills the frame, 1200 × 630 looks best</small></span></label>
        </fieldset>
        <fieldset class="tp-share-set tp-share-bg"><legend>Background behind a logo</legend>
          <label class="tp-share-opt"><input type="radio" name="background" value="dark" checked><span><i style="background:#07080d"></i><b>Dark</b></span></label>
          <label class="tp-share-opt"><input type="radio" name="background" value="light"><span><i style="background:#fff"></i><b>White</b></span></label>
        </fieldset>
        <label class="tp-share-file"><input type="file" name="share_image" accept="image/jpeg,image/png,image/webp" required>
          <?php echo tp_icon('upload', 18); ?><span><b id="share-name">Choose an image</b><small>JPG, PNG or WebP, up to 4 MB</small></span></label>
        <div class="tp-share-actions">
          <button type="submit" class="tp-btn tp-btn-gold">Upload</button>
          <?php if ($img): ?><button type="button" class="tp-btn tp-btn-outline" id="share-remove">Remove</button><?php endif; ?>
        </div>
        <div id="share-msg" role="status" style="font-size:13px"></div>
      </form>
      <figure class="tp-share-preview">
        <div class="tp-share-frame">
          <img id="share-current" src="<?php tp_e($img ?: TipsterShare::siteImage()); ?>" alt="Current share image">
          <canvas id="share-canvas" width="1200" height="630" aria-label="Preview of your share image" hidden></canvas>
        </div>
        <figcaption>
          <strong><?php tp_e($user->name.' on '.TipsterDB::getSetting('site_name','Naval Stakes')); ?></strong>
          <span><?php tp_e((string)parse_url(tp_url(), PHP_URL_HOST)); ?></span>
          <em id="share-state"><?php echo $img ? 'Current image' : 'No image yet: shares use the site’s default'; ?></em>
        </figcaption>
      </figure>
    </div>
    <p style="font-size:12px;color:var(--white4);margin:16px 0 8px">Your public profile: <a style="color:var(--gold)" href="<?php tp_e($profile); ?>"><?php tp_e($profile); ?></a></p>
    <?php echo TipsterShare::buttons($profile, $user->name.' on '.TipsterDB::getSetting('site_name','Naval Stakes')); ?>
  </div>
  <script>
  (function(){
    var f=document.getElementById('share-form'), m=document.getElementById('share-msg'), r=document.getElementById('share-remove');
    function send(url, body){ m.textContent='Working…'; fetch(url,{method:'POST',body:body,credentials:'same-origin'}).then(function(x){return x.json();}).then(function(j){ m.textContent=j.message||''; if(j.success) location.reload(); }).catch(function(){ m.textContent='Upload failed. Try a smaller image.'; }); }
    f.addEventListener('submit',function(e){ e.preventDefault(); send(<?php echo json_encode(tp_url('api/account/share-image')); ?>, (function(){ bgSet.disabled=false; var d=new FormData(f); draw(); return d; })()); });
    /* live preview: composed the same way the server draws the saved image (1200 x 630) */
    var input=f.querySelector('[type=file]'), cv=document.getElementById('share-canvas'), cur=document.getElementById('share-current'),
        state=document.getElementById('share-state'), label=document.getElementById('share-name'), bgSet=f.querySelector('.tp-share-bg'), pic=null, before=state.textContent;
    function draw(){
      var kind=f.querySelector('[name=kind]:checked').value;
      bgSet.disabled = kind==='image';
      if(!pic){ cv.hidden=true; cur.hidden=false; state.textContent=before; return; }
      var c=cv.getContext('2d'), W=1200, H=630, w=pic.naturalWidth, h=pic.naturalHeight;
      c.fillStyle = f.querySelector('[name=background]:checked') && f.querySelector('[name=background]:checked').value==='light' ? '#fff' : '#07080d';
      c.fillRect(0,0,W,H); c.imageSmoothingQuality='high';
      var k = kind==='image' ? Math.max(W/w,H/h) : Math.min(780/w,460/h);
      c.drawImage(pic,(W-w*k)/2,(H-h*k)/2,w*k,h*k);
      cv.hidden=false; cur.hidden=true; state.textContent='Preview, not saved yet';
    }
    f.addEventListener('change',function(e){
      if(e.target!==input){ draw(); return; }
      var file=input.files[0]; pic=null; m.textContent='';
      label.textContent = file ? file.name : 'Choose an image';
      if(!file){ draw(); return; }
      if(file.size>4*1024*1024){ m.textContent='The image must be 4 MB or smaller.'; draw(); return; }
      var url=URL.createObjectURL(file), img=new Image();
      img.onload=function(){ pic=img; draw(); URL.revokeObjectURL(url); };
      img.onerror=function(){ m.textContent='That image could not be read.'; draw(); URL.revokeObjectURL(url); };
      img.src=url;
    });
    if(r) r.addEventListener('click',function(){ var d=new FormData(); d.append('_csrf', f.querySelector('[name=_csrf]').value); send(<?php echo json_encode(tp_url('api/account/share-image/remove')); ?>, d); });
  })();
  </script>
  <?php endif; ?>

  <!-- Two-factor sign-in -->
  <?php $tfa = TipsterTwoFactor::enabled($user); ?>
  <div class="tp-card ns-tfa" style="margin-bottom:24px" id="two-factor">
    <div class="tp-card-title"><?php echo tp_icon('shield-check', 15); ?> Two-factor sign-in <span class="tp-badge <?php echo $tfa ? 'tp-badge-vip' : 'tp-badge-free'; ?>"><?php echo $tfa ? 'On' : 'Off'; ?></span></div>
    <p class="ns-tfa-text">Optional. Asks for a 6-digit code from an authenticator app when you sign in, so a stolen password is not enough.</p>
    <?php if (!$tfa): ?>
      <button type="button" class="tp-btn tp-btn-gold" id="tfa-begin">Set up two-factor</button>
      <div id="tfa-setup" hidden>
        <ol class="ns-tfa-text"><li>Open an authenticator app (Google Authenticator, Microsoft Authenticator, Authy, or iPhone Passwords) and choose to add a setup key.</li>
          <li>Account: <b><?php tp_e($user->email); ?></b>. Key: <code id="tfa-key"></code> <a id="tfa-uri" href="#">Open in app</a></li>
          <li>Type the 6-digit code it shows.</li></ol>
        <div class="ns-tfa-row"><input class="tp-input" id="tfa-code" inputmode="numeric" autocomplete="one-time-code" maxlength="7" placeholder="123456" aria-label="6-digit code"><button type="button" class="tp-btn tp-btn-gold" id="tfa-enable">Turn on</button></div>
      </div>
    <?php else: ?>
      <p class="ns-tfa-text">Recovery codes left: <b><?php echo count(json_decode((string)$user->totp_recovery, true) ?: []); ?></b> of 8.</p>
      <div class="ns-tfa-row">
        <input class="tp-input" type="password" id="tfa-pw" autocomplete="current-password" placeholder="Your password" aria-label="Your password">
        <input class="tp-input" id="tfa-code" maxlength="11" placeholder="Current code" aria-label="Current code">
        <button type="button" class="tp-btn tp-btn-outline" id="tfa-regen">New recovery codes</button>
        <button type="button" class="tp-btn tp-btn-outline" id="tfa-off">Turn off</button>
      </div>
    <?php endif; ?>
    <div id="tfa-codes" class="ns-tfa-codes" hidden><b>Save these recovery codes now.</b> Each works once if you lose your phone, and they are not shown again.<pre></pre><button type="button" class="tp-btn tp-btn-gold">I have saved them</button></div>
    <div role="status" id="tfa-msg" class="ns-tfa-text"></div>
  </div>
  <script>
  (function(){
    var $=function(i){return document.getElementById(i);}, msg=$('tfa-msg'), token=<?php echo json_encode(TipsterCSRF::token()); ?>, base=<?php echo json_encode(tp_url('api/account/2fa/')); ?>;
    function post(a,o,cb){ var d=new FormData(); d.append('_csrf',token); for(var k in o) d.append(k,o[k]); msg.textContent='Working…';
      fetch(base+a,{method:'POST',body:d,credentials:'same-origin'}).then(function(r){return r.json();}).then(function(j){ msg.textContent=j.message||''; if(j.success) cb(j); }).catch(function(){ msg.textContent='Something went wrong. Please try again.'; }); }
    function codes(j){ var box=$('tfa-codes'); box.querySelector('pre').textContent=j.recovery.join('\n'); box.hidden=false; box.querySelector('button').onclick=function(){ location.reload(); }; }
    if($('tfa-begin')) $('tfa-begin').onclick=function(){ var b=this; post('begin',{},function(j){ $('tfa-key').textContent=j.secret; $('tfa-uri').href=j.uri; $('tfa-setup').hidden=false; b.hidden=true; }); };
    if($('tfa-enable')) $('tfa-enable').onclick=function(){ post('enable',{code:$('tfa-code').value},function(j){ $('tfa-setup').hidden=true; codes(j); }); };
    if($('tfa-off')) $('tfa-off').onclick=function(){ post('disable',{password:$('tfa-pw').value,code:$('tfa-code').value},function(){ location.reload(); }); };
    if($('tfa-regen')) $('tfa-regen').onclick=function(){ post('recovery',{password:$('tfa-pw').value,code:$('tfa-code').value},codes); };
  })();
  </script>

  <!-- Transaction history -->
  <div class="tp-card">
    <div class="tp-card-title"><?php echo tp_icon('history', 15); ?> <?php tp_et('Transaction History'); ?></div>
    <?php if(empty($txs)): ?>
    <div style="text-align:center;padding:32px;color:var(--white4)"><?php tp_et('No transactions yet.'); ?></div>
    <?php else: ?>
    <?php foreach ($txs as $tx):
      $isCredit = in_array($tx->type,['topup']);
      $icon = match($tx->type) { 'topup'=>'wallet','subscription'=>'star', default=>'refresh-cw' };
      $label = $tx->type === 'subscription' ? ($tx->plan_id.' plan') : 'Wallet top-up';
    ?>
    <div class="tp-tx-item">
      <div class="tp-tx-ico"><?php echo tp_icon($icon, 18); ?></div>
      <div class="tp-tx-body">
        <div class="tp-tx-name"><?php tp_e(ucfirst($label)); ?></div>
        <div class="tp-tx-date"><?php echo htmlspecialchars(date('d M Y H:i',strtotime($tx->created_at))); ?> · <?php tp_e(strtoupper($tx->method??'—')); ?></div>
      </div>
      <div style="text-align:right">
        <div class="tp-tx-amt <?php echo $isCredit?'cr':'dr'; ?>"><?php echo $isCredit?'+':'-'; ?><?php tp_e($sym.number_format($tx->amount,2)); ?></div>
        <div class="tp-tx-status" style="color:<?php echo $tx->status==='completed'?'var(--green)':($tx->status==='pending'?'var(--gold)':'var(--red)'); ?>"><?php tp_e(strtoupper($tx->status)); ?></div>
      </div>
    </div>
    <?php endforeach; ?>
    <?php endif; ?>
  </div>

  <?php if ($user->role === 'member'): ?>
  <details class="tp-card" style="margin-top:24px">
    <summary style="cursor:pointer;color:var(--white4);font-size:13px">Delete my account</summary>
    <p style="font-size:13px;color:var(--white4);margin:12px 0">This removes your personal details and ends any VIP time. It cannot be undone. Payment records are kept for bookkeeping.</p>
    <form id="tp-delete-form" style="display:flex;gap:8px;flex-wrap:wrap">
      <?php echo TipsterCSRF::field(); ?>
      <input class="tp-input" type="password" name="password" required autocomplete="current-password" placeholder="<?php echo !empty($user->google_id) ? 'Password, or type DELETE' : 'Your password'; ?>" style="max-width:260px">
      <button type="submit" class="tp-btn tp-btn-outline">Delete account</button>
    </form>
    <div id="tp-delete-msg" role="status" style="font-size:13px;margin-top:8px"></div>
  </details>
  <script>
  document.getElementById('tp-delete-form').addEventListener('submit',function(e){
    e.preventDefault(); if(!confirm('Delete your account for good?')) return;
    var m=document.getElementById('tp-delete-msg'); m.textContent='Working…';
    fetch(<?php echo json_encode(tp_url('api/account/delete')); ?>,{method:'POST',body:new FormData(this),credentials:'same-origin'})
      .then(function(r){return r.json();}).then(function(j){ m.textContent=j.message||''; if(j.success) location.href=j.redirect; });
  });
  </script>
  <?php endif; ?>

  <!-- Logout -->
  <div style="margin-top:24px;text-align:right">
    <a href="#" class="tp-btn tp-btn-outline tp-logout"><?php tp_et('Sign Out'); ?> →</a>
  </div>
</section>
<?php require TIPSTER_ROOT.'/templates/partials/footer.php'; ?>
