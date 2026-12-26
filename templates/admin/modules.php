<?php if (!defined('TIPSTER_ROOT')) exit; require TIPSTER_ROOT.'/templates/admin/partials/admin_header.php';
$badge = ['loaded'=>['adm-badge-green','Running'],'disabled'=>['adm-badge-gray','Disabled'],'error'=>['adm-badge-red','Crashed — disabled'],'unlicensed'=>['adm-badge-gold','Not licensed'],'incompatible'=>['adm-badge-gold','Incompatible']];
?>
<div class="adm-content">
  <div class="adm-page-title">Modules</div>
  <div class="tp-tabs" style="display:flex;gap:8px;margin-bottom:18px;flex-wrap:wrap">
    <button class="adm-btn adm-btn-gold" data-tab="inst"><?php echo tp_icon('puzzle',14); ?> Installed (<?php echo count($rows); ?>)</button>
    <button class="adm-btn adm-btn-ghost" data-tab="market"><?php echo tp_icon('store',14); ?> Marketplace</button>
    <button class="adm-btn adm-btn-ghost" data-tab="upload"><?php echo tp_icon('upload',14); ?> Upload package</button>
  </div>
  <div id="mod-msg" class="adm-alert"></div>

  <div data-pane="inst">
  <?php if (!$rows): ?><div class="adm-card"><p style="color:var(--white3)">No modules installed yet. Browse the Marketplace or upload a package.</p></div><?php endif; ?>
  <div class="mod-grid">
  <?php foreach ($rows as $x): $m=$x['row']; $man=$x['man']; [$bc,$bl]=$badge[$x['state']] ?? ['adm-badge-gray',$x['state']]; ?>
    <div class="adm-card mod-card">
      <div class="adm-card-header"><div class="adm-card-title"><?php echo tp_icon($man['icon'] ?? 'puzzle',18); ?> <?php tp_e($m->name); ?></div><span class="adm-badge <?php echo $bc; ?>"><?php tp_e($bl); ?></span></div>
      <p style="color:var(--white3);font-size:13px;margin-bottom:10px"><?php tp_e($man['description'] ?? ''); ?></p>
      <div style="font-size:12px;color:var(--white4);margin-bottom:10px">v<?php tp_e($m->version); ?> · <?php tp_e($man['author'] ?? 'Unknown'); ?> ·
        <?php echo $m->signed ? '<span style="color:var(--green,#10b981)">Signed by KSN Studio</span>' : '<span style="color:var(--gold)">Unsigned (dev)</span>'; ?>
        <?php if (!empty($man['paid'])): ?> · <span style="color:var(--gold)">Paid</span><?php endif; ?></div>
      <?php if ($m->last_error): ?><div class="adm-alert error" style="display:block;font-size:12px"><?php tp_e($m->last_error); ?></div><?php endif; ?>
      <div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:8px">
        <?php if ($m->status === 'enabled'): ?><button class="adm-btn adm-btn-ghost adm-btn-sm" data-act="toggle" data-slug="<?php tp_e($m->slug); ?>" data-on="0"><?php echo tp_icon('power',14); ?> Disable</button>
        <?php else: ?><button class="adm-btn adm-btn-gold adm-btn-sm" data-act="toggle" data-slug="<?php tp_e($m->slug); ?>" data-on="1"><?php echo tp_icon('power',14); ?> Enable</button><?php endif; ?>
        <?php if ($x['backups']): ?><button class="adm-btn adm-btn-ghost adm-btn-sm" data-act="rollback" data-slug="<?php tp_e($m->slug); ?>" data-file="<?php tp_e($x['backups'][0]['file']); ?>" data-confirm="Restore the saved copy of v<?php tp_e($x['backups'][0]['version']); ?>? Database changes made by other versions are not reverted."><?php echo tp_icon('rotate-ccw',14); ?> Restore saved v<?php tp_e($x['backups'][0]['version']); ?></button><?php endif; ?>
        <button class="adm-btn adm-btn-red adm-btn-sm" data-act="uninstall" data-slug="<?php tp_e($m->slug); ?>" data-confirm="Remove <?php tp_e($m->name); ?>? Click OK to remove it and KEEP its data. (Use Cancel to abort.)"><?php echo tp_icon('trash-2',14); ?> Remove</button>
      </div>
    </div>
  <?php endforeach; ?>
  </div>
  </div>

  <div data-pane="market" style="display:none">
    <div class="adm-card" id="market-box"><p style="color:var(--white3)">Loading marketplace…</p></div>
  </div>

  <div data-pane="upload" style="display:none">
    <div class="adm-card" style="max-width:640px">
      <div class="adm-card-header"><div class="adm-card-title">Upload a module package (.zip)</div></div>
      <p style="color:var(--white3);font-size:13px;margin-bottom:12px">Modules are checked for a valid KSN Studio signature before anything is written to disk.
        <?php if ($canUnsigned): ?><br><span style="color:var(--gold)">Development mode: unsigned packages are allowed on this install.</span><?php else: ?><br>Unsigned packages are refused on this install.<?php endif; ?></p>
      <input type="file" id="mod-file" accept=".zip" class="adm-input"><br><br>
      <button class="adm-btn adm-btn-gold" id="mod-up"><?php echo tp_icon('upload',14); ?> Install package</button>
    </div>
  </div>
</div>
<style>.mod-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(300px,1fr));gap:16px}.mod-card{min-width:0}</style>
<script>
(function(){
  var msg=document.getElementById('mod-msg');
  function show(r){ msg.className='adm-alert '+(r.success?'success':'error'); msg.style.display='block'; msg.textContent=r.message||''; window.scrollTo({top:0,behavior:'smooth'}); if(r.success) setTimeout(function(){location.reload()},1000); }
  function call(a,data,done,files){ var fd=new FormData(); fd.append('_csrf',TP.csrf); for(var k in data) fd.append(k,data[k]); if(files) for(var f in files) fd.append(f,files[f]);
    fetch(TP.apiBase+'/admin/modules/'+a,{method:'POST',body:fd}).then(function(r){return r.json()}).then(done).catch(function(){done({success:false,message:'Network error.'})}); }
  document.querySelectorAll('[data-tab]').forEach(function(b){ b.onclick=function(){
    document.querySelectorAll('[data-tab]').forEach(function(x){x.className='adm-btn '+(x===b?'adm-btn-gold':'adm-btn-ghost')});
    document.querySelectorAll('[data-pane]').forEach(function(p){p.style.display=p.dataset.pane===b.dataset.tab?'':'none'});
    if(b.dataset.tab==='market') loadMarket(false); }; });
  document.addEventListener('click',function(e){ var b=e.target.closest('[data-act]'); if(!b) return;
    if(b.dataset.confirm && !confirm(b.dataset.confirm)) return;
    b.disabled=true; var d={slug:b.dataset.slug}; if(b.dataset.on!==undefined) d.on=b.dataset.on; if(b.dataset.file) d.file=b.dataset.file;
    var act=b.dataset.act==='install'?'market-install':b.dataset.act;
    call(act,d,function(r){ b.disabled=false; show(r); }); });
  document.getElementById('mod-up').onclick=function(){ var f=document.getElementById('mod-file').files[0]; if(!f){show({success:false,message:'Choose a .zip file first.'});return;} this.disabled=true; var self=this; call('upload',{},function(r){self.disabled=false;show(r)},{package:f}); };
  function poll(ref,slug,n){ call('market-order',{reference:ref,slug:slug},function(r){ if(r.success&&r.status==='paid'){ show(r); loadMarket(true); return; } if(n>0&&r.success) setTimeout(function(){poll(ref,slug,n-1)},5000); else show(r.success?{success:false,message:'Still waiting for the payment to be confirmed. Click Buy again to re-check, or refresh in a minute.'}:r); }); }
  document.addEventListener('click',function(e){ var b=e.target.closest('[data-buy]'); if(!b) return; var email=prompt('Email address for your receipt:'); if(!email) return; b.disabled=true;
    call('market-buy',{slug:b.dataset.buy,email:email},function(r){ b.disabled=false; if(!r.success){ show(r); return; }
      if(r.manual){ show({success:true,message:'Order '+r.reference+' ('+r.amount_label+'). '+r.instructions+' — once KSN Studio confirms your payment, click Buy again to install.'}); return; }
      window.open(r.checkout_url,'_blank','noopener'); show({success:true,message:'Complete the payment in the new tab. This page will detect it automatically…'}); poll(r.reference,b.dataset.buy,36); }); });
  function vcmp(a,b){ a=String(a).split(/[.+-]/).map(Number); b=String(b).split(/[.+-]/).map(Number); for(var i=0;i<Math.max(a.length,b.length);i++){ var x=a[i]||0,y=b[i]||0; if(x!==y) return x<y?-1:1; } return 0; }
  function esc(s){ var d=document.createElement('div'); d.textContent=s==null?'':s; return d.innerHTML; }
  function loadMarket(force){ var box=document.getElementById('market-box'); box.innerHTML='<p style="color:var(--white3)">Loading marketplace…</p>';
    call('catalog',{force:force?'1':'0'},function(r){
      if(!r.success){ box.innerHTML='<div class="adm-alert error" style="display:block">'+esc(r.message)+'</div><button class="adm-btn adm-btn-ghost adm-btn-sm" id="mk-retry">Retry</button>'; document.getElementById('mk-retry').onclick=function(){loadMarket(true)}; return; }
      var installed={}; <?php echo 'installed='.json_encode(array_column(array_map(fn($x)=>['s'=>$x['row']->slug,'v'=>$x['row']->version],$rows),'v','s')).';'; ?>
      var h='<div class="mod-grid">'; (r.modules||[]).forEach(function(m){
        var cur=installed[m.slug], upd=cur && m.version && vcmp(cur,m.version)<0, btn='';
        if(cur && !upd) btn='<span class="adm-badge adm-badge-green">Installed v'+esc(cur)+'</span>';
        else if(m.paid && !m.entitled) btn='<button class="adm-btn adm-btn-gold adm-btn-sm" data-buy="'+esc(m.slug)+'">Buy — '+esc(m.price_label||'Paid')+'</button>';
        else btn='<button class="adm-btn adm-btn-gold adm-btn-sm" data-act="install" data-slug="'+esc(m.slug)+'">'+(upd?'Update to v'+esc(m.version):'Install')+'</button>';
        h+='<div class="adm-card mod-card"><div class="adm-card-header"><div class="adm-card-title">'+esc(m.name)+'</div><span class="adm-badge adm-badge-gray">v'+esc(m.version)+'</span></div><p style="color:var(--white3);font-size:13px;margin-bottom:10px">'+esc(m.description)+'</p><div style="font-size:12px;color:var(--white4);margin-bottom:10px">'+esc(m.category||'')+' · '+(m.paid?esc(m.price_label||'Paid'):'Free')+'</div>'+(m.changelog?'<div style="font-size:12px;color:var(--white4);margin-bottom:10px">What’s new: '+esc(m.changelog)+'</div>':'')+btn+'</div>'; });
      box.innerHTML=(r.modules&&r.modules.length?h+'</div>':'<p style="color:var(--white3)">No modules published yet.</p>')+'<div style="margin-top:14px"><button class="adm-btn adm-btn-ghost adm-btn-sm" id="mk-refresh">Refresh</button></div>';
      document.getElementById('mk-refresh').onclick=function(){loadMarket(true)}; }); }
})();
</script>
<?php require TIPSTER_ROOT.'/templates/admin/partials/admin_footer.php'; ?>
