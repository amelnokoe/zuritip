<?php if (!defined('TIPSTER_ROOT')) exit; require TIPSTER_ROOT.'/templates/partials/header.php'; $isPost = $row->type === 'post'; ?>
<main class="cms-wrap">
  <?php if ($draft): ?><div class="cms-draft"><?php echo tp_icon('eye',16); ?> Draft preview — visitors cannot see this page yet.</div><?php endif; ?>
  <article class="cms-article">
    <?php if ($isPost): ?><a class="cms-back" href="<?php echo tp_url('blog'); ?>"><?php echo tp_icon('arrow-left',14); ?> All articles</a><?php endif; ?>
    <h1><?php tp_e($row->title); ?></h1>
    <?php if ($isPost): ?><div class="cms-meta"><?php tp_e(date('j M Y', strtotime($row->published_at ?: $row->created_at))); ?></div><?php endif; ?>
    <div class="cms-body"><?php echo $html; ?></div>
  </article>
</main>
<?php require TIPSTER_ROOT.'/templates/partials/footer.php'; ?>
