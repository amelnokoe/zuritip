<?php if (!defined('TIPSTER_ROOT')) exit; require TIPSTER_ROOT.'/templates/admin/partials/admin_header.php'; ?>
<div class="adm-content">
  <div class="adm-page-title">SEO</div>
  <div id="se-msg" class="adm-alert"></div>
  <div class="adm-card" data-panel="General" style="margin-bottom:16px">
    <div class="adm-card-title" style="margin-bottom:10px">General &amp; schema</div>
    <form id="se-form" onsubmit="return false"><div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(280px,1fr));gap:0 16px">
      <div class="adm-field"><label class="adm-label">Title template</label><input class="adm-input" name="seo_title_template" value="<?php tp_e($cfg['seo_title_template']); ?>"><small style="color:var(--white4)">Variables: %title% %sep% %site%</small></div>
      <div class="adm-field"><label class="adm-label">Separator</label><input class="adm-input" name="seo_title_sep" maxlength="3" value="<?php tp_e($cfg['seo_title_sep']); ?>"></div>
      <div class="adm-field"><label class="adm-label">Home page title</label><input class="adm-input" name="seo_title" value="<?php tp_e($cfg['seo_title']); ?>"></div>
      <div class="adm-field"><label class="adm-label">Home page description</label><input class="adm-input" name="seo_description" value="<?php tp_e($cfg['seo_description']); ?>"></div>
      <div class="adm-field"><label class="adm-label">Default social image URL</label><input class="adm-input" name="seo_og_image" value="<?php tp_e($cfg['seo_og_image']); ?>"></div>
      <div class="adm-field"><label class="adm-label">Organization name (schema)</label><input class="adm-input" name="seo_org_name" value="<?php tp_e($cfg['seo_org_name']); ?>" placeholder="defaults to the site name"></div>
      <div class="adm-field"><label class="adm-label">Organization logo URL</label><input class="adm-input" name="seo_org_logo" value="<?php tp_e($cfg['seo_org_logo']); ?>"></div>
      <div class="adm-field"><label class="adm-label">Twitter / X handle</label><input class="adm-input" name="seo_twitter" value="<?php tp_e($cfg['seo_twitter']); ?>" placeholder="yoursite"></div>
      <div class="adm-field"><label class="adm-label">Google Search Console code</label><input class="adm-input" name="gsc_verification" value="<?php tp_e($cfg['gsc_verification']); ?>"></div>
      <div class="adm-field"><label class="adm-label">Bing Webmaster code</label><input class="adm-input" name="bing_verification" value="<?php tp_e($cfg['bing_verification']); ?>"></div></div>
      <div class="adm-field"><label class="adm-label">Social profile URLs (one per line, https only — added to schema as sameAs)</label><textarea class="adm-textarea" name="seo_social" rows="3"><?php tp_e($cfg['seo_social']); ?></textarea></div>
      <div class="adm-field"><label class="adm-label">Extra robots.txt lines</label><textarea class="adm-textarea" name="seo_robots_extra" rows="3"><?php tp_e($cfg['seo_robots_extra']); ?></textarea><small style="color:var(--white4)">Live at <a href="<?php echo tp_url('robots.txt'); ?>" target="_blank" rel="noopener" style="color:var(--gold)">/robots.txt</a> · sitemap at <a href="<?php echo tp_url('sitemap.xml'); ?>" target="_blank" rel="noopener" style="color:var(--gold)">/sitemap.xml</a></small></div>
      <label style="display:block;font-size:13px;margin-bottom:12px"><input type="checkbox" name="seo_noindex" value="1" <?php echo $cfg['seo_noindex']==='1'?'checked':''; ?>> Ask search engines not to index this whole site (use only while building)</label>
      <div class="adm-savebar"><button class="adm-btn adm-btn-gold" id="se-save">Save</button></div></form>
  </div>

  <div class="adm-card" data-panel="Redirects" style="margin-bottom:16px">
    <div class="adm-card-title" style="margin-bottom:10px">Redirects</div>
    <form id="rd-form" onsubmit="return false" style="display:flex;gap:8px;flex-wrap:wrap;align-items:end;margin-bottom:12px">
      <div><label class="adm-label">From path</label><input class="adm-input" name="from" placeholder="/old-page" style="min-width:200px"></div>
      <div><label class="adm-label">To (path or URL)</label><input class="adm-input" name="to" placeholder="/new-page" style="min-width:240px"></div>
      <div><label class="adm-label">Type</label><select class="adm-select" name="code"><option value="301">301 permanent</option><option value="302">302 temporary</option><option value="307">307 temporary</option><option value="410">410 gone</option></select></div>
      <button class="adm-btn adm-btn-gold" id="rd-add">Add</button></form>
    <div class="adm-table-wrap"><table class="adm-table"><thead><tr><th>From</th><th>To</th><th>Type</th><th>Hits</th><th></th></tr></thead><tbody>
    <?php foreach ($redirects as $r): ?><tr><td><code><?php tp_e($r->from_path); ?></code></td><td style="overflow-wrap:anywhere"><?php tp_e($r->to_url ?: '—'); ?></td><td><?php echo (int)$r->code; ?></td><td><?php echo (int)$r->hits; ?></td><td><button class="adm-btn adm-btn-ghost adm-btn-sm" data-act="redirect-delete" data-id="<?php echo (int)$r->id; ?>">Delete</button></td></tr>
    <?php endforeach; if (!$redirects): ?><tr><td colspan="5" style="color:var(--white4)">No redirects. When you change the slug of a published page, a 301 is added automatically.</td></tr><?php endif; ?></tbody></table></div>
    <p style="font-size:12px;color:var(--white4);margin:10px 0 0">Redirects apply to addresses that would otherwise show “page not found”; they never override a live page and cannot target admin or system paths.</p>
  </div>

  <div class="adm-card" data-panel="404 monitor" style="margin-bottom:16px">
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px"><div class="adm-card-title">404 monitor</div><button class="adm-btn adm-btn-ghost adm-btn-sm" data-act="404-clear" data-id="0">Clear log</button></div>
    <div class="adm-table-wrap"><table class="adm-table"><thead><tr><th>Missing path</th><th>Hits</th><th>Last seen</th><th>Referrer</th><th></th></tr></thead><tbody>
    <?php foreach ($log404 as $r): ?><tr><td><code><?php tp_e($r->path); ?></code></td><td><?php echo (int)$r->hits; ?></td><td><?php tp_e(substr($r->last_seen,0,16)); ?></td><td style="max-width:220px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap"><?php tp_e($r->referrer ?: '—'); ?></td>
      <td style="white-space:nowrap"><button class="adm-btn adm-btn-ghost adm-btn-sm" data-fix="<?php tp_e($r->path); ?>">Redirect…</button> <button class="adm-btn adm-btn-ghost adm-btn-sm" data-act="404-delete" data-id="<?php echo (int)$r->id; ?>">Ignore</button></td></tr>
    <?php endforeach; if (!$log404): ?><tr><td colspan="5" style="color:var(--white4)">No broken links recorded.</td></tr><?php endif; ?></tbody></table></div>
  </div>

  <div class="adm-card" data-panel="Page scores" style="margin-bottom:16px">
    <div class="adm-card-title" style="margin-bottom:10px">Page scores (lowest first)</div>
    <div class="adm-table-wrap"><table class="adm-table"><thead><tr><th>Page</th><th>Focus keyword</th><th>Score</th></tr></thead><tbody>
    <?php foreach ($scores as $s): ?><tr><td><a href="<?php echo tp_url('admin/cms-edit?id='.(int)$s->id); ?>"><?php tp_e($s->title); ?></a> <span style="color:var(--white4)">/<?php echo $s->type==='post'?'blog/':''; tp_e($s->slug); ?></span></td><td><?php tp_e($s->focus_keyword ?: '—'); ?></td><td><?php if ($s->seo_score !== null): $sc=(int)$s->seo_score; ?><span class="adm-badge <?php echo $sc>=80?'adm-badge-green':($sc>=50?'adm-badge-gold':'adm-badge-red'); ?>"><?php echo $sc; ?></span><?php else: ?>—<?php endif; ?></td></tr>
    <?php endforeach; ?></tbody></table></div>
  </div>

  <div class="adm-card" data-panel="Import / export">
    <div class="adm-card-title" style="margin-bottom:10px">Import / export (Rank Math-style CSV)</div>
    <p style="color:var(--white3);font-size:13px;margin:0 0 12px">Coming from a WordPress site with Rank Math? Export your redirections and page SEO data to CSV and import them here. Column names are matched flexibly (e.g. <code>source</code>, <code>destination</code>, <code>type</code>; <code>slug</code>, <code>rank_math_title</code>, <code>rank_math_description</code>, <code>rank_math_focus_keyword</code>). Rank Math title variables like %title% and %sitename% are converted. Only exact-match redirects are imported. The Rank Math plugin itself cannot run on Naval Stakes — these are native equivalents.</p>
    <div style="display:flex;gap:16px;flex-wrap:wrap">
      <div><b style="font-size:13px">Redirects</b><br><input type="file" id="csv-rd" accept=".csv,text/csv"> <button class="adm-btn adm-btn-ghost adm-btn-sm" data-imp="import-redirects" data-file="csv-rd">Import</button> <a class="adm-btn adm-btn-ghost adm-btn-sm" href="<?php echo tp_url('admin/seo-export?what=redirects'); ?>">Export</a></div>
      <div><b style="font-size:13px">Page SEO fields (matched by slug)</b><br><input type="file" id="csv-pg" accept=".csv,text/csv"> <button class="adm-btn adm-btn-ghost adm-btn-sm" data-imp="import-pages" data-file="csv-pg">Import</button> <a class="adm-btn adm-btn-ghost adm-btn-sm" href="<?php echo tp_url('admin/seo-export?what=pages'); ?>">Export</a></div>
    </div>
  </div>
</div>
<script>(function(){ var m=document.getElementById('se-msg');
 function show(r){ m.className='adm-alert '+(r.success?'success':'error'); m.style.display='block'; m.textContent=r.message||''; window.scrollTo(0,0); }
 function post(a,fd,cb){ fd.append('_csrf',TP.csrf); fetch(TP.apiBase+'/admin/seo/'+a,{method:'POST',body:fd}).then(function(r){return r.json()}).then(cb).catch(function(){cb({success:false,message:'Network error.'})}); }
 function reload(r){ show(r); if(r.success) setTimeout(function(){location.reload()},700); }
 document.getElementById('se-save').onclick=function(){ var f=document.getElementById('se-form'), fd=new FormData(f); fd.set('seo_noindex',f.elements.seo_noindex.checked?'1':'0'); post('save',fd,show); };
 document.getElementById('rd-add').onclick=function(){ post('redirect-add',new FormData(document.getElementById('rd-form')),reload); };
 document.querySelectorAll('[data-act]').forEach(function(b){ b.onclick=function(){ if(b.dataset.act==='404-clear' && !confirm('Clear the whole 404 log?')) return; var fd=new FormData(); fd.append('id',b.dataset.id); post(b.dataset.act,fd,reload); }; });
 document.querySelectorAll('[data-fix]').forEach(function(b){ b.onclick=function(){ var to=prompt('Redirect '+b.dataset.fix+' to (path like /tips or full URL):','/'); if(!to) return; var fd=new FormData(); fd.append('from',b.dataset.fix); fd.append('to',to); fd.append('code','301'); post('redirect-add',fd,reload); }; });
 document.querySelectorAll('[data-imp]').forEach(function(b){ b.onclick=function(){ var i=document.getElementById(b.dataset.file); if(!i.files.length){ show({success:false,message:'Choose a CSV file first.'}); return; } var fd=new FormData(); fd.append('csv',i.files[0]); post(b.dataset.imp,fd,reload); }; });
})();</script>
<?php require TIPSTER_ROOT.'/templates/admin/partials/admin_footer.php'; ?>
