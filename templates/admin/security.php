<?php if (!defined('TIPSTER_ROOT')) exit; require TIPSTER_ROOT.'/templates/admin/partials/admin_header.php'; ?>
<div class="adm-content">
  <div class="adm-page-title">Security</div>
  <div id="sc-msg" class="adm-alert<?php echo isset($_GET['required']) ? ' error' : ''; ?>" style="<?php echo isset($_GET['required']) ? 'display:block' : ''; ?>"><?php if (isset($_GET['required'])) echo 'Your administrator requires two-factor authentication for staff. Turn it on to continue.'; ?></div>
  <div class="adm-card" style="margin-bottom:16px">
    <div class="adm-card-title" style="margin-bottom:8px">Two-factor authentication <span class="adm-badge <?php echo $on?'adm-badge-green':'adm-badge-gray'; ?>"><?php echo $on?'On':'Off'; ?></span></div>
    <p style="color:var(--white3);font-size:13px;margin:0 0 12px">Adds a 6-digit code from an authenticator app (Google Authenticator, Authy, Microsoft Authenticator, 1Password…) when you sign in, so a stolen password alone is not enough.</p>
    <?php if (!$on): ?>
      <div id="sc-start"><button class="adm-btn adm-btn-gold" id="sc-begin">Set up two-factor</button></div>
      <div id="sc-setup" style="display:none">
        <ol style="color:var(--white3);font-size:13px;line-height:1.8;padding-left:18px">
          <li>In your authenticator app choose <b>Add account → Enter a setup key</b>.</li>
          <li>Account: <b><?php tp_e($me->email); ?></b> · Key (time-based): <code id="sc-key" style="font-size:15px;letter-spacing:2px;user-select:all"></code> <a id="sc-uri" href="#" style="color:var(--gold)">open in app</a></li>
          <li>Enter the 6-digit code the app shows:</li></ol>
        <div style="display:flex;gap:8px;flex-wrap:wrap"><input class="adm-input" id="sc-code" inputmode="numeric" maxlength="7" placeholder="123456" style="max-width:160px"><button class="adm-btn adm-btn-gold" id="sc-enable">Turn on</button></div>
      </div>
    <?php else: ?>
      <p style="font-size:13px;color:var(--white3)">Recovery codes left: <b><?php echo (int)$left; ?></b> of 8. Each can be used once if you lose your phone.</p>
      <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:end">
        <div><label class="adm-label">Your password</label><input class="adm-input" type="password" id="sc-pw" autocomplete="current-password"></div>
        <div><label class="adm-label">Current code</label><input class="adm-input" id="sc-code" inputmode="numeric" maxlength="11" placeholder="123456" style="max-width:150px"></div>
        <button class="adm-btn adm-btn-ghost" id="sc-regen">New recovery codes</button><button class="adm-btn adm-btn-red" id="sc-off">Turn off</button></div>
    <?php endif; ?>
    <div id="sc-codes" style="display:none;margin-top:14px;padding:14px;border-radius:12px;background:rgba(245,166,35,.08);border:1px solid rgba(245,166,35,.3)"><b>Save these recovery codes now</b> — they are shown only once.<pre id="sc-codes-list" style="font-size:15px;line-height:1.8;margin:8px 0 0;user-select:all"></pre></div>
  </div>
  <?php if (TipsterAuth::can('settings')): ?><div class="adm-card"><div class="adm-card-title" style="margin-bottom:8px">Staff policy</div>
    <label style="font-size:13px"><input type="checkbox" id="sc-policy" <?php echo $policy?'checked':''; ?>> Require two-factor for every staff account (they are sent here to set it up before using the admin area)</label>
    <p style="color:var(--white4);font-size:12px;margin:8px 0 0">If someone loses their phone and recovery codes, an administrator can reset their two-factor from Team &amp; roles.</p></div><?php endif; ?>
</div>
<script>(function(){ var m=document.getElementById('sc-msg');
 function show(r){ m.className='adm-alert '+(r.success?'success':'error'); m.style.display='block'; m.textContent=r.message||''; }
 function post(a,o,cb){ var fd=new FormData(); fd.append('_csrf',TP.csrf); for(var k in o) fd.append(k,o[k]); fetch(TP.apiBase+'/account/2fa/'+a,{method:'POST',body:fd}).then(function(r){return r.json()}).then(cb).catch(function(){cb({success:false,message:'Network error.'})}); }
 function codes(r){ show(r); if(r.success && r.recovery){ document.getElementById('sc-codes-list').textContent=r.recovery.join('\n'); document.getElementById('sc-codes').style.display='block'; } }
 function $(i){return document.getElementById(i)}
 if($('sc-begin')) $('sc-begin').onclick=function(){ post('begin',{},function(r){ if(!r.success) return show(r); $('sc-key').textContent=r.secret; $('sc-uri').href=r.uri; $('sc-start').style.display='none'; $('sc-setup').style.display='block'; }); };
 if($('sc-enable')) $('sc-enable').onclick=function(){ post('enable',{code:$('sc-code').value},function(r){ codes(r); if(r.success){ $('sc-setup').style.display='none'; var b=document.createElement('button'); b.className='adm-btn adm-btn-gold'; b.textContent='I saved them — continue'; b.onclick=function(){location.href=TP.base+'/admin'}; $('sc-codes').appendChild(b);} }); };
 if($('sc-off')) $('sc-off').onclick=function(){ if(!confirm('Turn off two-factor?')) return; post('disable',{password:$('sc-pw').value,code:$('sc-code').value},function(r){ show(r); if(r.success) setTimeout(function(){location.reload()},800); }); };
 if($('sc-regen')) $('sc-regen').onclick=function(){ post('recovery',{password:$('sc-pw').value,code:$('sc-code').value},codes); };
 if($('sc-policy')) $('sc-policy').onchange=function(){ post('policy',{on:this.checked?'1':'0'},show); };
})();</script>
<?php require TIPSTER_ROOT.'/templates/admin/partials/admin_footer.php'; ?>
