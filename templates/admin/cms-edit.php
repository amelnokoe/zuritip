<?php if (!defined('TIPSTER_ROOT')) exit; require TIPSTER_ROOT.'/templates/admin/partials/admin_header.php';
$v = fn($k,$d='') => $row ? ($row->$k ?? $d) : $d; $isPost = $type === 'post'; ?>
<div class="adm-content">
  <div class="adm-page-title"><?php echo $row ? 'Edit' : 'New'; ?> <?php echo $isPost ? 'blog post' : 'page'; ?></div>
  <div id="cms-msg" class="adm-alert"></div>
  <form id="cms-form" class="cms-grid" onsubmit="return false">
    <input type="hidden" name="id" value="<?php echo (int)$v('id',0); ?>"><input type="hidden" name="type" value="<?php echo $type; ?>">
    <div>
      <div class="adm-card">
        <div class="adm-field"><label class="adm-label">Title</label><input class="adm-input" name="title" maxlength="200" value="<?php tp_e($v('title')); ?>" required></div>
        <div class="adm-field"><label class="adm-label">URL slug</label><div style="display:flex;align-items:center;gap:6px"><span style="color:var(--white4);font-size:12px;white-space:nowrap">/<?php echo $isPost?'blog/':''; ?></span><input class="adm-input" name="slug" maxlength="160" value="<?php tp_e($v('slug')); ?>" placeholder="auto from title"></div></div>
        <div class="adm-field"><label class="adm-label">Content <span style="color:var(--white4);font-weight:400">(Markdown)</span></label>
          <div class="cms-tools">
            <?php foreach ([['h','Heading','# '],['b','Bold','**'],['i','Italic','*'],['l','Link','['],['ul','List','- '],['q','Quote','> '],['img','Image','!['],['hr','Line','---']] as [$k,$lbl]): ?><button type="button" class="adm-btn adm-btn-ghost adm-btn-sm" data-md="<?php echo $k; ?>"><?php echo $lbl; ?></button><?php endforeach; ?>
            <label class="adm-btn adm-btn-ghost adm-btn-sm" style="cursor:pointer"><?php echo tp_icon('upload',13); ?> Upload image<input type="file" id="cms-up" accept="image/*" hidden></label>
            <button type="button" class="adm-btn adm-btn-ghost adm-btn-sm" id="cms-prev-btn"><?php echo tp_icon('eye',13); ?> Preview</button>
          </div>
          <textarea class="adm-textarea" id="cms-body" name="body" rows="18" style="font-family:var(--font-mono);line-height:1.6"><?php tp_e($v('body')); ?></textarea>
          <div id="cms-prev" class="cms-body cms-prev" style="display:none"></div>
        </div>
        <?php if ($isPost): ?><div class="adm-field"><label class="adm-label">Excerpt (shown in the blog list)</label><input class="adm-input" name="excerpt" maxlength="300" value="<?php tp_e($v('excerpt')); ?>"></div><?php endif; ?>
      </div>
      <?php if ($revisions): ?><div class="adm-card" style="margin-top:16px"><div class="adm-card-title" style="margin-bottom:10px">Earlier versions</div>
        <?php foreach ($revisions as $rv): ?><div style="display:flex;justify-content:space-between;align-items:center;padding:6px 0;border-top:1px solid rgba(255,255,255,.06);font-size:13px"><span><?php tp_e($rv->created_at); ?> — <?php tp_e($rv->title); ?></span><button type="button" class="adm-btn adm-btn-ghost adm-btn-sm" data-restore="<?php echo (int)$rv->id; ?>">Restore</button></div><?php endforeach; ?></div><?php endif; ?>
    </div>
    <div class="adm-sticky" data-tabs>
      <div class="adm-card" data-panel="Publish">
        <div class="adm-card-title" style="margin-bottom:12px">Publish</div>
        <div class="adm-field"><label class="adm-label">Status</label><select class="adm-select" name="status"><option value="draft" <?php echo $v('status','draft')==='draft'?'selected':''; ?>>Draft</option><option value="published" <?php echo $v('status')==='published'?'selected':''; ?>>Published</option></select></div>
        <div class="adm-field"><label class="adm-label">Publish at (optional — future date schedules it)</label><input class="adm-input" type="datetime-local" name="published_at" value="<?php echo $v('published_at') ? date('Y-m-d\TH:i', strtotime($v('published_at'))) : ''; ?>"></div>
        <?php if (!$isPost): ?>
        <label class="cms-chk"><input type="checkbox" name="in_nav" value="1" <?php echo $v('in_nav')?'checked':''; ?>> Show in top menu</label>
        <label class="cms-chk"><input type="checkbox" name="in_footer" value="1" <?php echo $v('in_footer')?'checked':''; ?>> Show in footer</label>
        <div class="adm-field" style="margin-top:8px"><label class="adm-label">Menu order</label><input class="adm-input" type="number" min="0" max="999" name="sort_order" value="<?php echo (int)$v('sort_order',0); ?>"></div><?php endif; ?>
        <div style="display:flex;gap:8px;margin-top:12px;flex-wrap:wrap"><button type="button" class="adm-btn adm-btn-gold" id="cms-save"><?php echo tp_icon('check',14); ?> Save</button>
          <?php if ($row): ?><a class="adm-btn adm-btn-ghost" target="_blank" rel="noopener" href="<?php echo tp_url(($isPost?'blog/':'').$row->slug); ?>">View</a><button type="button" class="adm-btn adm-btn-red" id="cms-del"><?php echo tp_icon('trash-2',14); ?></button><?php endif; ?></div>
      </div>
      <div class="adm-card" data-panel="SEO">
        <div class="adm-card-title" style="margin-bottom:12px">Search &amp; sharing (SEO)</div>
        <button type="button" class="adm-btn adm-btn-gold" style="width:100%;margin-bottom:14px" onclick="document.getElementById('cms-save').click()">Save page</button>
        <div class="adm-field"><label class="adm-label">Focus keyword</label><input class="adm-input" name="focus_keyword" maxlength="120" value="<?php tp_e($v('focus_keyword')); ?>" placeholder="e.g. football betting tips"></div>
        <div id="seo-serp" style="padding:10px;border-radius:10px;background:rgba(255,255,255,.04);margin-bottom:12px;font-family:arial,sans-serif"><div id="serp-t" style="color:#8ab4f8;font-size:16px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap"></div><div id="serp-u" style="color:#34a853;font-size:12px"></div><div id="serp-d" style="color:#bdc1c6;font-size:13px"></div></div>
        <div class="adm-field"><label class="adm-label">SEO title</label><input class="adm-input" name="seo_title" maxlength="120" value="<?php tp_e($v('seo_title')); ?>" placeholder="defaults to the title"></div>
        <div class="adm-field"><label class="adm-label">Meta description</label><textarea class="adm-textarea" name="seo_description" rows="3" maxlength="300"><?php tp_e($v('seo_description')); ?></textarea></div>
        <div class="adm-field"><label class="adm-label">Canonical URL (optional)</label><input class="adm-input" name="canonical_url" maxlength="500" value="<?php tp_e($v('canonical_url')); ?>" placeholder="only if this content lives elsewhere"></div>
        <div class="adm-field"><label class="adm-label">Social image URL</label><input class="adm-input" name="og_image" value="<?php tp_e($v('og_image')); ?>" placeholder="/uploads/cms/…"></div>
        <label class="cms-chk"><input type="checkbox" name="noindex" value="1" <?php echo $v('noindex')?'checked':''; ?>> Hide from search engines and the sitemap</label>
      </div>
      <div class="adm-card" data-panel="SEO" style="margin-top:16px"><div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px"><div class="adm-card-title">SEO analysis</div><span id="seo-score" class="adm-badge adm-badge-gray">—</span></div><div id="seo-checks" style="font-size:12px;color:var(--white3)">Analysing…</div>
      </div>
    </div>
  </form>
</div>
<style>.cms-grid{display:grid;grid-template-columns:minmax(0,1fr) 320px;gap:16px}@media(max-width:980px){.cms-grid{grid-template-columns:1fr}}
.cms-tools{display:flex;gap:6px;flex-wrap:wrap;margin-bottom:8px}.cms-chk{display:flex;gap:8px;align-items:center;font-size:13px;margin:6px 0;color:var(--white3)}.cms-prev{padding:14px;border:1px solid rgba(255,255,255,.1);border-radius:10px;max-height:480px;overflow:auto}</style>
<script>
(function(){
  var f=document.getElementById('cms-form'), msg=document.getElementById('cms-msg'), ta=document.getElementById('cms-body');
  function show(r){ msg.className='adm-alert '+(r.success?'success':'error'); msg.style.display='block'; msg.textContent=r.message||''; window.scrollTo({top:0,behavior:'smooth'}); }
  function call(a,fd,done){ fd.append('_csrf',TP.csrf); fetch(TP.apiBase+'/admin/cms/'+a,{method:'POST',body:fd}).then(function(r){return r.json()}).then(done).catch(function(){done({success:false,message:'Network error.'})}); }
  function ins(before,after,ph){ var s=ta.selectionStart,e=ta.selectionEnd,sel=ta.value.slice(s,e)||ph||''; ta.value=ta.value.slice(0,s)+before+sel+after+ta.value.slice(e); ta.focus(); ta.selectionStart=s+before.length; ta.selectionEnd=s+before.length+sel.length; }
  var map={h:function(){ins('## ','','Heading')},b:function(){ins('**','**','bold')},i:function(){ins('*','*','italic')},l:function(){ins('[','](https://)','link text')},ul:function(){ins('- ','','item')},q:function(){ins('> ','','quote')},img:function(){ins('![','](/uploads/cms/…)','description')},hr:function(){ins('\n---\n','')}};
  document.querySelectorAll('[data-md]').forEach(function(b){ b.onclick=map[b.dataset.md]; });
  document.getElementById('cms-save').onclick=function(){ var fd=new FormData(f); ['in_nav','in_footer','noindex'].forEach(function(k){ if(!f.elements[k]) return; fd.set(k,f.elements[k].checked?'1':'0'); });
    call('save',fd,function(r){ show(r); if(r.success && !f.elements.id.value){ location.href=TP.base+'/admin/cms-edit?id='+r.id; } }); };
  var del=document.getElementById('cms-del'); if(del) del.onclick=function(){ if(!confirm('Delete this permanently?')) return; var fd=new FormData(); fd.append('id',f.elements.id.value); call('delete',fd,function(r){ if(r.success) location.href=TP.base+'/admin/cms'; else show(r); }); };
  function esc(s){var d=document.createElement('div');d.textContent=s;return d.innerHTML}
  var anT=null; function analyse(){ var fd=new FormData(f); fd.delete('files'); call('seo-analyze',fd,function(r){ if(!r.success) return; var b=document.getElementById('seo-score'); b.textContent=r.score+'/100'; b.className='adm-badge '+(r.grade==='good'?'adm-badge-green':(r.grade==='ok'?'adm-badge-gold':'adm-badge-red')); document.getElementById('seo-checks').innerHTML=r.checks.map(function(c){ return '<div style="padding:4px 0;border-top:1px solid rgba(255,255,255,.05)"><span style="color:'+(c.status==='ok'?'#4ade80':(c.status==='warn'?'#f5a623':'#f87171'))+'">'+'<svg class="tp-i" width="14" height="14"><use href="<?php echo tp_url('public/icons/sprite.svg'); ?>#'+(c.status==='ok'?'circle-check':(c.status==='warn'?'alert-triangle':'circle-x'))+'"/></svg>'+'</span> <b>'+esc(c.label)+'</b><div style="color:var(--white4)">'+esc(c.detail)+'</div></div>'; }).join(''); }); }
  function serp(){ var t=(f.elements.seo_title.value||f.elements.title.value||'Page title'), d=f.elements.seo_description.value||'Add a meta description…'; document.getElementById('serp-t').textContent=t.slice(0,60)+(t.length>60?'…':''); document.getElementById('serp-d').textContent=d.slice(0,160)+(d.length>160?'…':''); document.getElementById('serp-u').textContent=location.host+'/'+((f.elements.slug&&f.elements.slug.value)||'…'); }
  ['title','slug','body','seo_title','seo_description','focus_keyword'].forEach(function(n){ var el=f.elements[n]; if(el) el.addEventListener('input',function(){ serp(); clearTimeout(anT); anT=setTimeout(analyse,700); }); }); serp(); analyse();
  var pv=document.getElementById('cms-prev'), pb=document.getElementById('cms-prev-btn');
  pb.onclick=function(){ if(pv.style.display==='none'){ var fd=new FormData(); fd.append('body',ta.value); call('preview',fd,function(r){ if(r.success){ pv.innerHTML=r.html; pv.style.display=''; ta.style.display='none'; pb.lastChild.textContent=' Edit'; } }); } else { pv.style.display='none'; ta.style.display=''; pb.lastChild.textContent=' Preview'; } };
  document.getElementById('cms-up').onchange=function(){ var file=this.files[0]; if(!file) return; var fd=new FormData(); fd.append('file',file); call('upload',fd,function(r){ show(r); if(r.success){ ins(r.markdown+'\n','',''); } }); this.value=''; };
  document.querySelectorAll('[data-restore]').forEach(function(b){ b.onclick=function(){ if(!confirm('Restore this earlier version? The current text is kept as a version too.')) return; var fd=new FormData(); fd.append('rev',b.dataset.restore); call('restore',fd,function(r){ show(r); if(r.success) setTimeout(function(){location.reload()},700); }); }; });
})();
</script>
<?php require TIPSTER_ROOT.'/templates/admin/partials/admin_footer.php'; ?>
