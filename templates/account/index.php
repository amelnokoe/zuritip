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
  <div class="tp-acct-stats">
    <div class="tp-acct-stat">
      <div class="tp-acct-stat-num"><?php tp_e(TipsterDB::getSetting('win_rate',78)); ?>%</div>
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

  <?php if (TipsterShare::eligible($user)): $me = TipsterShare::poster((int)$user->id); $img = TipsterShare::imageUrl($me); $profile = TipsterShare::profileUrl((int)$user->id); ?>
  <!-- Social share image -->
  <div class="tp-card" style="margin-bottom:24px" id="share-image">
    <div class="tp-card-title"><?php echo tp_icon('send', 15); ?> <?php tp_et('Your social share image'); ?></div>
    <p style="font-size:13px;color:var(--white4);margin-bottom:14px">Shown when your tips or your profile are shared on WhatsApp, Facebook, X or Telegram. Upload your logo or a photo.</p>
    <?php if ($img): ?><img src="<?php tp_e($img); ?>" alt="Your share image" style="width:100%;max-width:420px;border-radius:12px;border:1px solid var(--border);margin-bottom:14px"><?php else: ?><p style="font-size:13px;color:var(--white3);margin-bottom:14px">No image yet — shares use the site's default.</p><?php endif; ?>
    <form id="share-form" enctype="multipart/form-data" style="display:flex;flex-direction:column;gap:10px;max-width:420px">
      <?php echo TipsterCSRF::field(); ?>
      <label style="font-size:13px"><input type="radio" name="kind" value="logo" checked> Logo (shown whole, centred)</label>
      <label style="font-size:13px"><input type="radio" name="kind" value="image"> Photo or banner (fills the frame, 1200 × 630 looks best)</label>
      <label style="font-size:13px">Background behind a logo:
        <select name="background"><option value="dark">Dark</option><option value="light">White</option></select></label>
      <input type="file" name="share_image" accept="image/jpeg,image/png,image/webp" required>
      <div style="display:flex;gap:8px;flex-wrap:wrap">
        <button type="submit" class="tp-btn tp-btn-gold">Upload</button>
        <?php if ($img): ?><button type="button" class="tp-btn tp-btn-outline" id="share-remove">Remove</button><?php endif; ?>
      </div>
      <div id="share-msg" role="status" style="font-size:13px"></div>
    </form>
    <p style="font-size:12px;color:var(--white4);margin:16px 0 8px">Your public profile: <a style="color:var(--gold)" href="<?php tp_e($profile); ?>"><?php tp_e($profile); ?></a></p>
    <?php echo TipsterShare::buttons($profile, $user->name.' on '.TipsterDB::getSetting('site_name','Naval Stakes')); ?>
  </div>
  <script>
  (function(){
    var f=document.getElementById('share-form'), m=document.getElementById('share-msg'), r=document.getElementById('share-remove');
    function send(url, body){ m.textContent='Working…'; fetch(url,{method:'POST',body:body,credentials:'same-origin'}).then(function(x){return x.json();}).then(function(j){ m.textContent=j.message||''; if(j.success) location.reload(); }).catch(function(){ m.textContent='Upload failed. Try a smaller image.'; }); }
    f.addEventListener('submit',function(e){ e.preventDefault(); send(<?php echo json_encode(tp_url('api/account/share-image')); ?>, new FormData(f)); });
    if(r) r.addEventListener('click',function(){ var d=new FormData(); d.append('_csrf', f.querySelector('[name=_csrf]').value); send(<?php echo json_encode(tp_url('api/account/share-image/remove')); ?>, d); });
  })();
  </script>
  <?php endif; ?>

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

  <!-- Logout -->
  <div style="margin-top:24px;text-align:right">
    <a href="#" class="tp-btn tp-btn-outline tp-logout"><?php tp_et('Sign Out'); ?> →</a>
  </div>
</section>
<?php require TIPSTER_ROOT.'/templates/partials/footer.php'; ?>
