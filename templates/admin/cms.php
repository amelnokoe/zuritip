<?php if (!defined('TIPSTER_ROOT')) exit; require TIPSTER_ROOT.'/templates/admin/partials/admin_header.php'; ?>
<div class="adm-content">
  <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;margin-bottom:18px">
    <div class="adm-page-title" style="margin:0">Pages &amp; Blog</div>
    <div style="display:flex;gap:8px"><a class="adm-btn adm-btn-gold" href="<?php echo tp_url('admin/cms-edit'); ?>"><?php echo tp_icon('plus',14); ?> New page</a><a class="adm-btn adm-btn-ghost" href="<?php echo tp_url('admin/cms-edit?type=post'); ?>"><?php echo tp_icon('plus',14); ?> New blog post</a></div>
  </div>
  <div style="display:flex;gap:8px;margin-bottom:14px"><?php foreach (['all'=>'All','page'=>'Pages','post'=>'Posts'] as $k=>$l): ?><a class="adm-btn adm-btn-sm <?php echo $type===$k?'adm-btn-gold':'adm-btn-ghost'; ?>" href="<?php echo tp_url('admin/cms?type='.$k); ?>"><?php echo $l; ?></a><?php endforeach; ?></div>
  <div class="adm-card"><div style="overflow-x:auto"><table class="adm-table"><thead><tr><th>Title</th><th>Type</th><th>URL</th><th>Status</th><th>Shown in</th><th>SEO</th><th>Updated</th></tr></thead><tbody>
  <?php foreach ($items as $it): $live = $it->status==='published' && (!$it->published_at || strtotime($it->published_at)<=time()); $sched = $it->status==='published' && !$live; ?>
    <tr><td><a href="<?php echo tp_url('admin/cms-edit?id='.$it->id); ?>"><b><?php tp_e($it->title); ?></b></a></td>
      <td><?php echo $it->type==='post'?'Post':'Page'; ?></td>
      <td><a href="<?php echo tp_url(($it->type==='post'?'blog/':'').$it->slug); ?>" target="_blank" rel="noopener"><code>/<?php echo ($it->type==='post'?'blog/':'').tp_h($it->slug); ?></code></a></td>
      <td><span class="adm-badge <?php echo $live?'adm-badge-green':($sched?'adm-badge-gold':'adm-badge-gray'); ?>"><?php echo $live?'Live':($sched?'Scheduled':'Draft'); ?></span><?php if ($it->noindex): ?> <span class="adm-badge adm-badge-gray" title="Hidden from search engines and the sitemap">noindex</span><?php endif; ?></td>
      <td><?php echo trim(($it->in_nav?'Menu ':'').($it->in_footer?'Footer':'')) ?: '—'; ?></td><td><?php if ($it->seo_score !== null): $sc=(int)$it->seo_score; ?><span class="adm-badge <?php echo $sc>=80?'adm-badge-green':($sc>=50?'adm-badge-gold':'adm-badge-red'); ?>"><?php echo $sc; ?></span><?php else: ?>—<?php endif; ?></td><td><?php tp_e(substr((string)$it->updated_at,0,16)); ?></td></tr>
  <?php endforeach; if (!$items): ?><tr><td colspan="7" style="color:var(--white4)">Nothing here yet.</td></tr><?php endif; ?>
  </tbody></table></div></div>
  <p style="color:var(--white4);font-size:12px;margin-top:12px">Starter pages (Terms, Privacy, Responsible Gambling, Contact) contain placeholder text and are set to <b>noindex</b>. Edit them, then untick “Hide from search engines”.</p>
</div>
<?php require TIPSTER_ROOT.'/templates/admin/partials/admin_footer.php'; ?>
