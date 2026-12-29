<?php if (!defined('TIPSTER_ROOT')) exit; require TIPSTER_ROOT.'/templates/admin/partials/admin_header.php'; ?>
<div class="adm-content">
  <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;margin-bottom:18px">
    <div class="adm-page-title" style="margin:0">Pages &amp; Blog</div>
    <div style="display:flex;gap:8px"><a class="adm-btn adm-btn-gold" href="<?php echo tp_url('admin/cms-edit'); ?>"><?php echo tp_icon('plus',14); ?> New page</a><a class="adm-btn adm-btn-ghost" href="<?php echo tp_url('admin/cms-edit?type=post'); ?>"><?php echo tp_icon('plus',14); ?> New blog post</a></div>
  </div>
  <div class="adm-card" data-panel="Pages shown" style="margin-bottom:18px">
    <div class="adm-card-title" style="margin-bottom:6px">Pages shown on the site and in the app</div>
    <p style="color:var(--white4);font-size:12px;margin:0 0 10px">Write the text first with Edit (you can preview it while it is off). Switch a page on to show it in the site footer and in the app.</p>
    <?php foreach (TipsterPages::rows() as $pg): $on = TipsterCms::isLive($pg); $blanks = preg_match('/\[[^\]\n]+\](?!\()/', (string)$pg->body); ?>
    <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;padding:10px 0;border-top:1px solid rgba(255,255,255,.07)">
      <b style="flex:1;min-width:160px"><?php tp_e($pg->title); ?></b>
      <?php if ($blanks): ?><span class="adm-badge adm-badge-gold">Has [blanks] to fill in</span><?php endif; ?>
      <span class="adm-badge <?php echo $on?'adm-badge-green':'adm-badge-gray'; ?>"><?php echo $on?'On':'Off'; ?></span>
      <a class="adm-btn adm-btn-sm adm-btn-ghost" href="<?php echo tp_url('admin/cms-edit?id='.$pg->id); ?>">Edit</a>
      <a class="adm-btn adm-btn-sm adm-btn-ghost" href="<?php echo tp_url($pg->slug); ?>" target="_blank" rel="noopener">Preview</a>
      <button type="button" class="adm-btn adm-btn-sm <?php echo $on?'adm-btn-ghost':'adm-btn-gold'; ?>" data-page="<?php tp_e($pg->slug); ?>" data-on="<?php echo $on?'0':'1'; ?>" data-blanks="<?php echo $blanks?'1':'0'; ?>"><?php echo $on?'Turn off':'Turn on'; ?></button>
    </div>
    <?php endforeach; ?>
  </div>
  <script>
  document.querySelectorAll('[data-page]').forEach(function(b){ b.addEventListener('click', function(){
    if (b.dataset.on === '1' && b.dataset.blanks === '1' && !confirm('This page still has [blanks] to fill in. Show it anyway?')) return;
    var d = new FormData(); d.append('_csrf', TP.csrf); d.append('slug', b.dataset.page); d.append('on', b.dataset.on); b.disabled = true;
    fetch(TP.apiBase + '/admin/page-switch', { method:'POST', body:d, credentials:'same-origin' }).then(function(r){ return r.json(); })
      .then(function(j){ if (j.success) location.reload(); else { alert(j.message); b.disabled = false; } }).catch(function(){ alert('Network error.'); b.disabled = false; });
  }); });
  </script>
  <div data-panel="All pages and posts">
  <div style="display:flex;gap:8px;margin-bottom:14px"><?php foreach (['all'=>'All','page'=>'Pages','post'=>'Posts'] as $k=>$l): ?><a class="adm-btn adm-btn-sm <?php echo $type===$k?'adm-btn-gold':'adm-btn-ghost'; ?>" href="<?php echo tp_url('admin/cms?type='.$k); ?>#tab=All%20pages%20and%20posts"><?php echo $l; ?></a><?php endforeach; ?></div>
  <div class="adm-card"><div style="overflow-x:auto"><table class="adm-table"><thead><tr><th>Title</th><th>Type</th><th>URL</th><th>Status</th><th>Shown in</th><th>SEO</th><th>Updated</th></tr></thead><tbody>
  <?php foreach ($items as $it): $live = $it->status==='published' && (!$it->published_at || strtotime($it->published_at)<=time()); $sched = $it->status==='published' && !$live; ?>
    <tr><td><a href="<?php echo tp_url('admin/cms-edit?id='.$it->id); ?>"><b><?php tp_e($it->title); ?></b></a></td>
      <td><?php echo $it->type==='post'?'Post':'Page'; ?></td>
      <td><a href="<?php echo tp_url(($it->type==='post'?'blog/':'').$it->slug); ?>" target="_blank" rel="noopener"><code>/<?php echo ($it->type==='post'?'blog/':'').tp_h($it->slug); ?></code></a></td>
      <td><span class="adm-badge <?php echo $live?'adm-badge-green':($sched?'adm-badge-gold':'adm-badge-gray'); ?>"><?php echo $live?'Live':($sched?'Scheduled':'Draft'); ?></span><?php if ($it->noindex): ?> <span class="adm-badge adm-badge-gray" title="Hidden from search engines and the sitemap">noindex</span><?php endif; ?></td>
      <td><?php echo trim(($it->in_nav?'Menu ':'').($it->in_footer?'Footer':'')) ?: '—'; ?></td><td><?php if ($it->seo_score !== null): $sc=(int)$it->seo_score; ?><span class="adm-badge <?php echo $sc>=80?'adm-badge-green':($sc>=50?'adm-badge-gold':'adm-badge-red'); ?>"><?php echo $sc; ?></span><?php else: ?>—<?php endif; ?></td><td><?php tp_e(substr((string)$it->updated_at,0,16)); ?></td></tr>
  <?php endforeach; if (!$items): ?><tr><td colspan="7" style="color:var(--white4)">Nothing here yet.</td></tr><?php endif; ?>
  </tbody></table></div></div>
  <p style="color:var(--white4);font-size:12px;margin-top:12px">Privacy, Terms, Responsible Gambling, About and Contact are also linked from the app. Use the switches under Pages shown to show or hide them.</p>
  </div>
</div>
<?php require TIPSTER_ROOT.'/templates/admin/partials/admin_footer.php'; ?>
