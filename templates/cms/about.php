<?php if (!defined('TIPSTER_ROOT')) exit; require TIPSTER_ROOT.'/templates/partials/header.php';
/* The About page, laid out from the ordinary page text: the opening paragraphs, then one block per "## " heading.
   A heading followed by a list becomes a grid of cards. Edit the words in Admin → Pages & Blog. */
$__parts = preg_split('/^##\s+(.+)$/m', str_replace("\r", '', (string)$row->body), -1, PREG_SPLIT_DELIM_CAPTURE);
$__intro = array_values(array_filter(array_map('trim', preg_split('/\n\s*\n/', (string)array_shift($__parts)))));
$__lead  = (string)array_shift($__intro);
$__md    = static fn(string $t) => TipsterMarkdown::render($t);
$__icon  = static function (string $t): string {
    foreach (['basketball'=>'basketball','football'=>'football','free'=>'football','vip'=>'crown','subscription'=>'calendar','daily'=>'calendar','ai'=>'naval-ai','result'=>'bar-chart-3','history'=>'history','account'=>'shield-check','mobile'=>'smartphone','insight'=>'target','match'=>'target','analysis'=>'trending-up'] as $word => $icon)
        if (preg_match('/\b'.$word.'/i', $t)) return $icon;
    return 'circle-check';
};
/* "Free basketball predictions" also says "free", so the sport wins: it is listed first above. */
?>
<main class="ab">
  <?php if ($draft): ?><div class="cms-draft"><?php echo tp_icon('eye',16); ?> Draft preview — visitors cannot see this page yet.</div><?php endif; ?>
  <header class="ab-hero">
    <h1><?php tp_e($row->title); ?></h1>
    <div class="ab-lead"><?php echo $__md($__lead); ?></div>
    <div class="ab-actions">
      <a class="tp-btn tp-btn-gold" href="<?php echo tp_url('tips'); ?>"><?php echo tp_icon('calendar',15); ?> <?php tp_et('Today\'s Tips'); ?></a>
      <a class="tp-btn ab-ghost" href="<?php echo tp_url('pricing'); ?>"><?php tp_et('View VIP Plans'); ?> <?php echo tp_icon('arrow-right',15); ?></a>
    </div>
  </header>
  <?php if ($__intro): ?>
  <section class="ab-duo">
    <?php foreach ($__intro as $i => $p): ?><div class="ab-card"><span class="ab-ico"><?php echo tp_icon($i % 2 ? 'layers' : 'football', 22); ?></span><?php echo $__md($p); ?></div><?php endforeach; ?>
  </section>
  <?php endif; ?>
  <?php for ($i = 0; $i < count($__parts); $i += 2): $title = trim($__parts[$i]); $text = trim($__parts[$i + 1] ?? '');
      preg_match_all('/^\s*[-*]\s+(.+)$/m', $text, $li); ?>
  <?php if ($li[1]): ?>
  <section class="ab-section">
    <h2><?php tp_e($title); ?></h2>
    <ul class="ab-grid">
      <?php foreach ($li[1] as $item): $item = trim($item); ?><li class="ab-card"><span class="ab-ico"><?php echo tp_icon($__icon($item), 20); ?></span><span><?php tp_e(rtrim($item, '.')); ?></span></li><?php endforeach; ?>
    </ul>
  </section>
  <?php else: ?>
  <section class="ab-goal">
    <span class="ab-ico"><?php echo tp_icon('target', 26); ?></span>
    <div><h2><?php tp_e($title); ?></h2><?php echo $__md($text); ?></div>
  </section>
  <?php endif; endfor; ?>
  <p class="ab-note"><?php echo tp_icon('shield-check',15); ?> 18+ only. Predictions are not guarantees. <a href="<?php echo tp_url('responsible-gambling'); ?>">Bet responsibly</a> · <a href="<?php echo tp_url('terms'); ?>">Terms and Conditions</a> · <a href="<?php echo tp_url('privacy'); ?>">Privacy Policy</a></p>
</main>
<style>
.ab{max-width:980px;margin:0 auto;padding:clamp(32px,6vw,72px) 20px 64px;display:flex;flex-direction:column;gap:clamp(28px,4vw,48px)}
.ab p{margin:0}
.ab-hero{text-align:center;display:flex;flex-direction:column;align-items:center;gap:18px}
.ab-hero h1{font-family:var(--font-display);font-size:clamp(34px,4vw + 18px,60px);line-height:1.08;color:var(--white);margin:0;text-wrap:balance}
.ab-lead{max-width:680px;font-size:clamp(16px,.5vw + 14px,19px);line-height:1.7;color:var(--white2);text-wrap:pretty}
.ab-actions{display:flex;gap:12px;flex-wrap:wrap;justify-content:center;margin-top:6px}
.ab-ghost{border:1px solid var(--glass-border);background:rgba(255,255,255,.04);color:var(--white)}
.ab-duo{display:grid;grid-template-columns:repeat(auto-fit,minmax(280px,1fr));gap:16px}
.ab-card{background:linear-gradient(180deg,rgba(255,255,255,.055),rgba(255,255,255,.025));border:1px solid var(--glass-border);border-radius:18px;transition:border-color .2s,transform .2s}
.ab-card:hover{border-color:var(--goldline);transform:translateY(-2px)}
.ab-duo .ab-card{padding:26px;color:var(--white2);line-height:1.75;font-size:15px;display:flex;flex-direction:column;align-items:flex-start;gap:16px}
.ab-ico{flex:none;width:44px;height:44px;border-radius:12px;display:inline-flex;align-items:center;justify-content:center;background:var(--golddim);border:1px solid var(--goldline);color:var(--gold)}
.ab-section h2{font-family:var(--font-display);font-size:clamp(22px,1.6vw + 16px,32px);color:var(--white);text-align:center;margin:0 0 22px}
.ab-grid{list-style:none;margin:0;padding:0;display:grid;grid-template-columns:repeat(auto-fill,minmax(260px,1fr));gap:12px}
.ab-grid .ab-card{display:flex;align-items:center;gap:14px;padding:16px;font-size:14px;font-weight:600;line-height:1.45;color:var(--white)}
.ab-goal{display:flex;gap:20px;align-items:flex-start;padding:clamp(22px,4vw,36px);border-radius:20px;border:1px solid var(--goldline);background:linear-gradient(135deg,var(--golddim),rgba(255,255,255,.02))}
.ab-goal h2{font-family:var(--font-display);font-size:22px;color:var(--white);margin:0 0 8px}
.ab-goal p{font-size:16px;line-height:1.75;color:var(--white2)}
.ab-note{font-size:13px;color:var(--white3);text-align:center;line-height:1.8}
.ab-note svg{vertical-align:-3px}
.ab-note a{color:var(--gold)}
@media(max-width:560px){.ab-goal{flex-direction:column}.ab-grid{grid-template-columns:1fr}.ab-actions .tp-btn{flex:1 1 100%}}
@media(prefers-reduced-motion:reduce){.ab-card{transition:none}.ab-card:hover{transform:none}}
</style>
<?php require TIPSTER_ROOT.'/templates/partials/footer.php'; ?>
