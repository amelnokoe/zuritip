<?php if (!defined('TIPSTER_ROOT')) exit; require TIPSTER_ROOT.'/templates/partials/header.php'; ?>
<main class="cms-wrap">
  <h1 class="cms-h1">Blog</h1>
  <?php if (!$posts): ?><p class="cms-meta">No articles yet.</p><?php endif; ?>
  <div class="cms-list">
  <?php foreach ($posts as $po): ?>
    <a class="cms-card" href="<?php echo tp_url('blog/'.$po->slug); ?>">
      <?php if ($po->og_image): ?><img src="<?php tp_e($po->og_image); ?>" alt="" loading="lazy"><?php endif; ?>
      <div><div class="cms-meta"><?php tp_e(date('j M Y', strtotime($po->published_at ?: $po->created_at))); ?></div>
      <h2><?php tp_e($po->title); ?></h2>
      <p><?php tp_e($po->excerpt ?: TipsterMarkdown::excerpt($po->body)); ?></p></div>
    </a>
  <?php endforeach; ?>
  </div>
  <?php if ($pages > 1): ?><div class="cms-pager">
    <?php if ($pg > 1): ?><a href="<?php echo tp_url('blog?page='.($pg-1)); ?>">&larr; Newer</a><?php endif; ?>
    <span>Page <?php echo $pg; ?> / <?php echo $pages; ?></span>
    <?php if ($pg < $pages): ?><a href="<?php echo tp_url('blog?page='.($pg+1)); ?>">Older &rarr;</a><?php endif; ?></div><?php endif; ?>
</main>
<?php require TIPSTER_ROOT.'/templates/partials/footer.php'; ?>
