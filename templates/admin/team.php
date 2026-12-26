<?php if (!defined('TIPSTER_ROOT')) exit; require TIPSTER_ROOT.'/templates/admin/partials/admin_header.php'; $me = TipsterAuth::currentUser(); ?>
<div class="adm-content">
  <div class="adm-page-title">Team &amp; roles</div>
  <div id="tm-msg" class="adm-alert"></div>
  <div class="adm-card" style="margin-bottom:16px">
    <div class="adm-card-title" style="margin-bottom:10px">Staff</div>
    <div class="adm-table-wrap"><table class="adm-table"><thead><tr><th>Name</th><th>Email</th><th>Role</th><th>Status</th><th>2FA</th></tr></thead><tbody>
    <?php foreach ($staff as $s): ?><tr><td><?php tp_e($s->name); ?><?php echo (int)$s->id === (int)$me->id ? ' <span class="adm-badge adm-badge-gray">you</span>' : ''; ?></td><td style="font-family:monospace;font-size:12px"><?php tp_e($s->email); ?></td>
      <td><?php if ((int)$s->id === (int)$me->id): ?><?php tp_e(TipsterRoles::label($s->role)); ?><?php else: ?>
        <select class="adm-select tm-role" data-uid="<?php echo (int)$s->id; ?>" style="min-width:170px"><?php foreach (TipsterRoles::all() as $k=>$r): ?><option value="<?php echo $k; ?>" <?php echo $s->role===$k?'selected':''; ?>><?php tp_e($r[0]); ?></option><?php endforeach; ?><option value="member">Remove staff access (member)</option></select><?php endif; ?></td>
      <td><?php tp_e($s->status); ?></td><td><?php if ($s->totp_enabled): ?><span class="adm-badge adm-badge-green">On</span><?php if ((int)$s->id !== (int)$me->id): ?> <button class="adm-btn adm-btn-ghost adm-btn-sm tm-2fa" data-uid="<?php echo (int)$s->id; ?>">Reset</button><?php endif; else: ?><span class="adm-badge adm-badge-gray">Off</span><?php endif; ?></td></tr><?php endforeach; ?></tbody></table></div>
  </div>
  <div class="adm-card" style="margin-bottom:16px">
    <div class="adm-card-title" style="margin-bottom:10px">Give someone a role</div>
    <p style="color:var(--white4);font-size:13px;margin:0 0 10px">The person must already have registered an account on this site. Staff roles never change what they see as a member.</p>
    <form id="tm-form" onsubmit="return false" style="display:flex;gap:10px;flex-wrap:wrap;align-items:end">
      <div><label class="adm-label">Member email</label><input class="adm-input" name="email" type="email" required style="min-width:260px"></div>
      <div><label class="adm-label">Role</label><select class="adm-select" name="role"><?php foreach (TipsterRoles::all() as $k=>$r): ?><option value="<?php echo $k; ?>" <?php echo $k==='tipster'?'selected':''; ?>><?php tp_e($r[0]); ?></option><?php endforeach; ?></select></div>
      <button class="adm-btn adm-btn-gold" id="tm-go">Assign</button></form>
  </div>
  <div class="adm-card" style="margin-bottom:16px"><div class="adm-card-title" style="margin-bottom:10px">Custom roles</div>
    <p style="color:var(--white4);font-size:13px;margin:0 0 10px">Build your own role from the permissions below, then assign it above. Custom roles can never manage roles or people. Only grant <b>Site settings</b>, <b>Backups &amp; updates</b> and <b>License</b> to people you fully trust.</p>
    <?php foreach (TipsterRoles::all() as $k=>$r): if (!TipsterRoles::isCustom($k)) continue; ?><div style="display:flex;gap:10px;align-items:center;padding:6px 0;border-top:1px solid rgba(255,255,255,.06)"><b><?php tp_e($r[0]); ?></b> <code><?php tp_e($k); ?></code> <span style="color:var(--white4);font-size:12px;flex:1"><?php tp_e(implode(', ', $r[2])); ?></span><button class="adm-btn adm-btn-ghost adm-btn-sm cr-edit" data-k="<?php tp_e($k); ?>" data-l="<?php tp_e($r[0]); ?>" data-d="<?php tp_e($r[1]); ?>" data-p="<?php tp_e(implode(',', $r[2])); ?>">Edit</button><button class="adm-btn adm-btn-red adm-btn-sm cr-del" data-k="<?php tp_e($k); ?>">Delete</button></div><?php endforeach; ?>
    <form id="cr-form" onsubmit="return false" style="margin-top:12px"><div style="display:flex;gap:10px;flex-wrap:wrap"><div><label class="adm-label">Role name</label><input class="adm-input" name="label" maxlength="60" required></div><div><label class="adm-label">Key (a–z, 0–9, _)</label><input class="adm-input" name="slug" maxlength="25" required placeholder="e.g. moderator"></div><div style="flex:1;min-width:220px"><label class="adm-label">Description</label><input class="adm-input" name="description" maxlength="255"></div></div>
    <div style="display:flex;flex-wrap:wrap;gap:6px 18px;margin:10px 0"><?php foreach (TipsterRoles::PERMS as $pk=>$pl): if (in_array($pk, TipsterRoles::FORBIDDEN, true)) continue; ?><label style="font-size:13px"><input type="checkbox" name="perms[]" value="<?php echo $pk; ?>"> <?php tp_e($pl); ?></label><?php endforeach; ?></div><button class="adm-btn adm-btn-gold" id="cr-save">Save role</button></form></div>
  <div class="adm-card"><div class="adm-card-title" style="margin-bottom:10px">What each role can do</div>
    <div class="adm-table-wrap"><table class="adm-table"><thead><tr><th>Permission</th><?php foreach (TipsterRoles::all() as $r): ?><th><?php tp_e($r[0]); ?></th><?php endforeach; ?></tr></thead><tbody>
    <?php foreach (TipsterRoles::PERMS as $pk=>$pl): ?><tr><td><?php tp_e($pl); ?></td><?php foreach (array_keys(TipsterRoles::all()) as $rk): ?><td style="text-align:center;color:<?php echo TipsterRoles::can($rk,$pk)?'#4ade80':'var(--white5)'; ?>"><?php echo TipsterRoles::can($rk,$pk)?'●':'–'; ?></td><?php endforeach; ?></tr><?php endforeach; ?></tbody></table></div>
    <?php foreach (TipsterRoles::all() as $r): ?><p style="font-size:12px;color:var(--white4);margin:8px 0 0"><b style="color:var(--white3)"><?php tp_e($r[0]); ?>:</b> <?php tp_e($r[1]); ?></p><?php endforeach; ?></div>
</div>
<script>(function(){ var m=document.getElementById('tm-msg');
 function show(r){ m.className='adm-alert '+(r.success?'success':'error'); m.style.display='block'; m.textContent=r.message||''; }
 function post(o,cb){ var fd=new FormData(); fd.append('_csrf',TP.csrf); for(var k in o) fd.append(k,o[k]); fetch(TP.apiBase+'/admin/role',{method:'POST',body:fd}).then(function(r){return r.json()}).then(cb).catch(function(){cb({success:false,message:'Network error.'})}); }
 document.querySelectorAll('.tm-role').forEach(function(s){ s.onchange=function(){ post({user_id:s.dataset.uid,role:s.value},function(r){ show(r); if(r.success) setTimeout(function(){location.reload()},800); }); }; });
 function rpost(a,fd,cb){ fd.append('_csrf',TP.csrf); fetch(TP.apiBase+'/admin/roles/'+a,{method:'POST',body:fd}).then(function(r){return r.json()}).then(cb).catch(function(){cb({success:false,message:'Network error.'})}); }
 document.getElementById('cr-save').onclick=function(){ var f=document.getElementById('cr-form'); if(!f.reportValidity()) return; rpost('save',new FormData(f),function(r){ show(r); if(r.success) setTimeout(function(){location.reload()},800); }); };
 document.querySelectorAll('.cr-del').forEach(function(b){ b.onclick=function(){ if(!confirm('Delete this role?')) return; var fd=new FormData(); fd.append('slug',b.dataset.k); rpost('delete',fd,function(r){ show(r); if(r.success) setTimeout(function(){location.reload()},800); }); }; });
 document.querySelectorAll('.cr-edit').forEach(function(b){ b.onclick=function(){ var f=document.getElementById('cr-form'); f.label.value=b.dataset.l; f.slug.value=b.dataset.k; f.description.value=b.dataset.d; var ps=b.dataset.p.split(','); f.querySelectorAll('[name="perms[]"]').forEach(function(c){ c.checked=ps.indexOf(c.value)>-1; }); f.scrollIntoView({behavior:'smooth'}); }; });
 document.querySelectorAll('.tm-2fa').forEach(function(b){ b.onclick=function(){ var pw=prompt('Reset this person\'s two-factor. Enter YOUR password to confirm:'); if(!pw) return; var fd=new FormData(); fd.append('_csrf',TP.csrf); fd.append('user_id',b.dataset.uid); fd.append('password',pw); fetch(TP.apiBase+'/account/2fa/reset',{method:'POST',body:fd}).then(function(r){return r.json()}).then(function(r){ show(r); if(r.success) setTimeout(function(){location.reload()},800); }); }; });
 document.getElementById('tm-go').onclick=function(){ var f=document.getElementById('tm-form'); if(!f.reportValidity()) return; post({email:f.email.value,role:f.role.value},function(r){ show(r); if(r.success) setTimeout(function(){location.reload()},800); }); };
})();</script>
<?php require TIPSTER_ROOT.'/templates/admin/partials/admin_footer.php'; ?>
