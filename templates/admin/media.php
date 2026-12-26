<?php if (!defined('TIPSTER_ROOT')) exit; require TIPSTER_ROOT.'/templates/admin/partials/admin_header.php'; ?>
<div class="adm-content">
  <div class="adm-page-title">Media</div>
  <div id="md-msg" class="adm-alert"></div>
  <div class="adm-card" style="margin-bottom:16px"><label class="adm-btn adm-btn-gold" style="cursor:pointer"><?php echo tp_icon('upload',14); ?> Upload image<input type="file" id="md-up" accept="image/*" hidden></label>
    <span style="color:var(--white4);font-size:12px;margin-left:10px">JPG, PNG, GIF, WebP · max 5 MB · SVG is not accepted (security)</span></div>
  <div class="md-grid">
  <?php foreach ($media as $m): ?>
    <div class="adm-card md-item"><img src="<?php echo tp_url($m->filename); ?>" alt="<?php tp_e($m->alt); ?>" loading="lazy">
      <div style="font-size:11px;color:var(--white4);margin:8px 0;word-break:break-all"><?php tp_e($m->orig_name); ?> · <?php echo (int)$m->width; ?>×<?php echo (int)$m->height; ?></div>
      <input class="adm-input" style="font-size:11px;margin-bottom:6px" readonly value="![<?php tp_e(pathinfo((string)$m->orig_name,PATHINFO_FILENAME)); ?>](/<?php tp_e($m->filename); ?>)" onclick="this.select()">
      <input class="adm-input md-alt" style="font-size:12px;margin-bottom:6px" placeholder="Alt text" value="<?php tp_e($m->alt); ?>" data-id="<?php echo (int)$m->id; ?>">
      <button class="adm-btn adm-btn-red adm-btn-sm" data-del="<?php echo (int)$m->id; ?>"><?php echo tp_icon('trash-2',13); ?> Delete</button></div>
  <?php endforeach; if (!$media) echo '<p style="color:var(--white4)">No images yet.</p>'; ?>
  </div>
</div>
<style>.md-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(200px,1fr));gap:14px}.md-item{min-width:0}.md-item img{width:100%;height:130px;object-fit:cover;border-radius:10px}</style>
<script>
(function(){ var msg=document.getElementById('md-msg');
  function call(a,fd,done){ fd.append('_csrf',TP.csrf); fetch(TP.apiBase+'/admin/cms/'+a,{method:'POST',body:fd}).then(function(r){return r.json()}).then(done).catch(function(){done({success:false,message:'Network error.'})}); }
  function show(r){ msg.className='adm-alert '+(r.success?'success':'error'); msg.style.display='block'; msg.textContent=r.message||''; }
  document.getElementById('md-up').onchange=function(){ var fd=new FormData(); fd.append('file',this.files[0]); call('upload',fd,function(r){ show(r); if(r.success) setTimeout(function(){location.reload()},600); }); };
  document.querySelectorAll('[data-del]').forEach(function(b){ b.onclick=function(){ if(!confirm('Delete this image? Pages using it will show a broken image.')) return; var fd=new FormData(); fd.append('id',b.dataset.del); call('media-delete',fd,function(r){ show(r); if(r.success) setTimeout(function(){location.reload()},500); }); }; });
  document.querySelectorAll('.md-alt').forEach(function(i){ i.onchange=function(){ var fd=new FormData(); fd.append('id',i.dataset.id); fd.append('alt',i.value); call('media-alt',fd,show); }; });
})();
</script>
<?php require TIPSTER_ROOT.'/templates/admin/partials/admin_footer.php'; ?>
