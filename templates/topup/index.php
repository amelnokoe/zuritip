<?php
if (!defined('TIPSTER_ROOT')) exit;
TipsterAuth::requireLogin();
$user    = TipsterAuth::currentUser();
$wallet  = TipsterAccess::wallet($user->id);
$sym     = TipsterAccess::symbol();
$methods = TipsterPayment::methods();
$msg     = tp_get('msg');
require TIPSTER_ROOT.'/templates/partials/header.php';
?>
<section class="tp-section" style="padding-top:48px;max-width:740px">
  <?php if($msg==='topup_success'): ?>
  <div class="tp-alert success" style="margin-bottom:24px"><?php echo tp_icon('circle-check', 15); ?> <?php tp_et('Wallet topped up successfully!'); ?></div>
  <?php elseif($msg==='payment_failed'): ?>
  <div class="tp-alert error" style="margin-bottom:24px"><?php echo tp_icon('circle-x', 15); ?> <?php tp_et('Payment could not be verified. Please try again or contact support.'); ?></div>
  <?php endif; ?>

  <!-- Balance hero -->
  <div class="tp-topup-hero">
    <div style="font-size:11px;font-weight:800;color:var(--white5);text-transform:uppercase;letter-spacing:2px;margin-bottom:10px"><?php tp_et('Wallet Balance'); ?></div>
    <div class="tp-topup-bal"><?php tp_e($sym.number_format($wallet,2)); ?></div>
    <div style="font-size:13px;color:var(--white4);margin-top:8px"><?php tp_e(TipsterAccess::currency()); ?> · <?php tp_et('Available to spend on VIP plans'); ?></div>
  </div>

  <div class="tp-card">
    <div class="tp-card-title"><?php echo tp_icon('credit-card', 15); ?> <?php tp_et('Add Funds'); ?></div>
    <div id="tp-topup-msg" class="tp-alert" style="display:none"></div>

    <!-- Payment method tabs -->
    <div class="tp-pm-tabs">
      <?php foreach ($methods as $pm): if (!$pm['enabled']) continue; ?>
      <button type="button" class="tp-pm-tab" data-method="<?php tp_e($pm['id']); ?>" style="border:1px solid var(--border)">
        <span style="display:inline-flex"><?php echo tp_icon($pm['icon'], 22); ?></span>
        <span style="font-size:12px;font-weight:700"><?php tp_e($pm['label']); ?></span>
      </button>
      <?php endforeach; ?>
    </div>

    <form id="tp-topup-form">
      <?php echo TipsterCSRF::field(); ?>
      <input type="hidden" id="tp-topup-method" name="method" value="">

      <!-- Paystack -->
      <?php if (!empty($methods['paystack']['enabled'])): ?>
      <div class="tp-pm-body" id="tpm-paystack">
        <div style="background:rgba(0,195,247,.06);border:1px solid rgba(0,195,247,.2);border-radius:10px;padding:18px;margin-bottom:16px">
          <div style="font-size:13px;color:var(--white3);line-height:1.7"><?php tp_et('Pay securely with'); ?> <strong style="color:#00c3f7"><?php tp_et('Paystack'); ?></strong> — <?php tp_et('card, bank transfer or mobile money.'); ?></div>
        </div>
        <div class="tp-field"><label class="tp-label">Amount (<?php tp_e(TipsterAccess::currency()); ?>)</label><input class="tp-input tp-amt-input" type="number" min="1" step="0.01" placeholder="Enter amount"></div>
        <div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:18px">
          <?php foreach ([10,20,50,100,200] as $am): ?><button type="button" onclick="this.closest('.tp-pm-body').querySelector('.tp-amt-input').value='<?php echo $am; ?>'" style="background:rgba(255,255,255,.05);border:1px solid var(--border);color:var(--white3);padding:7px 16px;border-radius:8px;font-size:12px;font-weight:700;cursor:pointer"><?php tp_e($sym.$am); ?></button><?php endforeach; ?>
        </div>
      </div>
      <?php endif; ?>

      <!-- Flutterwave -->
      <?php if (!empty($methods['flutterwave']['enabled'])): ?>
      <div class="tp-pm-body" id="tpm-flutterwave">
        <div style="background:rgba(245,166,35,.06);border:1px solid rgba(245,166,35,.2);border-radius:10px;padding:18px;margin-bottom:16px">
          <div style="font-size:13px;color:var(--white3);line-height:1.7"><?php tp_et('Pay with'); ?> <strong style="color:var(--gold)"><?php tp_et('Flutterwave'); ?></strong> — <?php tp_et('supporting all African payment methods.'); ?></div>
        </div>
        <div class="tp-field"><label class="tp-label">Amount (<?php tp_e(TipsterAccess::currency()); ?>)</label><input class="tp-input tp-amt-input" type="number" min="1" step="0.01" placeholder="Enter amount"></div>
        <div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:18px">
          <?php foreach ([10,20,50,100,200] as $am): ?><button type="button" onclick="this.closest('.tp-pm-body').querySelector('.tp-amt-input').value='<?php echo $am; ?>'" style="background:rgba(255,255,255,.05);border:1px solid var(--border);color:var(--white3);padding:7px 16px;border-radius:8px;font-size:12px;font-weight:700;cursor:pointer"><?php tp_e($sym.$am); ?></button><?php endforeach; ?>
        </div>
      </div>
      <?php endif; ?>

      <!-- MTN MoMo -->
      <?php if (!empty($methods['momo']['enabled'])): ?>
      <div class="tp-pm-body" id="tpm-momo">
        <?php if ($__n = TipsterPayment::note('momo')): ?><div role="note" style="margin-bottom:12px;padding:10px 14px;border-radius:8px;background:rgba(240,180,41,.12);border:1px solid rgba(240,180,41,.45);color:var(--gold);font-weight:800;font-size:12px;letter-spacing:.06em;text-align:center"><?php tp_e($__n); ?></div><?php endif; ?>
        <div class="tp-addr-box">
          <div class="tp-addr-label"><?php echo tp_icon('smartphone', 15); ?> <?php tp_et('Send to MTN MoMo Number'); ?></div>
          <div style="display:flex;align-items:center;gap:10px;margin-bottom:8px">
            <div class="tp-addr-code"><?php tp_e($methods['momo']['number']); ?></div>
            <button type="button" class="tp-copy" data-copy="<?php tp_e($methods['momo']['number']); ?>"><?php tp_et('Copy'); ?></button>
          </div>
          <?php if ($methods['momo']['name']): ?><div style="font-size:12px;color:var(--white4)"><?php tp_et('Account Name'); ?>: <strong style="color:var(--white)"><?php tp_e($methods['momo']['name']); ?></strong></div><?php endif; ?>
        </div>
        <div class="tp-field"><label class="tp-label">Amount Sent (<?php tp_e(TipsterAccess::currency()); ?>)</label><input class="tp-input tp-amt-input" type="number" min="1" step="0.01" placeholder="Enter the exact amount you sent"></div>
        <div class="tp-field"><label class="tp-label"><?php tp_et('MoMo Transaction ID / Reference'); ?></label><input class="tp-input tp-ref-input" type="text" placeholder="e.g. GHF1234567890"></div>
        <div style="background:rgba(245,166,35,.06);border:1px solid rgba(245,166,35,.15);border-radius:8px;padding:12px 14px;font-size:12px;color:var(--white4)"><?php tp_et('After sending, enter your transaction ID above. Admin will confirm and credit your wallet within 30 minutes.'); ?></div>
      </div>
      <?php endif; ?>

      <!-- Airtel -->
      <?php if (!empty($methods['airtel']['enabled'])): ?>
      <div class="tp-pm-body" id="tpm-airtel">
        <div class="tp-addr-box">
          <div class="tp-addr-label"><?php echo tp_icon('radio', 15); ?> <?php tp_et('Send to Airtel Money Number'); ?></div>
          <div style="display:flex;align-items:center;gap:10px;margin-bottom:8px">
            <div class="tp-addr-code"><?php tp_e($methods['airtel']['number']); ?></div>
            <button type="button" class="tp-copy" data-copy="<?php tp_e($methods['airtel']['number']); ?>"><?php tp_et('Copy'); ?></button>
          </div>
          <?php if ($methods['airtel']['name']): ?><div style="font-size:12px;color:var(--white4)"><?php tp_et('Account Name'); ?>: <strong style="color:var(--white)"><?php tp_e($methods['airtel']['name']); ?></strong></div><?php endif; ?>
        </div>
        <div class="tp-field"><label class="tp-label">Amount Sent (<?php tp_e(TipsterAccess::currency()); ?>)</label><input class="tp-input tp-amt-input" type="number" min="1" step="0.01" placeholder="Exact amount sent"></div>
        <div class="tp-field"><label class="tp-label"><?php tp_et('Transaction Reference'); ?></label><input class="tp-input tp-ref-input" type="text" placeholder="Airtel Money transaction ID"></div>
      </div>
      <?php endif; ?>

      <!-- USDT Crypto -->
      <?php if (!empty($methods['usdt']['enabled'])): ?>
      <div class="tp-pm-body" id="tpm-usdt">
        <div class="tp-addr-box">
          <div class="tp-addr-label">₮ USDT Wallet Address (<?php tp_e($methods['usdt']['network']); ?>)</div>
          <div style="display:flex;align-items:center;gap:10px;margin-bottom:8px;flex-wrap:wrap">
            <div class="tp-addr-code" style="word-break:break-all"><?php tp_e($methods['usdt']['address']); ?></div>
            <button type="button" class="tp-copy" data-copy="<?php tp_e($methods['usdt']['address']); ?>"><?php tp_et('Copy'); ?></button>
          </div>
          <div style="font-size:12px;color:var(--red);font-weight:700"><?php echo tp_icon('alert-triangle', 14); ?> Only send USDT on <?php tp_e($methods['usdt']['network']); ?> <?php tp_et('network'); ?></div>
        </div>
        <div class="tp-field"><label class="tp-label"><?php tp_et('Amount Sent (USDT)'); ?></label><input class="tp-input tp-amt-input" type="number" min="1" step="0.01" placeholder="Amount in USDT"></div>
        <div class="tp-field"><label class="tp-label"><?php tp_et('Transaction Hash (TxID)'); ?></label><input class="tp-input tp-ref-input" type="text" placeholder="0x... or blockchain TX hash"></div>
        <div style="background:rgba(34,197,94,.04);border:1px solid rgba(34,197,94,.15);border-radius:8px;padding:12px 14px;font-size:12px;color:var(--white4)"><?php tp_et('Send USDT to the address above, then enter the transaction hash. Wallet will be credited after 1 network confirmation (usually 5–20 mins).'); ?></div>
      </div>
      <?php endif; ?>

      <!-- Bank Transfer -->
      <?php if (!empty($methods['bank']['enabled'])): ?>
      <div class="tp-pm-body" id="tpm-bank">
        <div class="tp-addr-box">
          <div class="tp-addr-label"><?php echo tp_icon('landmark', 15); ?> <?php tp_et('Bank Transfer Details'); ?></div>
          <div style="font-size:13px;color:var(--white2);line-height:1.9;font-family:var(--font-mono)"><?php echo nl2br(htmlspecialchars($methods['bank']['details']??'')); ?></div>
        </div>
        <div class="tp-field"><label class="tp-label">Amount Transferred (<?php tp_e(TipsterAccess::currency()); ?>)</label><input class="tp-input tp-amt-input" type="number" min="1" step="0.01" placeholder="Exact amount transferred"></div>
        <div class="tp-field"><label class="tp-label"><?php tp_et('Bank Reference / Transfer ID'); ?></label><input class="tp-input tp-ref-input" type="text" placeholder="Your bank's reference number"></div>
      </div>
      <?php endif; ?>

      <!-- Chipper Cash / Eversend (manual, step-by-step) -->
      <?php foreach (['chipper'=>['Chipper Cash','Send to this recipient number'],'eversend'=>['Eversend','Send to this recipient number']] as $__id=>[$__label,$__hdr]): $__m = $methods[$__id] ?? null; if (!$__m || empty($__m['enabled'])) continue; ?>
      <div class="tp-pm-body" id="tpm-<?php echo $__id; ?>">
        <?php if ($__n = TipsterPayment::note($__id)): ?><div role="note" style="margin-bottom:12px;padding:10px 14px;border-radius:8px;background:rgba(240,180,41,.12);border:1px solid rgba(240,180,41,.45);color:var(--gold);font-weight:800;font-size:12px;letter-spacing:.06em;text-align:center"><?php tp_e($__n); ?></div><?php endif; ?>
        <?php /* The number is given in the steps; the box is kept only if custom steps leave it out, so it is never lost. */
          if (!str_contains($__m['steps'], '{number}') && !($__m['number'] !== '' && str_contains($__m['steps'], $__m['number']))): ?>
        <div class="tp-addr-box">
          <div class="tp-addr-label"><?php echo tp_icon($__m['icon'], 16); ?> <?php tp_et($__hdr); ?></div>
          <?php if ($__m['number']): ?><div style="display:flex;align-items:center;gap:10px;margin-bottom:8px">
            <div class="tp-addr-code"><?php tp_e($__m['number']); ?></div>
            <button type="button" class="tp-copy" data-copy="<?php tp_e($__m['number']); ?>"><?php tp_et('Copy'); ?></button>
          </div><?php endif; ?>
          <?php if ($__m['name']): ?><div style="font-size:12px;color:var(--white4)"><?php tp_et('Account Name'); ?>: <strong style="color:var(--white)"><?php tp_e($__m['name']); ?></strong></div><?php endif; ?>
        </div>
        <?php endif; ?>
        <div style="margin:14px 0 4px;font-weight:700;color:var(--white);font-size:13px"><?php tp_et('Pay using'); ?> <?php tp_e($__label); ?></div>
        <ol style="margin:0 0 16px;padding-left:20px;font-size:13px;color:var(--white3);line-height:1.8">
          <?php foreach (preg_split('/\R/', trim(str_replace(['{number}','{name}'], [(string)$__m['number'], (string)$__m['name']], $__m['steps']))) as $__s): if (trim($__s) === '') continue; ?>
          <li><?php tp_e(trim($__s)); ?></li>
          <?php endforeach; ?>
        </ol>
        <div class="tp-field"><label class="tp-label">Amount Sent (<?php tp_e(TipsterAccess::currency()); ?>)</label><input class="tp-input tp-amt-input" type="number" min="1" step="0.01" placeholder="Enter the exact amount you sent"></div>
        <div class="tp-field"><label class="tp-label"><?php tp_et('Payment confirmation / Transaction ID'); ?></label><input class="tp-input tp-ref-input" type="text" placeholder="<?php tp_et('Paste the transaction ID from the app'); ?>"></div>
      </div>
      <?php endforeach; ?>
      <div id="tp-submit-wrap" style="display:none;margin-top:8px">
        <button type="submit" class="tp-btn tp-btn-gold" id="tp-topup-btn" style="width:100%;justify-content:center;font-size:15px;padding:13px"><?php tp_et('Submit Payment'); ?></button>
      </div>
    </form>
  </div>

  <!-- How it works strip -->
  <div class="tp-how" style="margin-top:32px">
    <?php foreach (['Send Payment'=>'Choose a method and send funds','Enter Reference'=>'Paste your transaction ID','Admin Confirms'=>'Usually within 30 minutes','Wallet Credited'=>'Spend on any VIP plan'] as $t=>$d): ?>
    <div class="tp-how-step"><div style="color:var(--gold);margin-bottom:10px"><?php echo tp_icon('info', 28); ?></div><div style="font-weight:700;color:var(--white);font-size:13px;margin-bottom:4px"><?php tp_e($t); ?></div><div style="font-size:12px;color:var(--white4)"><?php tp_e($d); ?></div></div>
    <?php endforeach; ?>
  </div>
</section>
<?php require TIPSTER_ROOT.'/templates/partials/footer.php'; ?>
