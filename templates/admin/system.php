<?php if (!defined('TIPSTER_ROOT')) exit; require TIPSTER_ROOT.'/templates/admin/partials/admin_header.php';
$sum = TipsterHealth::summary($health); $snaps = array_values(array_filter($backups, fn($b)=>$b['type']==='code'));
function sys_size($b){ return $b > 1048576 ? round($b/1048576,1).' MB' : max(1,round($b/1024)).' KB'; } ?>
<div class="adm-content">
  <div class="adm-page-title">Backups &amp; updates</div>
  <div id="sy-msg" class="adm-alert"></div>

  <div class="adm-card" data-panel="Update" style="margin-bottom:16px">
    <div class="adm-card-title" style="margin-bottom:8px">Software update <span style="font-weight:400;color:var(--white4)">· installed v<?php echo TIPSTER_VER; ?></span></div>
    <p id="up-info" style="color:var(--white3);font-size:14px;margin:0 0 10px"><?php echo $latest && version_compare($latest, TIPSTER_VER, '>') ? 'Version <b>'.tp_h($latest).'</b> is available.' : 'No update known'.($checked ? ' (checked '.tp_h($checked).')' : '').'.'; ?></p>
    <div style="display:flex;gap:8px;flex-wrap:wrap"><button class="adm-btn adm-btn-ghost adm-btn-sm" id="up-check">Check for updates</button><button class="adm-btn adm-btn-gold adm-btn-sm" id="up-apply" style="display:none">Back up &amp; update now</button></div>
    <p style="color:var(--white4);font-size:12px;margin:10px 0 0">Before updating, your code and database are backed up automatically. The new version is signature-checked and health-tested; if it does not start, the previous version is restored automatically. Your config, uploads and modules are never overwritten.</p>
  </div>

  <div class="adm-card" data-panel="Backups" style="margin-bottom:16px">
    <div style="display:flex;justify-content:space-between;gap:10px;flex-wrap:wrap;align-items:center;margin-bottom:10px"><div class="adm-card-title">Backups</div>
      <div style="display:flex;gap:8px;flex-wrap:wrap"><button class="adm-btn adm-btn-gold adm-btn-sm" data-bk="db">Back up database</button><button class="adm-btn adm-btn-ghost adm-btn-sm" data-bk="full">Database + uploads &amp; modules</button></div></div>
    <div class="adm-table-wrap"><table class="adm-table"><thead><tr><th>Created (UTC)</th><th>Type</th><th>Reason</th><th>Version</th><th>Size</th><th></th></tr></thead><tbody>
    <?php foreach ($backups as $b): ?><tr><td><?php tp_e(str_replace('T',' ',substr($b['created'],0,16))); ?></td><td><?php tp_e($b['type']); ?></td><td><?php tp_e($b['label']); ?></td><td>v<?php tp_e($b['version']); ?></td><td><?php echo sys_size($b['size']); ?></td>
      <td style="white-space:nowrap">
        <?php if ($b['type'] !== 'code'): ?><a class="adm-btn adm-btn-ghost adm-btn-sm" href="<?php echo tp_url('admin/backup-download').'?f='.rawurlencode($b['name']); ?>">Download</a>
          <button class="adm-btn adm-btn-ghost adm-btn-sm" data-restore="db" data-name="<?php tp_e($b['name']); ?>">Restore DB</button><?php endif; ?>
        <?php if ($b['type'] === 'full'): ?><button class="adm-btn adm-btn-ghost adm-btn-sm" data-restore="files" data-name="<?php tp_e($b['name']); ?>">Restore files</button><?php endif; ?>
        <?php if ($b['type'] === 'code'): ?><button class="adm-btn adm-btn-ghost adm-btn-sm" data-rollback="1" data-name="<?php tp_e($b['name']); ?>">Roll back code</button><?php endif; ?>
        <button class="adm-btn adm-btn-ghost adm-btn-sm" data-del="1" data-name="<?php tp_e($b['name']); ?>">Delete</button></td></tr>
    <?php endforeach; if (!$backups): ?><tr><td colspan="6" style="color:var(--white4)">No backups yet.</td></tr><?php endif; ?></tbody></table></div>
    <form id="bk-set" onsubmit="return false" style="display:flex;gap:12px;flex-wrap:wrap;align-items:end;margin-top:14px">
      <label style="font-size:13px"><input type="checkbox" name="auto" value="1" <?php echo $cfg['auto']!=='0' ? 'checked':''; ?>> Automatic backups (needs the cron job)</label>
      <label style="font-size:13px">Every <input class="adm-input" style="width:70px;display:inline-block" type="number" min="1" name="interval" value="<?php echo $cfg['interval']; ?>"> hours</label>
      <label style="font-size:13px">Keep last <input class="adm-input" style="width:70px;display:inline-block" type="number" min="1" max="60" name="keep" value="<?php echo $cfg['keep']; ?>"> automatic backups</label>
      <button class="adm-btn adm-btn-ghost adm-btn-sm" id="bk-save">Save</button></form>
    <p style="color:var(--white4);font-size:12px;margin:10px 0 0">Backups are stored in <code>storage/backups</code> (blocked from the web) and never contain <code>config.php</code>. Download a copy off the server regularly — a backup on the same server will not help if the server is lost. Restoring the database signs everyone out.</p>
  </div>

  <div class="adm-card" data-panel="Health">
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px"><div class="adm-card-title">Health check <span class="adm-badge <?php echo $sum==='ok'?'adm-badge-green':($sum==='warn'?'adm-badge-gold':'adm-badge-red'); ?>"><?php echo $sum==='ok'?'All good':($sum==='warn'?'Needs attention':'Problems'); ?></span></div><button class="adm-btn adm-btn-ghost adm-btn-sm" onclick="location.reload()">Re-run</button></div>
    <?php foreach ($health as $h): ?><div style="display:flex;gap:10px;padding:6px 0;border-bottom:1px solid rgba(255,255,255,.06);font-size:13px"><span style="width:18px;color:<?php echo $h['status']==='ok'?'#4ade80':($h['status']==='warn'?'#f5a623':'#f87171'); ?>"><?php echo tp_icon($h['status']==='ok'?'circle-check':($h['status']==='warn'?'alert-triangle':'circle-x'),16); ?></span><b style="min-width:190px;color:var(--white)"><?php tp_e($h['label']); ?></b><span style="color:var(--white3);overflow-wrap:anywhere"><?php tp_e($h['detail']); ?></span></div><?php endforeach; ?>
  </div>
</div>
<script>
(function(){
  var msg=document.getElementById('sy-msg');
  function show(r){ msg.className='adm-alert '+(r.success?'success':'error'); msg.style.display='block'; msg.textContent=r.message||''; window.scrollTo(0,0); }
  function post(a,o,done,btn){ var fd=new FormData(); fd.append('_csrf',TP.csrf); for(var k in o) fd.append(k,o[k]); if(btn) btn.disabled=true;
    fetch(TP.apiBase+'/admin/system/'+a,{method:'POST',body:fd}).then(function(r){return r.text()}).then(function(t){ var j; try{ j=JSON.parse(t);}catch(e){ j={success:false,message:'The server returned an unexpected response (it may be restarting). Reload the page.'}; } if(btn) btn.disabled=false; done(j); }).catch(function(){ if(btn) btn.disabled=false; done({success:false,message:'Network error.'}); }); }
  document.querySelectorAll('[data-bk]').forEach(function(b){ b.onclick=function(){ post('backup-create',{type:b.dataset.bk},function(r){ show(r); if(r.success) setTimeout(function(){location.reload()},900); },b); }; });
  document.querySelectorAll('[data-del]').forEach(function(b){ b.onclick=function(){ if(!confirm('Delete this backup permanently?')) return; post('backup-delete',{name:b.dataset.name},function(r){ show(r); if(r.success) setTimeout(function(){location.reload()},700); },b); }; });
  document.querySelectorAll('[data-restore]').forEach(function(b){ b.onclick=function(){ var w=b.dataset.restore==='db'?'This REPLACES the current database with the backup. A safety copy of the current state is taken first.':'This overwrites files in uploads/ and modules/ with the backup copies.'; var t=prompt(w+'\n\nType RESTORE to continue:'); if(t!=='RESTORE') return; post('restore-'+b.dataset.restore,{name:b.dataset.name,confirm:t},function(r){ show(r); if(r.success && b.dataset.restore==='db') setTimeout(function(){location.href=TP.base+'/admin'},2500); },b); }; });
  document.querySelectorAll('[data-rollback]').forEach(function(b){ b.onclick=function(){ if(!confirm('Restore the code from this snapshot? The database is not changed — if the update changed the database, restore its matching DB backup too.')) return; post('rollback',{name:b.dataset.name},function(r){ show(r); if(r.success) setTimeout(function(){location.reload()},1500); },b); }; });
  document.getElementById('bk-save').onclick=function(){ var f=document.getElementById('bk-set'); post('backup-settings',{auto:f.auto.checked?'1':'0',interval:f.interval.value,keep:f.keep.value},show,this); };
  var ap=document.getElementById('up-apply');
  document.getElementById('up-check').onclick=function(){ post('update-check',{},function(r){ show(r.success?{success:true,message:r.available?('Version '+r.latest+' is available.'):'You are on the latest version.'}:r); document.getElementById('up-info').innerHTML=''; var p=document.createElement('span'); p.textContent=r.success&&r.available?('Version '+r.latest+' is available.'+(r.changelog?' — '+r.changelog:'')):(r.success?'You are up to date.':''); document.getElementById('up-info').appendChild(p); ap.style.display=r.success&&r.available?'':'none'; },this); };
  ap.onclick=function(){ if(!confirm('Back up and update now? The site shows a short maintenance message while files are replaced.')) return; ap.textContent='Updating…'; post('update-apply',{},function(r){ ap.textContent='Back up & update now'; show(r); if(r.success) setTimeout(function(){location.reload()},2500); },ap); };
  <?php if ($latest && version_compare($latest, TIPSTER_VER, '>')): ?>ap.style.display='';<?php endif; ?>
})();
</script>
<?php require TIPSTER_ROOT.'/templates/admin/partials/admin_footer.php'; ?>
