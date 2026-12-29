<?php
if (!defined('TIPSTER_ROOT')) exit;
$plans  = TipsterAccess::plans();
$isVip  = TipsterAccess::isVip();
$user   = TipsterAuth::currentUser();
$sym    = TipsterAccess::symbol();
$wallet = $user ? TipsterAccess::wallet($user->id) : 0;
require TIPSTER_ROOT.'/templates/partials/header.php';
?>
<section class="tp-section" style="padding-top:60px">
  <div style="text-align:center;margin-bottom:52px">
    <div class="tp-section-label" style="justify-content:center;display:flex;margin-bottom:12px"><?php tp_et('VIP Access'); ?></div>
    <h1 style="font-family:var(--font-display);font-size:56px;letter-spacing:3px;color:var(--white);margin-bottom:14px"><?php tp_et('CHOOSE YOUR PLAN'); ?></h1>
    <p style="color:var(--white4);font-size:16px;max-width:500px;margin:0 auto"><?php tp_et('Unlock banker tips, confidence ratings, and expert VIP predictions.'); ?></p>
    <?php if ($isVip): ?>
    <div style="display:inline-flex;align-items:center;gap:8px;background:var(--golddim);border:1px solid var(--goldline);border-radius:100px;padding:8px 20px;margin-top:20px;font-size:13px;font-weight:700;color:var(--gold)">
      <?php echo tp_icon('circle-check', 15); ?> VIP Active — Expires <?php echo htmlspecialchars(date('d M Y',strtotime(TipsterAccess::getExpiry()??'now'))); ?>
    </div>
    <?php endif; ?>
    <div id="tp-price-msg" class="tp-alert" style="display:none;max-width:500px;margin:16px auto 0"></div>
  </div>
  <div class="tp-pricing-grid">
    <?php foreach ($plans as $pl): ?>
    <div class="tp-plan-card <?php echo !empty($pl['popular'])?'featured':''; ?>">
      <?php if (!empty($pl['popular'])): ?><div class="tp-plan-hot"><?php echo tp_icon('star', 12); ?> <?php tp_et('MOST POPULAR'); ?></div><?php endif; ?>
      <div class="tp-plan-icon"><?php echo tp_icon($pl['icon'], 28); ?></div>
      <div class="tp-plan-name"><?php tp_e($pl['name']); ?></div>
      <div class="tp-plan-price" style="margin-bottom:6px">
        <span class="amount"><?php tp_e($sym.$pl['price']); ?></span>
        <span class="per"> / <?php echo $pl['days']; ?> day<?php echo $pl['days']>1?'s':''; ?></span>
      </div>
      <div style="font-size:11px;color:var(--white5);margin-bottom:18px;font-family:var(--font-mono)"><?php tp_et('Deducted from wallet'); ?></div>
      <ul class="tp-plan-features">
        <?php foreach ($pl['features'] as $f): ?>
        <li><span class="check"><?php echo tp_icon('check', 14); ?></span> <?php tp_e($f); ?></li>
        <?php endforeach; ?>
      </ul>
      <?php if ($user): ?>
        <?php if ($isVip): ?>
        <button class="tp-btn tp-btn-gold" style="width:100%;justify-content:center;opacity:.7;cursor:default" disabled><?php echo tp_icon('circle-check', 15); ?> <?php tp_et('VIP Active'); ?></button>
        <?php elseif ($wallet < $pl['price']): ?>
        <a href="<?php echo tp_url('topup'); ?>" class="tp-btn tp-btn-gold" style="width:100%;justify-content:center"><?php echo tp_icon('wallet', 15); ?> <?php tp_et('Top Up Wallet'); ?></a>
        <div style="font-size:11px;color:var(--red);margin-top:8px;text-align:center">Balance <?php tp_e($sym.number_format($wallet,2)); ?> — need <?php tp_e($sym.number_format($pl['price']-$wallet,2)); ?> <?php tp_et('more'); ?></div>
        <?php else: ?>
        <button class="tp-btn tp-btn-gold tp-subscribe" style="width:100%;justify-content:center"
          data-plan="<?php tp_e($pl['id']); ?>" data-price="<?php tp_e($pl['price']); ?>" data-name="<?php tp_e($pl['name']); ?>">
          <?php echo tp_icon('crown', 15); ?> Subscribe — <?php tp_e($sym.$pl['price']); ?>
        </button>
        <?php endif; ?>
      <?php else: ?>
      <a href="<?php echo tp_url('auth?tab=login'); ?>" class="tp-btn tp-btn-gold" style="width:100%;justify-content:center"><?php tp_et('Login to Subscribe'); ?> →</a>
      <?php endif; ?>
    </div>
    <?php endforeach; ?>
  </div>
  <!-- How it works -->
  <div style="margin-top:64px;text-align:center">
    <div class="tp-section-label" style="justify-content:center;display:flex;margin-bottom:12px"><?php tp_et('Simple Process'); ?></div>
    <h2 style="font-family:var(--font-display);font-size:36px;letter-spacing:2px;color:var(--white);margin-bottom:40px"><?php tp_et('HOW IT WORKS'); ?></h2>
    <div class="tp-how">
      <?php foreach ([['wallet','Top Up', 'Add funds to your wallet'.(TipsterPayment::labels() ? ' with '.tp_h(implode(', ', TipsterPayment::labels())) : '')],['calendar','Choose Plan','Pick daily, weekly, or monthly VIP access'],['crown','Get Access','Instantly unlock all VIP tips &amp; banker selections'],['trophy','Win More','Follow expert tips &amp; track your results']] as $i=>[$ic,$t,$d]): ?>
      <div class="tp-how-step">
        <div class="tp-how-num"><?php echo $i+1; ?></div>
        <div style="color:var(--gold);margin-bottom:10px"><?php echo tp_icon($ic, 24); ?></div>
        <div style="font-weight:700;color:var(--white);margin-bottom:6px"><?php tp_e($t); ?></div>
        <div style="font-size:13px;color:var(--white4)"><?php echo $d; ?></div>
      </div>
      <?php endforeach; ?>
    </div>
  </div>
</section>
<?php require TIPSTER_ROOT.'/templates/partials/footer.php'; ?>
