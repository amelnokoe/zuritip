<?php if (!defined('TIPSTER_ROOT')) exit; require TIPSTER_ROOT.'/templates/admin/partials/admin_header.php';
$owner = TipsterAuth::can('settings');
$set = static fn(string $k, $d = '') => (string)TipsterDB::getSetting($k, $d);
$saved = static fn(string $k) => $set($k) !== '' ? 'Saved. Leave blank to keep it' : 'Not set';
$num = static function(string $k, int $d, string $label) { echo '<div class="adm-field"><label class="adm-label">'.tp_h($label).'</label><input class="adm-input" type="number" min="0" name="'.$k.'" value="'.TipsterAi::int($k, $d).'"></div>'; };
$per = static function(string $k) { echo '<div class="adm-field"><label class="adm-label">Counted per</label><select class="adm-input" name="'.$k.'">'; foreach (['day','week','month'] as $v) echo '<option '.(TipsterAi::period($k) === $v ? 'selected' : '').'>'.$v.'</option>'; echo '</select></div>'; };
?>
<div class="adm-content">
  <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;margin-bottom:18px">
    <div class="adm-page-title" style="margin:0;display:flex;align-items:center;gap:10px"><img src="<?php echo tp_asset('public/img/naval-ai.png'); ?>" alt="" width="40" height="40" style="border-radius:50%">Naval AI</div>
    <span class="adm-badge <?php echo TipsterAi::ready()?'adm-badge-green':'adm-badge-gray'; ?>"><?php echo TipsterAi::ready()?'Running':(TipsterAi::on()?'Waiting for keys':'Off'); ?></span>
  </div>
  <div id="ai-msg" class="adm-alert" role="status" style="display:none"></div>

  <div class="adm-card" style="margin-bottom:18px">
    <div class="adm-card-title" style="margin-bottom:6px">This month</div>
    <p style="margin:0;font-size:13px;color:var(--white3)"><?php echo (int)$month->n; ?> of <?php echo TipsterAi::int('ai_month_cap', 2000); ?> AI requests used · <?php echo number_format((int)$month->i); ?> tokens in, <?php echo number_format((int)$month->o); ?> out. AI picks, last 30 days: <?php echo (int)$record->w; ?> won, <?php echo (int)$record->l; ?> lost.</p>
    <p style="margin:8px 0 0;font-size:13px;color:var(--white3)">Match data requests today: <?php echo TipsterAiSports::used(); ?> of <?php echo TipsterAiSports::budget(); ?> allowed. The free plan gives 100 a day and only yesterday, today and tomorrow.</p>
    <p style="margin:8px 0 0;font-size:12px;color:var(--white4)">Last automatic run: <?php echo tp_h($set('ai_last_run') ?: 'never'); ?> <?php tp_e($set('ai_last_log')); ?></p>
    <button type="button" class="adm-btn adm-btn-ghost adm-btn-sm" data-do="run" style="margin-top:10px">Run now</button>
  </div>

  <?php if ($owner): ?>
  <form class="adm-card" data-save style="margin-bottom:18px">
    <div class="adm-card-title" style="margin-bottom:12px">Switch and provider</div>
    <div class="adm-grid-2">
      <div class="adm-field"><label class="adm-label">AI features</label><select class="adm-input" name="ai_enabled"><option value="0">Off</option><option value="1" <?php echo TipsterAi::on()?'selected':''; ?>>On</option></select></div>
      <div class="adm-field"><label class="adm-label">Which AI answers</label><select class="adm-input" name="ai_provider"><?php foreach (TipsterAiClient::PROVIDERS as $k=>$l): ?><option value="<?php echo $k; ?>" <?php echo TipsterAiClient::provider()===$k?'selected':''; ?>><?php tp_e($l); ?></option><?php endforeach; ?></select></div>
      <div class="adm-field"><label class="adm-label">Claude API key</label><input class="adm-input" type="password" name="ai_claude_key" autocomplete="off" placeholder="<?php echo $saved('ai_claude_key'); ?>"></div>
      <div class="adm-field"><label class="adm-label">Claude model</label><select class="adm-input" name="ai_claude_model"><?php foreach (TipsterAiClient::CLAUDE_MODELS as $k=>$l): ?><option value="<?php echo $k; ?>" <?php echo TipsterAiClient::model('claude')===$k?'selected':''; ?>><?php tp_e($l); ?></option><?php endforeach; ?></select></div>
      <div class="adm-field"><label class="adm-label">Gemini API key</label><input class="adm-input" type="password" name="ai_gemini_key" autocomplete="off" placeholder="<?php echo $saved('ai_gemini_key'); ?>"></div>
      <div class="adm-field"><label class="adm-label">Gemini model</label><select class="adm-input" name="ai_gemini_model"><?php foreach (TipsterAiClient::GEMINI_MODELS as $k=>$l): ?><option value="<?php echo $k; ?>" <?php echo TipsterAiClient::model('gemini')===$k?'selected':''; ?>><?php tp_e($l); ?></option><?php endforeach; ?></select></div>
      <div class="adm-field"><label class="adm-label">Match data key (API-Sports)</label><input class="adm-input" type="password" name="feed_api_key" autocomplete="off" placeholder="<?php echo $saved('feed_api_key'); ?>"></div>
      <div class="adm-field"><label class="adm-label">Basketball</label><select class="adm-input" name="ai_basketball"><option value="0">Off</option><option value="1" <?php echo $set('ai_basketball')==='1'?'selected':''; ?>>On</option></select></div>
      <div class="adm-field"><label class="adm-label">Football leagues (numbers, most important first)</label><input class="adm-input" name="ai_leagues" value="<?php echo implode(',', TipsterAi::leagues('football')); ?>"></div>
      <div class="adm-field"><label class="adm-label">Basketball leagues</label><input class="adm-input" name="ai_basketball_leagues" value="<?php echo implode(',', TipsterAi::leagues('basketball')); ?>"></div>
    </div>
    <div class="adm-grid-2">
      <div class="adm-field"><label class="adm-label">Web search (Claude only)</label><select class="adm-input" name="ai_web_search"><option value="1">On</option><option value="0" <?php echo $set('ai_web_search','1')==='0'?'selected':''; ?>>Off</option></select></div>
      <?php $num('ai_match_budget', 80, 'Most match data requests in a day'); ?>
      <div class="adm-field"><label class="adm-label">Team badges</label><select class="adm-input" name="ai_badges"><option value="1">Show</option><option value="0" <?php echo $set('ai_badges','1')==='0'?'selected':''; ?>>Hide</option></select></div>
    </div>
    <p style="color:var(--white4);font-size:12px;margin:0 0 14px">Match data gives the fixtures and scores. Team news and form are searched on the web, which Claude bills at about $10 per 1,000 searches plus the text it reads.</p>
    <p style="color:var(--white4);font-size:12px;margin:0 0 14px">39 Premier League, 2 Champions League, 140 La Liga, 135 Serie A, 78 Bundesliga, 61 Ligue 1, 3 Europa League, 570 Ghana Premier League, 12 NBA. Check other numbers on the data service's dashboard.</p>
    <div class="adm-card-title" style="margin-bottom:12px">Who gets what</div>
    <div class="adm-grid-3">
      <?php $num('ai_picks_per_day', 5, 'AI picks published each day'); $num('ai_free_count', 1, 'Free members see'); $num('ai_month_cap', 2000, 'Most AI requests in a month'); ?>
      <?php $num('ai_gen_limit', 5, 'VIP generations'); $per('ai_gen_period'); ?><div></div>
      <?php $num('ai_chat_limit', 20, 'VIP chat messages'); $per('ai_chat_period'); ?>
    </div>
    <div style="display:flex;gap:8px;flex-wrap:wrap">
      <button type="submit" class="adm-btn adm-btn-gold">Save</button>
      <button type="button" class="adm-btn adm-btn-ghost" data-do="test" data-what="ai">Test the AI</button>
      <button type="button" class="adm-btn adm-btn-ghost" data-do="test" data-what="data">Test match data</button>
    </div>
    <?php if ($set('cron_secret_key') !== ''): ?><p style="color:var(--white4);font-size:12px;margin:14px 0 0">Automatic runs: a server task opens <code style="user-select:all"><?php tp_e(tp_url('cron/ai?key='.$set('cron_secret_key'))); ?></code> every 15 minutes.</p><?php endif; ?>
  </form>
  <?php endif; ?>

  <div class="adm-card">
    <div class="adm-card-title" style="margin-bottom:6px">Published by the AI</div>
    <p style="color:var(--white4);font-size:12px;margin:0 0 10px">These publish on their own. Hide or change any of them. Changed ones show "Adjusted by Naval Stakes".</p>
    <?php foreach ($rows as $r): ?>
    <form data-pick="<?php echo (int)$r->id; ?>" style="border-top:1px solid rgba(255,255,255,.07);padding:12px 0;<?php echo $r->hidden?'opacity:.55':''; ?>">
      <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;margin-bottom:8px">
        <span class="adm-badge <?php echo $r->kind==='pick'?'adm-badge-gold':'adm-badge-gray'; ?>"><?php echo $r->kind==='pick'?'AI pick':'Rating of your tip'; ?></span>
        <b style="flex:1;min-width:180px"><?php tp_e($r->home.' v '.$r->away); ?></b>
        <span style="font-size:12px;color:var(--white4)"><?php tp_e(date('D j M H:i', strtotime($r->kickoff))); ?><?php echo $r->result!=='pending'?' · '.tp_h($r->result):''; ?><?php echo $r->edited?' · edited':''; ?></span>
      </div>
      <div style="display:flex;gap:8px;flex-wrap:wrap">
        <input class="adm-input" name="pick" value="<?php tp_e($r->pick); ?>" aria-label="Pick" style="flex:1;min-width:180px">
        <input class="adm-input" name="probability" type="number" min="1" max="99" value="<?php echo (int)$r->probability; ?>" aria-label="Chance in percent" style="width:90px">
      </div>
      <textarea class="adm-textarea" name="reason" rows="2" aria-label="Reason" style="margin-top:8px"><?php tp_e($r->reason); ?></textarea>
      <div style="display:flex;gap:8px;margin-top:8px"><button type="submit" class="adm-btn adm-btn-sm adm-btn-ghost">Save changes</button><button type="button" class="adm-btn adm-btn-sm adm-btn-ghost" data-hide="<?php echo $r->hidden?'0':'1'; ?>"><?php echo $r->hidden?'Show':'Hide'; ?></button></div>
    </form>
    <?php endforeach; if (!$rows): ?><p style="color:var(--white4);font-size:13px">Nothing yet. It fills in once the AI is on and the keys work.</p><?php endif; ?>
  </div>
</div>
<script>
(function(){
  var msg = document.getElementById('ai-msg');
  function send(action, data, then, btn){
    data.append('_csrf', TP.csrf); if (btn) btn.disabled = true;
    fetch(TP.apiBase + '/admin/ai/' + action, { method:'POST', body:data, credentials:'same-origin' }).then(function(r){ return r.json(); })
      .then(function(j){ msg.className = 'adm-alert ' + (j.success?'success':'error'); msg.textContent = j.message; msg.style.display = 'block'; msg.scrollIntoView({block:'nearest'}); if (btn) btn.disabled = false; if (j.success && then) then(); })
      .catch(function(){ msg.className = 'adm-alert error'; msg.textContent = 'Network error.'; msg.style.display = 'block'; if (btn) btn.disabled = false; });
  }
  function reload(){ setTimeout(function(){ location.reload(); }, 900); }
  document.querySelectorAll('[data-save]').forEach(function(f){ f.addEventListener('submit', function(e){ e.preventDefault(); send('save', new FormData(f), reload, f.querySelector('[type=submit]')); }); });
  document.querySelectorAll('[data-do]').forEach(function(b){ b.addEventListener('click', function(){ var d = new FormData(); d.append('what', b.dataset.what || ''); send(b.dataset.do, d, b.dataset.do === 'run' ? reload : null, b); }); });
  document.querySelectorAll('[data-pick]').forEach(function(f){
    f.addEventListener('submit', function(e){ e.preventDefault(); var d = new FormData(f); d.append('id', f.dataset.pick); send('pick', d, reload, f.querySelector('[type=submit]')); });
    var h = f.querySelector('[data-hide]'); h.addEventListener('click', function(){ var d = new FormData(); d.append('id', f.dataset.pick); d.append('hidden', h.dataset.hide); send('pick', d, reload, h); });
  });
})();
</script>
<?php require TIPSTER_ROOT.'/templates/admin/partials/admin_footer.php'; ?>
