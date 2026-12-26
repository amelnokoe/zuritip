<?php if (!defined('TIPSTER_ROOT')) exit; require TIPSTER_ROOT.'/templates/admin/partials/admin_header.php';
$stateMap = ['active'=>['adm-badge-green','Active'],'trial'=>['adm-badge-gold','Trial / dev'],'stale'=>['adm-badge-gold','Needs re-validation'],'locked'=>['adm-badge-red','Locked'],'invalid'=>['adm-badge-red','Invalid'],'unlicensed'=>['adm-badge-gray','Not activated']];
[$bc,$bl] = $stateMap[$lic['state']] ?? ['adm-badge-gray', $lic['state']];
?>
<div class="adm-content">
  <div class="adm-page-title">License</div>
  <div class="adm-grid-2">
    <div class="adm-card">
      <div class="adm-card-header"><div class="adm-card-title">Status</div><span class="adm-badge <?php echo $bc; ?>"><?php tp_e($bl); ?></span></div>
      <p style="color:var(--white3);font-size:13px;margin-bottom:14px"><?php tp_e($lic['message']); ?></p>
      <table class="adm-table"><tbody>
        <tr><td>License key</td><td><code><?php tp_e($lic['key'] ? substr($lic['key'],0,8).'••••••••'.substr($lic['key'],-4) : '—'); ?></code></td></tr>
        <tr><td>Category</td><td><?php tp_e($lic["category"] ?: "—"); ?></td></tr>
        <tr><td>Domain</td><td><?php tp_e(TIPSTER_HOST); ?></td></tr>
        <tr><td>Installation ID</td><td><code style="font-size:11px"><?php tp_e(TipsterLicense::installId()); ?></code></td></tr>
        <?php if (!empty($lic['notice'])): ?><tr><td>Subscription</td><td><?php tp_e($lic['notice']['text']); ?></td></tr><?php endif; ?>
        <tr><td>License expires</td><td><?php tp_e($lic['expires'] ? substr($lic['expires'],0,10) : ($lic['state']==='active' ? 'Never (lifetime)' : '—')); ?></td></tr>
        <tr><td>Token valid until</td><td><?php tp_e($lic['valid_until'] ? substr($lic['valid_until'],0,16) : '—'); ?></td></tr>
        <tr><td>Last server check</td><td><?php tp_e($lic['last_check'] ?: '—'); ?></td></tr>
        <tr><td>Modules</td><td><?php tp_e($lic['modules'] ? implode(', ', $lic['modules']) : '—'); ?></td></tr>
        <tr><td>License server</td><td style="word-break:break-all"><?php tp_e(TipsterLicense::api()); ?></td></tr>
      </tbody></table>
      <?php if ($lic['key']): ?>
      <div style="display:flex;gap:10px;margin-top:16px;flex-wrap:wrap">
        <button class="adm-btn adm-btn-ghost" id="lic-refresh"><?php echo tp_icon('refresh-cw',14); ?> Re-validate now</button>
        <button class="adm-btn adm-btn-red" id="lic-deact" data-confirm="Release this license from this domain?"><?php echo tp_icon('power',14); ?> Deactivate</button>
      </div>
      <?php endif; ?>
    </div>
    <div class="adm-card">
      <div class="adm-card-header"><div class="adm-card-title">License server</div></div>
      <p style="color:var(--white3);font-size:13px;margin-bottom:14px">The KSN Studio server that issues and verifies licenses. Moving it to another domain never invalidates activations. Leave blank to use the built-in address.</p>
      <p style="font-size:13px;margin-bottom:12px">Currently using: <code style="font-family:var(--font-mono)"><?php tp_e(TipsterLicense::api()); ?></code></p>
      <div class="adm-field"><label class="adm-label">Server address</label><input class="adm-input" id="srv-url" value="<?php tp_e((string)TipsterDB::getSetting('zynkara_api_custom','')); ?>" placeholder="<?php tp_e(TipsterLicense::defaultApi()); ?>" autocomplete="off" spellcheck="false"></div>
      <div id="srv-msg" class="adm-alert"></div>
      <div style="display:flex;gap:10px;margin-top:8px;flex-wrap:wrap"><button class="adm-btn adm-btn-ghost" id="srv-test"><?php echo tp_icon('refresh-cw',14); ?> Test connection</button><button class="adm-btn adm-btn-gold" id="srv-save"><?php echo tp_icon('check',14); ?> Save server</button></div>
    </div>
    <div class="adm-card">
      <?php $activated = !empty($lic['key']) && empty($lic['dev']) && in_array($lic['state'], ['active','stale'], true); ?>
      <div class="adm-card-header"><div class="adm-card-title"><?php echo $activated ? 'License activation' : 'Activate a license'; ?></div></div>
      <?php if ($activated): ?>
      <p style="margin-bottom:14px"><span class="adm-badge adm-badge-green">&#10003; Activated</span></p>
      <p style="color:var(--white3);font-size:13px;margin-bottom:14px">This site is activated. You only need to enter a key again if you were given a different or upgraded one.</p>
      <button type="button" class="adm-btn adm-btn-ghost" id="lic-change" aria-expanded="false" aria-controls="lic-form"><?php echo tp_icon('key-round',14); ?> Change license key</button>
      <?php endif; ?>
      <div id="lic-form"<?php if ($activated) echo ' style="display:none;margin-top:16px"'; ?>>
      <p style="color:var(--white3);font-size:13px;margin-bottom:14px">Licenses are issued and verified by the KSN Studio licensing server and bound to this domain and installation. Developer/owner licenses are issued per installation from the KSN Studio Control Panel.</p>
      <div class="adm-field"><label class="adm-label">License key</label><input class="adm-input" id="lic-key" placeholder="ZYN-XXXX-XXXX-XXXX-XXXX" style="font-family:var(--font-mono);text-transform:uppercase" autocomplete="off"></div>
      <div id="lic-msg" class="adm-alert"></div>
      <button class="adm-btn adm-btn-gold" id="lic-go" style="margin-top:8px"><?php echo tp_icon('key-round',14); ?> Activate</button>
      </div>
    </div>
  </div>
</div>
<script>
(function(){
  function call(path, data, done){ var fd=new FormData(); fd.append('_csrf',TP.csrf); for(var k in data) fd.append(k,data[k]);
    fetch(TP.apiBase+path,{method:'POST',body:fd}).then(function(r){return r.json()}).then(done).catch(function(){done({success:false,message:'Network error.'})}); }
  function show(r){ var m=document.getElementById('lic-msg'); m.className='adm-alert '+(r.success?'success':'error'); m.style.display='block'; m.textContent=r.message||''; if(r.success) setTimeout(function(){location.reload()},900); }
  function srv(mode){ call('/admin/license/server',{mode:mode,url:document.getElementById('srv-url').value},function(r){ var m=document.getElementById('srv-msg'); m.className='adm-alert '+(r.success?'success':'error'); m.style.display='block'; m.textContent=r.message||''; if(r.success&&mode==='save') setTimeout(function(){location.reload()},1200); }); }
  document.getElementById('srv-test').onclick=function(){ srv('test'); }; document.getElementById('srv-save').onclick=function(){ srv('save'); };
  var ch=document.getElementById('lic-change'); if(ch) ch.onclick=function(){ var f=document.getElementById('lic-form'), open=f.style.display==='none'; f.style.display=open?'block':'none'; ch.setAttribute('aria-expanded',open); if(open) document.getElementById('lic-key').focus(); };
  var go=document.getElementById('lic-go'); if(go) go.onclick=function(){ call('/admin/license/activate',{license_key:document.getElementById('lic-key').value},show); };
  var rf=document.getElementById('lic-refresh'); if(rf) rf.onclick=function(){ call('/admin/license/refresh',{},show); };
  var dc=document.getElementById('lic-deact'); if(dc) dc.addEventListener('click',function(){ if(!confirm('Release this license from this domain?')) return; call('/admin/license/deactivate',{},show); });
})();
</script>
<?php require TIPSTER_ROOT.'/templates/admin/partials/admin_footer.php'; ?>
