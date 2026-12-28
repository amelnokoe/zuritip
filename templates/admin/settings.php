<?php if (!defined('TIPSTER_ROOT')) exit; ?>
<?php require TIPSTER_ROOT.'/templates/admin/partials/admin_header.php'; ?>
<div class="adm-content">
  <div class="adm-page-title">Settings</div>
  <div class="adm-tabs">
    <?php foreach(['brand'=>tp_icon('tag',14).' Brand','pricing'=>tp_icon('coins',14).' Pricing','payments'=>tp_icon('credit-card',14).' Payments','signin'=>tp_icon('key-round',14).' Sign-in','email'=>tp_icon('mail',14).' Email','email-tpl'=>tp_icon('mail',14).' Email Templates','scores'=>tp_icon('radio',14).' Scores'] as $k=>$v): ?>
    <a href="?tab=<?php tp_e($k); ?>" class="adm-tab <?php echo ($tab??'brand')===$k?'active':''; ?>"><?php echo $v; ?></a>
    <?php endforeach; ?>
  </div>
  <div id="adm-settings-msg" class="adm-alert" style="margin-bottom:16px"></div>

  <!-- BRAND -->
  <?php if ($tab==='brand'): ?>
  <div class="adm-card">
    <div class="adm-card-title" style="margin-bottom:20px">Brand & Identity</div>
    <div class="adm-grid-2">
      <div class="adm-field"><label class="adm-label">Site Name</label><input class="adm-input" name="site_name" value="<?php tp_e($cfg['site_name']??'Naval Stakes'); ?>"></div>
      <div class="adm-field"><label class="adm-label">Currency</label>
        <select class="adm-select" name="currency">
          <?php foreach(['GHS'=>'GHS — Ghana Cedi','NGN'=>'NGN — Nigerian Naira','KES'=>'KES — Kenya Shilling','ZAR'=>'ZAR — South African Rand','USDT'=>'USDT — Crypto','USD'=>'USD — US Dollar'] as $k=>$v): ?>
          <option value="<?php tp_e($k); ?>" <?php echo ($cfg['currency']??'GHS')===$k?'selected':''; ?>><?php tp_e($v); ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="adm-field" style="grid-column:1/-1"><label class="adm-label">Logo</label>
        <div style="display:flex;align-items:center;gap:14px;flex-wrap:wrap">
          <div id="logo-prev" style="width:150px;height:64px;border:1px dashed var(--border);border-radius:12px;display:flex;align-items:center;justify-content:center;background:rgba(255,255,255,.04);overflow:hidden"><?php if (tp_logo_url()): ?><img src="<?php tp_e(tp_logo_url()); ?>" alt="" style="max-width:100%;max-height:100%"><?php else: ?><span style="font-size:12px;color:var(--white5)">No logo</span><?php endif; ?></div>
          <div><input type="file" id="logo-file" accept="image/png,image/jpeg,image/webp,image/gif" style="display:none">
            <button type="button" class="adm-btn adm-btn-gold adm-btn-sm" id="logo-pick"><?php echo tp_icon('upload',14); ?> Upload logo</button>
            <button type="button" class="adm-btn adm-btn-ghost adm-btn-sm" id="logo-rm"<?php echo tp_logo_url()?'':' style="display:none"'; ?>>Remove</button>
            <div style="font-size:12px;color:var(--white5);margin-top:6px">PNG, JPG, WebP or GIF, up to 5 MB. A transparent PNG about 300×100 px works best. Applied immediately.</div></div>
        </div>
        <label class="adm-label" style="margin-top:12px">…or use an image URL instead</label><input class="adm-input" name="logo_url" value="<?php tp_e($cfg['logo_url']??''); ?>" placeholder="https://… (click Save Brand Settings)">
      </div>
      <div class="adm-field" style="grid-column:1/-1"><label class="adm-label">Social share image</label>
        <div style="display:flex;align-items:center;gap:14px;flex-wrap:wrap">
          <img id="social-prev" src="<?php tp_e(TipsterShare::siteImage()); ?>" alt="" style="width:200px;max-width:100%;aspect-ratio:1200/630;object-fit:contain;border:1px dashed var(--border);border-radius:12px;background:#07080d">
          <div><input type="file" id="social-file" accept="image/png,image/jpeg,image/webp,image/gif" style="display:none">
            <button type="button" class="adm-btn adm-btn-gold adm-btn-sm" id="social-pick"><?php echo tp_icon('upload',14); ?> Upload image</button>
            <button type="button" class="adm-btn adm-btn-ghost adm-btn-sm" id="social-logo">Use my website logo</button>
            <div style="font-size:12px;color:var(--white5);margin-top:6px">Shown when your links are shared on WhatsApp, Facebook, X or Telegram. 1200×630 px looks best.</div></div>
        </div>
      </div>
      <div class="adm-field"><label class="adm-label">Admin Email</label><input class="adm-input" name="admin_email" type="email" value="<?php tp_e($cfg['admin_email']??''); ?>"></div>
      <div class="adm-field"><label class="adm-label">Win rate and streak</label><div style="font-size:13px;color:var(--white4)">Counted from your marked results: <?php $wr = TipsterResults::winRate(); echo $wr === null ? 'no settled tips yet' : $wr.'% over 30 days'; ?>, <?php echo TipsterResults::streak(); ?> wins in a row.</div></div>
      <div class="adm-field"><label class="adm-label">One-day free VIP for new members</label><select class="adm-select" name="trial_enabled"><option value="0">Off</option><option value="1" <?php echo ($cfg['trial_enabled']??'0')==='1'?'selected':''; ?>>On</option></select></div>
    </div>
    <button type="button" class="adm-btn adm-btn-gold" onclick="saveSettings(['site_name','currency','logo_url','admin_email','trial_enabled'])">Save Brand Settings</button>
  </div>

  <!-- SCORES -->
  <?php elseif ($tab==='scores'): $hasKey = TipsterFeed::configured(); ?>
  <div class="adm-card">
    <div class="adm-card-title" style="margin-bottom:8px">Live scores</div>
    <p style="font-size:13px;color:var(--white4);margin-bottom:18px">Scores come from API-Football (api-football.com). Create your own account there and paste the key below. Tips posted with a picked match and market can then be marked won, lost or void for you.</p>
    <div class="adm-field"><label class="adm-label">API key</label><input class="adm-input" name="feed_api_key" type="password" autocomplete="off" placeholder="<?php echo $hasKey ? 'Saved. Leave blank to keep it.' : 'Paste your key'; ?>"></div>
    <div class="adm-field"><label class="adm-label">Mark results automatically</label><select class="adm-select" name="auto_results" style="max-width:220px"><option value="0">Off: I mark them myself</option><option value="1" <?php echo ($cfg['auto_results']??'0')==='1'?'selected':''; ?>>On</option></select>
      <div style="font-size:12px;color:var(--white5);margin-top:6px">Needs a cPanel cron job that opens <code>/cron/run?key=…</code> every 15 minutes, with your cron key.<?php echo !empty($cfg['cron_last_run']) ? ' Last run: '.tp_h($cfg['cron_last_run']).' GMT.' : ' It has not run yet.'; ?></div></div>
    <div style="display:flex;gap:8px;flex-wrap:wrap">
      <button type="button" class="adm-btn adm-btn-gold" onclick="saveSettings(['feed_api_key','auto_results'])">Save</button>
      <button type="button" class="adm-btn adm-btn-ghost" data-feed="test">Test connection</button>
      <button type="button" class="adm-btn adm-btn-ghost" data-feed="run">Check results now</button>
    </div>
  </div>
  <script>
  document.querySelectorAll('[data-feed]').forEach(function(b){ b.addEventListener('click',function(){
    var d=new FormData(), m=document.getElementById('adm-settings-msg'); d.append('_csrf',TP.csrf); b.disabled=true;
    fetch(TP.apiBase+'/admin/feed/'+b.dataset.feed,{method:'POST',body:d}).then(function(r){return r.json();}).then(function(r){
      b.disabled=false; m.className='adm-alert '+(r.success?'success':'error'); m.style.display='block'; m.textContent=r.message;
    });
  }); });
  </script>

  <!-- PRICING -->
  <?php elseif ($tab==='pricing'): ?>
  <div class="adm-card">
    <div class="adm-card-title" style="margin-bottom:20px">VIP Plan Pricing</div>
    <div class="adm-grid-3">
      <?php foreach(['daily'=>['Daily VIP','1'],'weekly'=>['Weekly VIP','7'],'monthly'=>['Monthly VIP','30']] as $pid=>[$pname,$days]): ?>
      <div>
        <div class="adm-section-title"><?php tp_e($pname); ?> (<?php tp_e($days); ?> day<?php echo $days!=='1'?'s':''; ?>)</div>
        <div class="adm-field"><label class="adm-label">Price (<?php tp_e($cfg['currency']??'GHS'); ?>)</label><input class="adm-input" name="price_<?php tp_e($pid); ?>" type="number" step="0.01" value="<?php tp_e($cfg['price_'.$pid]??''); ?>"></div>
      </div>
      <?php endforeach; ?>
    </div>
    <div class="adm-field"><label class="adm-label">Free Tips Limit per Slip</label><input class="adm-input" name="free_tips_limit" type="number" min="1" max="20" style="max-width:180px" value="<?php tp_e($cfg['free_tips_limit']??'5'); ?>"></div>
    <button type="button" class="adm-btn adm-btn-gold" onclick="saveSettings(['price_daily','price_weekly','price_monthly','free_tips_limit'])">Save Pricing</button>
  </div>

  <!-- PAYMENTS -->
  <?php elseif ($tab==='payments'): ?>
  <div style="display:flex;flex-direction:column;gap:18px">

    <?php // How members pay
    $ready = TipsterPayment::paystackReady(); $mode = TipsterPayment::mode(); ?>
    <div class="adm-card">
      <div class="adm-card-title" style="margin-bottom:8px">How members pay</div>
      <p style="color:var(--white4);font-size:12px;margin:0 0 12px">This applies to the website and the app. Manual means members send the money themselves and you confirm it under Transactions.<?php if (!$ready): ?> <b>Paystack stays off until its secret key is saved below.</b><?php endif; ?></p>
      <div class="adm-field"><select class="adm-input" name="pay_mode" aria-label="How members pay" style="max-width:320px">
        <option value="manual" <?php echo $mode==='manual'?'selected':''; ?>>Manual only</option>
        <option value="paystack" <?php echo $mode==='paystack'?'selected':''; ?> <?php echo $ready?'':'disabled'; ?>>Paystack only</option>
        <option value="both" <?php echo $mode==='both'?'selected':''; ?> <?php echo $ready?'':'disabled'; ?>>Both: Paystack and manual</option>
      </select></div>
      <button type="button" class="adm-btn adm-btn-gold" onclick="saveSettings(['pay_mode'])">Save</button>
    </div>

    <?php // Paystack ?>
    <div class="adm-card">
      <div class="adm-card-header" style="margin-bottom:14px">
        <div class="adm-card-title"><?php echo tp_icon('credit-card', 15); ?> Paystack</div>
        <span class="adm-badge <?php echo $ready?'adm-badge-green':'adm-badge-gray'; ?>"><?php echo $ready?'Key saved':'No key yet'; ?></span>
      </div>
      <div class="adm-grid-2">
        <div class="adm-field"><label class="adm-label">Public Key</label><input class="adm-input" name="paystack_public_key" value="<?php tp_e($cfg['paystack_public_key']??''); ?>" placeholder="pk_live_..."></div>
        <div class="adm-field"><label class="adm-label">Secret Key</label><input class="adm-input" name="paystack_secret_key" type="password" autocomplete="off" value="<?php tp_e($cfg['paystack_secret_key']??''); ?>" placeholder="sk_live_..."></div>
      </div>
      <p style="color:var(--white4);font-size:12px;margin:0 0 12px">In Paystack, under Settings, API Keys &amp; Webhooks, set the webhook URL to <code style="user-select:all"><?php tp_e(tp_url('webhook/paystack')); ?></code></p>
      <button type="button" class="adm-btn adm-btn-gold" onclick="saveSettings(['paystack_public_key','paystack_secret_key']); setTimeout(function(){location.reload()},1500)">Save Paystack keys</button>
    </div>

    <?php // Flutterwave
    $fw_enabled = !empty($cfg['pm_flutter_enabled']); ?>
    <div class="adm-card">
      <div class="adm-card-header" style="margin-bottom:14px">
        <div class="adm-card-title"><?php echo tp_icon('zap', 15); ?> Flutterwave</div>
        <label class="adm-toggle"><input type="checkbox" name="pm_flutter_enabled" value="1" <?php echo $fw_enabled?'checked':''; ?>><span class="adm-toggle-track"></span></label>
      </div>
      <div class="adm-grid-2">
        <div class="adm-field"><label class="adm-label">Public Key</label><input class="adm-input" name="flutter_public_key" value="<?php tp_e($cfg['flutter_public_key']??''); ?>" placeholder="FLWPUBK_TEST-..."></div>
        <div class="adm-field"><label class="adm-label">Secret Key</label><input class="adm-input" name="flutter_secret_key" type="password" value="<?php tp_e($cfg['flutter_secret_key']??''); ?>" placeholder="FLWSECK_TEST-..."></div>
        <div class="adm-field"><label class="adm-label">Webhook Secret</label><input class="adm-input" name="flutter_webhook_secret" type="password" value="<?php tp_e($cfg['flutter_webhook_secret']??''); ?>"></div>
      </div>
      <button type="button" class="adm-btn adm-btn-gold" onclick="saveSettings(['pm_flutter_enabled','flutter_public_key','flutter_secret_key','flutter_webhook_secret'])">Save Flutterwave</button>
    </div>

    <?php // MTN MoMo
    $mo_enabled = !empty($cfg['pm_momo_enabled']); ?>
    <div class="adm-card">
      <div class="adm-card-header" style="margin-bottom:14px">
        <div class="adm-card-title"><?php echo tp_icon('smartphone', 15); ?> MTN MoMo (Manual)</div>
        <label class="adm-toggle"><input type="checkbox" name="pm_momo_enabled" value="1" <?php echo $mo_enabled?'checked':''; ?>><span class="adm-toggle-track"></span></label>
      </div>
      <div class="adm-grid-2">
        <div class="adm-field"><label class="adm-label">MoMo Number</label><input class="adm-input" name="pm_momo_number" value="<?php tp_e($cfg['pm_momo_number']??''); ?>" placeholder="+233..."></div>
        <div class="adm-field"><label class="adm-label">Account Name</label><input class="adm-input" name="pm_momo_name" value="<?php tp_e($cfg['pm_momo_name']??''); ?>"></div>
      </div>
      <div class="adm-field"><label class="adm-label">Notice shown to users (leave empty for none)</label><input class="adm-input" name="pm_momo_note" value="<?php tp_e(TipsterPayment::note('momo')); ?>" maxlength="120"></div>
      <button type="button" class="adm-btn adm-btn-gold" onclick="saveSettings(['pm_momo_enabled','pm_momo_note','pm_momo_number','pm_momo_name'])">Save MoMo</button>
    </div>

    <?php // Airtel Money
    $ai_enabled = !empty($cfg['pm_airtel_enabled']); ?>
    <div class="adm-card">
      <div class="adm-card-header" style="margin-bottom:14px">
        <div class="adm-card-title"><?php echo tp_icon('radio', 15); ?> Airtel Money (Manual)</div>
        <label class="adm-toggle"><input type="checkbox" name="pm_airtel_enabled" value="1" <?php echo $ai_enabled?'checked':''; ?>><span class="adm-toggle-track"></span></label>
      </div>
      <div class="adm-grid-2">
        <div class="adm-field"><label class="adm-label">Airtel Number</label><input class="adm-input" name="pm_airtel_number" value="<?php tp_e($cfg['pm_airtel_number']??''); ?>" placeholder="+233..."></div>
        <div class="adm-field"><label class="adm-label">Account Name</label><input class="adm-input" name="pm_airtel_name" value="<?php tp_e($cfg['pm_airtel_name']??''); ?>"></div>
      </div>
      <button type="button" class="adm-btn adm-btn-gold" onclick="saveSettings(['pm_airtel_enabled','pm_airtel_number','pm_airtel_name'])">Save Airtel</button>
    </div>

    <?php // USDT
    $usdt_enabled = !empty($cfg['pm_usdt_enabled']); ?>
    <div class="adm-card">
      <div class="adm-card-header" style="margin-bottom:14px">
        <div class="adm-card-title">₮ USDT Crypto</div>
        <label class="adm-toggle"><input type="checkbox" name="pm_usdt_enabled" value="1" <?php echo $usdt_enabled?'checked':''; ?>><span class="adm-toggle-track"></span></label>
      </div>
      <div class="adm-grid-2">
        <div class="adm-field"><label class="adm-label">Wallet Address</label><input class="adm-input" name="pm_usdt_address" value="<?php tp_e($cfg['pm_usdt_address']??''); ?>" placeholder="TRC20 or ERC20 address" style="font-family:monospace"></div>
        <div class="adm-field"><label class="adm-label">Network</label>
          <select class="adm-select" name="pm_usdt_network">
            <?php foreach(['TRC20'=>'TRC20 (Tron)','ERC20'=>'ERC20 (Ethereum)','BEP20'=>'BEP20 (BSC)'] as $k=>$v): ?>
            <option value="<?php tp_e($k); ?>" <?php echo ($cfg['pm_usdt_network']??'TRC20')===$k?'selected':''; ?>><?php tp_e($v); ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>
      <button type="button" class="adm-btn adm-btn-gold" onclick="saveSettings(['pm_usdt_enabled','pm_usdt_address','pm_usdt_network'])">Save USDT</button>
    </div>

    <?php // Chipper Cash
    $c_chipper = !empty($cfg['pm_chipper_enabled']); ?>
    <div class="adm-card">
      <div class="adm-card-header" style="margin-bottom:14px">
        <div class="adm-card-title">Chipper Cash (manual)</div>
        <label class="adm-toggle"><input type="checkbox" name="pm_chipper_enabled" value="1" <?php echo $c_chipper?'checked':''; ?>><span class="adm-toggle-track"></span></label>
      </div>
      <div class="adm-grid-2">
        <div class="adm-field"><label class="adm-label">Recipient number</label><input class="adm-input" name="pm_chipper_number" value="<?php tp_e($cfg['pm_chipper_number']??''); ?>" placeholder="e.g. 0535016011"></div>
        <div class="adm-field"><label class="adm-label">Recipient name</label><input class="adm-input" name="pm_chipper_name" value="<?php tp_e($cfg['pm_chipper_name']??''); ?>" placeholder="Name on the account"></div>
      </div>
      <div class="adm-field"><label class="adm-label">Instructions shown to users (one step per line; {number} and {name} are filled in)</label><textarea class="adm-textarea" name="pm_chipper_steps" rows="8"><?php tp_e((string)($cfg['pm_chipper_steps'] ?? '') ?: TipsterPayment::STEPS_CHIPPER); ?></textarea></div>
      <div class="adm-field"><label class="adm-label">Notice shown to users (leave empty for none)</label><input class="adm-input" name="pm_chipper_note" value="<?php tp_e(TipsterPayment::note('chipper')); ?>" maxlength="120"></div>
      <button type="button" class="adm-btn adm-btn-gold" onclick="saveSettings(['pm_chipper_enabled','pm_chipper_note','pm_chipper_number','pm_chipper_name','pm_chipper_steps'])">Save Chipper Cash</button>
    </div>

    <?php // Eversend
    $c_eversend = !empty($cfg['pm_eversend_enabled']); ?>
    <div class="adm-card">
      <div class="adm-card-header" style="margin-bottom:14px">
        <div class="adm-card-title">Eversend (manual)</div>
        <label class="adm-toggle"><input type="checkbox" name="pm_eversend_enabled" value="1" <?php echo $c_eversend?'checked':''; ?>><span class="adm-toggle-track"></span></label>
      </div>
      <div class="adm-grid-2">
        <div class="adm-field"><label class="adm-label">Recipient number</label><input class="adm-input" name="pm_eversend_number" value="<?php tp_e($cfg['pm_eversend_number']??''); ?>" placeholder="e.g. 0535016011"></div>
        <div class="adm-field"><label class="adm-label">Recipient name</label><input class="adm-input" name="pm_eversend_name" value="<?php tp_e($cfg['pm_eversend_name']??''); ?>" placeholder="Name on the account"></div>
      </div>
      <div class="adm-field"><label class="adm-label">Instructions shown to users (one step per line; {number} and {name} are filled in)</label><textarea class="adm-textarea" name="pm_eversend_steps" rows="8"><?php tp_e((string)($cfg['pm_eversend_steps'] ?? '') ?: TipsterPayment::STEPS_EVERSEND); ?></textarea></div>
      <div class="adm-field"><label class="adm-label">Notice shown to users (leave empty for none)</label><input class="adm-input" name="pm_eversend_note" value="<?php tp_e(TipsterPayment::note('eversend')); ?>" maxlength="120"></div>
      <button type="button" class="adm-btn adm-btn-gold" onclick="saveSettings(['pm_eversend_enabled','pm_eversend_note','pm_eversend_number','pm_eversend_name','pm_eversend_steps'])">Save Eversend</button>
    </div>

    <?php // Bank Transfer
    $bk_enabled = !empty($cfg['pm_bank_enabled']); ?>
    <div class="adm-card">
      <div class="adm-card-header" style="margin-bottom:14px">
        <div class="adm-card-title"><?php echo tp_icon('landmark', 15); ?> Bank Transfer</div>
        <label class="adm-toggle"><input type="checkbox" name="pm_bank_enabled" value="1" <?php echo $bk_enabled?'checked':''; ?>><span class="adm-toggle-track"></span></label>
      </div>
      <div class="adm-field"><label class="adm-label">Bank Details (shown to users)</label><textarea class="adm-textarea" name="pm_bank_details" rows="4" placeholder="Bank: GCB Bank&#10;Account: 1234567890&#10;Name: Naval Stakes Ltd"><?php tp_e($cfg['pm_bank_details']??''); ?></textarea></div>
      <button type="button" class="adm-btn adm-btn-gold" onclick="saveSettings(['pm_bank_enabled','pm_bank_details'])">Save Bank</button>
    </div>

  </div>

  <!-- SIGN-IN -->
  <?php elseif ($tab==='signin'): ?>
  <div class="adm-card">
    <div class="adm-card-header" style="margin-bottom:14px">
      <div class="adm-card-title">Continue with Google</div>
      <label class="adm-toggle"><input type="checkbox" name="google_enabled" value="1" <?php echo !empty($cfg['google_enabled'])?'checked':''; ?>><span class="adm-toggle-track"></span></label>
    </div>
    <p style="font-size:13px;color:var(--white4);margin-bottom:14px">Let members sign in or sign up with their Google account. Create an <b>OAuth client (Web application)</b> in Google Cloud Console → APIs &amp; Services → Credentials, then paste its details here. The button appears on the login and sign-up pages once this is on and both fields are filled.</p>
    <div class="adm-field"><label class="adm-label">Authorised redirect URI (copy this into Google)</label><input class="adm-input" readonly onclick="this.select()" value="<?php tp_e(TipsterGoogle::redirectUri()); ?>"></div>
    <div class="adm-grid-2">
      <div class="adm-field"><label class="adm-label">Client ID</label><input class="adm-input" name="google_client_id" value="<?php tp_e($cfg['google_client_id']??''); ?>" placeholder="123456-abc.apps.googleusercontent.com" autocomplete="off"></div>
      <div class="adm-field"><label class="adm-label">Client secret</label><input class="adm-input" name="google_client_secret" type="password" value="" placeholder="<?php echo !empty($cfg['google_client_secret'])?'Saved — leave blank to keep':'GOCSPX-…'; ?>" autocomplete="new-password"></div>
    </div>
    <p style="font-size:12px;color:var(--white5);margin-bottom:14px">Members with a matching verified Google email are linked to their existing account; new people get an account with a username made from their email. Accounts with two-factor authentication still enter their code after Google.</p>
    <button type="button" class="adm-btn adm-btn-gold" onclick="saveSettings(['google_enabled','google_client_id','google_client_secret'])">Save sign-in settings</button>
  </div>
  <!-- EMAIL CONFIG -->
  <?php elseif ($tab==='email'): ?>
  <div class="adm-card">
    <div class="adm-card-title" style="margin-bottom:20px"><?php echo tp_icon('mail', 15); ?> SMTP Email Configuration</div>
    <div style="background:rgba(245,166,35,.06);border:1px solid var(--goldline);border-radius:8px;padding:14px;font-size:13px;color:var(--white4);margin-bottom:20px">
      Leave blank to use PHP <code>mail()</code> as fallback. For better deliverability, configure SMTP below.
    </div>
    <label class="adm-toggle" style="margin-bottom:18px">
      <input type="checkbox" name="emails_enabled" value="1" <?php echo !empty($cfg['emails_enabled'])?'checked':''; ?>>
      <span class="adm-toggle-track"></span>
      <span style="font-size:13px;color:var(--white3)">Enable all email notifications</span>
    </label>
    <div class="adm-grid-2">
      <div class="adm-field"><label class="adm-label">SMTP Host</label><input class="adm-input" name="smtp_host" value="<?php tp_e($cfg['smtp_host']??''); ?>" placeholder="smtp.gmail.com"></div>
      <div class="adm-field"><label class="adm-label">SMTP Port</label><input class="adm-input" name="smtp_port" type="number" value="<?php tp_e($cfg['smtp_port']??'587'); ?>"></div>
      <div class="adm-field"><label class="adm-label">SMTP Username</label><input class="adm-input" name="smtp_user" value="<?php tp_e($cfg['smtp_user']??''); ?>" placeholder="you@gmail.com"></div>
      <div class="adm-field"><label class="adm-label">SMTP Password</label><input class="adm-input" name="smtp_pass" type="password" value="<?php tp_e($cfg['smtp_pass']??''); ?>" placeholder="App password"></div>
      <div class="adm-field"><label class="adm-label">From Email</label><input class="adm-input" name="smtp_from" value="<?php tp_e($cfg['smtp_from']??''); ?>" placeholder="noreply@yourdomain.com"></div>
    </div>
    <button type="button" class="adm-btn adm-btn-gold" onclick="saveSettings(['emails_enabled','smtp_host','smtp_port','smtp_user','smtp_pass','smtp_from'])">Save Email Config</button>
  </div>

  <!-- EMAIL TEMPLATES -->
  <?php elseif ($tab==='email-tpl'): ?>
  <div style="display:flex;flex-direction:column;gap:18px">
    <?php foreach ([
      'welcome'           => ['Welcome Email', 'Sent when user registers'],
      'subscription'      => ['Subscription Active', 'Sent when VIP plan is activated'],
      'topup_confirmed'   => ['Wallet Credited', 'Sent when wallet is topped up'],
      'expiry_reminder'   => ['VIP Expiry Reminder', 'Sent 1 day before VIP expires (via cron)'],
    ] as $key=>[$title,$sub]): ?>
    <div class="adm-card">
      <div class="adm-card-title" style="margin-bottom:4px"><?php tp_e($title); ?></div>
      <div style="font-size:12px;color:var(--white5);margin-bottom:16px"><?php tp_e($sub); ?></div>
      <div class="adm-field"><label class="adm-label">Subject</label><input class="adm-input" name="email_<?php tp_e($key); ?>_subject" value="<?php tp_e($cfg['email_'.$key.'_subject']??''); ?>" placeholder="Email subject line..."></div>
      <div class="adm-field"><label class="adm-label">Body <span style="font-weight:400;color:var(--white5)">— Variables: {user_name} {user_email} {site_name} {wallet_balance} {plan_name} {amount} {expiry_date} {vip_url} {topup_url} {pricing_url}</span></label><textarea class="adm-textarea" name="email_<?php tp_e($key); ?>_body" rows="6"><?php tp_e($cfg['email_'.$key.'_body']??''); ?></textarea></div>
      <button type="button" class="adm-btn adm-btn-gold adm-btn-sm" onclick="saveSettings(['email_<?php tp_e($key); ?>_subject','email_<?php tp_e($key); ?>_body'])">Save Template</button>
    </div>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>
</div>

<script>
(function(){ var pk=document.getElementById('social-pick'), file=document.getElementById('social-file'); if(!pk) return;
  function send(fd){ fd.append('_csrf',TP.csrf); fetch(TP.apiBase+'/admin/social-image',{method:'POST',body:fd}).then(function(r){return r.json()}).then(function(r){ alert(r.message); if(r.success) document.getElementById('social-prev').src=r.url; }).catch(function(){ alert('Upload failed. Please try again.'); }); }
  pk.onclick=function(){ file.click(); };
  file.onchange=function(){ if(!file.files[0]) return; var fd=new FormData(); fd.append('file',file.files[0]); send(fd); file.value=''; };
  document.getElementById('social-logo').onclick=function(){ var fd=new FormData(); fd.append('remove','1'); send(fd); };
})();
(function(){ var pk=document.getElementById('logo-pick'); if(!pk) return;
  function show(m,ok){ var a=document.getElementById('adm-settings-msg'); a.className='adm-alert '+(ok?'success':'error'); a.style.display='block'; a.textContent=m; setTimeout(function(){a.style.display='none'},3500); }
  function send(fd){ fd.append('_csrf',TP.csrf); fetch(TP.apiBase+'/admin/logo',{method:'POST',body:fd}).then(function(r){return r.json()}).then(function(r){ show(r.message||'',r.success); if(!r.success) return;
      var p=document.getElementById('logo-prev'); p.innerHTML=r.url?'<img src="'+r.url+'?v='+Date.now()+'" alt="" style="max-width:100%;max-height:100%">':'<span style="font-size:12px;color:var(--white5)">No logo</span>';
      var u=document.querySelector('[name=logo_url]'); if(u) u.value=r.path||''; document.getElementById('logo-rm').style.display=r.url?'':'none'; }).catch(function(){show('Network error.',false)}); }
  pk.onclick=function(){ document.getElementById('logo-file').click(); };
  document.getElementById('logo-file').onchange=function(){ if(!this.files[0]) return; var fd=new FormData(); fd.append('file',this.files[0]); send(fd); this.value=''; };
  document.getElementById('logo-rm').onclick=function(){ if(!confirm('Remove the logo?')) return; var fd=new FormData(); fd.append('remove','1'); send(fd); };
})();
function saveSettings(keys) {
  const data = new FormData();
  data.append('_csrf', TP.csrf);
  keys.forEach(k => {
    const el = document.querySelector('[name="' + k + '"]');
    if (!el) return;
    if (el.type === 'checkbox') { data.append(k, el.checked ? '1' : '0'); }
    else data.append(k, el.value);
  });
  const btn = event.target;
  const orig = btn.textContent;
  btn.disabled = true; btn.textContent = 'Saving…';
  fetch(TP.apiBase+'/admin/save-settings',{method:'POST',body:data})
    .then(r=>r.json()).then(r=>{
      btn.disabled=false; btn.textContent=orig;
      const msg = document.getElementById('adm-settings-msg');
      msg.className = 'adm-alert ' + (r.success?'success':'error');
      msg.style.display = 'block';
      msg.textContent = r.message;
      setTimeout(()=>msg.style.display='none', 3000);
    });
}
</script>
<?php require TIPSTER_ROOT.'/templates/admin/partials/admin_footer.php'; ?>
