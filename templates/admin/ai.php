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

  <div class="adm-card" data-panel="Overview" style="margin-bottom:18px">
    <div class="adm-card-title" style="margin-bottom:14px">This month</div>
    <div class="adm-stats" style="margin-bottom:14px">
      <?php foreach ([
          ['AI requests', number_format((int)$month->n), 'of '.number_format(TipsterAi::int('ai_month_cap', 2000)).' allowed'],
          ['Match data today', TipsterAiSports::used(), 'of '.TipsterAiSports::budget().' allowed'],
          ['AI picks, 30 days', (int)$record->w.' - '.(int)$record->l, 'won - lost'],
          ['Tokens used', number_format((int)$month->i + (int)$month->o), number_format((int)$month->i).' in, '.number_format((int)$month->o).' out'],
      ] as [$lbl, $val, $note]): ?>
      <div class="adm-stat-card"><div><div class="adm-stat-lbl" style="margin:0 0 6px"><?php tp_e($lbl); ?></div><div class="adm-stat-val" style="color:var(--white)"><?php tp_e((string)$val); ?></div><div class="adm-stat-lbl" style="margin-top:6px"><?php tp_e($note); ?></div></div></div>
      <?php endforeach; ?>
    </div>
    <p style="margin:0;font-size:12px;color:var(--white4)">The free match data plan gives 100 requests a day, for yesterday, today and tomorrow only.</p>
    <p style="margin:8px 0 0;font-size:12px;color:var(--white4)">Last automatic run: <?php echo tp_h($set('ai_last_run') ?: 'never'); ?> <?php tp_e($set('ai_last_log')); ?></p>
    <button type="button" class="adm-btn adm-btn-ghost adm-btn-sm" data-do="run" style="margin-top:10px">Run now</button>
  </div>

  <?php if ($owner): ?>
  <form class="adm-card" data-save data-panel="Setup|Limits|About" style="margin-bottom:18px">
    <div data-panel="Setup">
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
    </div>
    <div data-panel="Limits">
    <div class="adm-card-title" style="margin-bottom:12px">Who gets what</div>
    <div class="adm-grid-3">
      <?php $num('ai_picks_per_day', 5, 'AI picks published each day'); $num('ai_free_count', 1, 'Free members see'); $num('ai_month_cap', 2000, 'Most AI requests in a month'); ?>
      <?php $num('ai_gen_limit', 5, 'VIP generations'); $per('ai_gen_period'); ?><div></div>
      <?php $num('ai_chat_limit', 20, 'VIP chat messages'); $per('ai_chat_period'); ?>
    </div>
    </div>
    <div data-panel="About">
    <div class="adm-card-title" style="margin-bottom:12px">About NavalStakes</div>
    <p style="color:var(--white4);font-size:12px;margin:0 0 12px">Naval AI gives this answer when someone asks about NavalStakes. Clear the box and save to go back to the standard text.</p>
    <div class="adm-field"><textarea class="adm-textarea" name="ai_about" rows="20" maxlength="3000" aria-label="About NavalStakes"><?php tp_e(TipsterAiEngine::about()); ?></textarea></div>
    <div class="adm-field"><label class="adm-label">Anything else Naval AI should know</label><textarea class="adm-textarea" name="ai_facts" rows="6" maxlength="3000" placeholder="For example your support number, refund rule or current offer"><?php tp_e($set('ai_facts')); ?></textarea></div>
    <p style="color:var(--white4);font-size:12px;margin:0 0 12px">Plans, prices, payment method, page links and social links are read from the site by themselves.</p>
    </div>
    <div class="adm-savebar">
      <button type="submit" class="adm-btn adm-btn-gold">Save</button>
      <button type="button" class="adm-btn adm-btn-ghost" data-do="test" data-what="ai">Test the AI</button>
      <button type="button" class="adm-btn adm-btn-ghost" data-do="test" data-what="data">Test match data</button>
    </div>
    <?php if ($set('cron_secret_key') !== ''): ?><p style="color:var(--white4);font-size:12px;margin:14px 0 0">Automatic runs: a server task opens <code data-tap-copy title="Tap to copy"><?php tp_e(tp_url('cron/ai?key='.$set('cron_secret_key'))); ?></code> every 15 minutes.</p><?php endif; ?>
  </form>
  <?php endif; ?>

  <div class="adm-card" data-panel="AI picks">
    <div class="adm-card-title" style="margin-bottom:6px">Published by the AI</div>
    <p style="color:var(--white4);font-size:12px;margin:0 0 10px">These publish on their own. Hide or change any of them. Changed ones show "Adjusted by Naval Stakes".</p>
    <?php if ($rows): ?>
    <div class="adm-table-wrap"><table class="adm-table adm-rows"><thead><tr><th>Match</th><th>Pick</th><th>Chance</th><th>Type</th><th>Kickoff</th><th>Status</th><th></th></tr></thead><tbody>
    <?php foreach ($rows as $r): ?>
      <tr data-open="<?php echo (int)$r->id; ?>"<?php echo $r->hidden?' style="opacity:.55"':''; ?>>
        <td><b><?php tp_e($r->home.' v '.$r->away); ?></b></td><td><?php tp_e($r->pick); ?></td><td><?php echo (int)$r->probability; ?>%</td>
        <td><span class="adm-badge <?php echo $r->kind==='pick'?'adm-badge-gold':'adm-badge-gray'; ?>"><?php echo $r->kind==='pick'?'AI pick':'Your tip'; ?></span></td>
        <td style="white-space:nowrap"><?php tp_e(date('D j M H:i', strtotime($r->kickoff))); ?></td>
        <td style="white-space:nowrap"><?php echo $r->hidden?'Hidden':tp_h(ucfirst($r->result)); ?><?php echo $r->edited?' · edited':''; ?></td>
        <td><button type="button" class="adm-btn adm-btn-sm adm-btn-ghost">View</button></td>
      </tr>
    <?php endforeach; ?></tbody></table></div>
    <?php else: ?><p style="color:var(--white4);font-size:13px">Nothing yet. It fills in once the AI is on and the keys work.</p><?php endif; ?>
  </div>

  <?php foreach ($rows as $r): ?>
  <form class="adm-drawer" data-pick="<?php echo (int)$r->id; ?>" aria-label="AI pick details" hidden>
    <div style="display:flex;gap:10px;align-items:center;justify-content:space-between;margin-bottom:14px">
      <span class="adm-badge <?php echo $r->kind==='pick'?'adm-badge-gold':'adm-badge-gray'; ?>"><?php echo $r->kind==='pick'?'AI pick':'Rating of your tip'; ?></span>
      <button type="button" class="adm-btn adm-btn-sm adm-btn-ghost" data-close>Close</button>
    </div>
    <div class="adm-card-title"><?php tp_e($r->home.' v '.$r->away); ?></div>
    <p style="font-size:12px;color:var(--white4);margin:4px 0 18px"><?php tp_e(date('D j M H:i', strtotime($r->kickoff))); ?><?php echo $r->result!=='pending'?' · '.tp_h($r->result):''; ?><?php echo $r->edited?' · edited':''; ?></p>
    <div class="adm-field"><label class="adm-label">Pick</label><input class="adm-input" name="pick" value="<?php tp_e($r->pick); ?>"></div>
    <div class="adm-field"><label class="adm-label">Chance %</label><input class="adm-input" name="probability" type="number" min="1" max="99" value="<?php echo (int)$r->probability; ?>"></div>
    <div class="adm-field"><label class="adm-label">Reason</label><textarea class="adm-textarea" name="reason" rows="6"><?php tp_e($r->reason); ?></textarea></div>
    <div style="display:flex;gap:8px;flex-wrap:wrap"><button type="submit" class="adm-btn adm-btn-gold">Save changes</button><button type="button" class="adm-btn adm-btn-ghost" data-hide="<?php echo $r->hidden?'0':'1'; ?>"><?php echo $r->hidden?'Show on site':'Hide from site'; ?></button></div>
  </form>
  <?php endforeach; ?>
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
  // Details open in a side drawer. It sits on the body so nothing clips it.
  var shade = document.createElement('div'), open = null; shade.className = 'adm-shade'; shade.hidden = true; document.body.appendChild(shade);
  function close(){ if (open) open.hidden = true; open = null; shade.hidden = true; }
  shade.addEventListener('click', close);
  document.addEventListener('keydown', function(e){ if (e.key === 'Escape') close(); });
  document.querySelectorAll('.adm-drawer').forEach(function(f){ document.body.appendChild(f); f.querySelector('[data-close]').addEventListener('click', close); });
  document.querySelectorAll('[data-open]').forEach(function(row){ row.addEventListener('click', function(){
    close(); open = document.querySelector('.adm-drawer[data-pick="' + row.dataset.open + '"]'); open.hidden = false; shade.hidden = false; open.querySelector('[data-close]').focus();
  }); });
  document.querySelectorAll('[data-pick]').forEach(function(f){
    f.addEventListener('submit', function(e){ e.preventDefault(); var d = new FormData(f); d.append('id', f.dataset.pick); send('pick', d, reload, f.querySelector('[type=submit]')); });
    var h = f.querySelector('[data-hide]'); h.addEventListener('click', function(){ var d = new FormData(); d.append('id', f.dataset.pick); d.append('hidden', h.dataset.hide); send('pick', d, reload, h); });
  });
})();
</script>
<?php require TIPSTER_ROOT.'/templates/admin/partials/admin_footer.php'; ?>
