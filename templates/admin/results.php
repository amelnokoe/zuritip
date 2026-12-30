<?php if (!defined('TIPSTER_ROOT')) exit; require TIPSTER_ROOT.'/templates/admin/partials/admin_header.php';
$open = TipsterResults::open();
$waiting = TipsterResults::waiting();
$marked = TipsterResults::marked();
$mode = TipsterResults::mode();
$owner = TipsterAuth::can('settings');
$last = explode(' | ', (string)TipsterDB::getSetting('results_last',''), 2);
$cron = (string)TipsterDB::getSetting('cron_secret_key','');
$badge = ['won'=>'adm-badge-green', 'lost'=>'adm-badge-red', 'void'=>'adm-badge-gray'];
$basis = ['score'=>'Match score', 'web'=>'Found on the web', 'assistant'=>'Your assistant', 'admin'=>'Marked here'];
$row = 'border-top:1px solid rgba(255,255,255,.07);padding:12px 0;display:flex;gap:12px;align-items:flex-start;justify-content:space-between;flex-wrap:wrap';
?>
<div class="adm-content">
  <div class="adm-page-title">Results</div>
  <div id="rs-msg" class="adm-alert" role="status" style="display:none"></div>

  <div class="adm-card" style="margin-bottom:18px">
    <div class="adm-card-title" style="margin-bottom:6px">How results get marked</div>
    <p style="margin:0 0 12px;font-size:13px;color:var(--white3)"><b>Suggest</b>: the site checks finished matches and lists what it thinks, and you approve. <b>Automatic</b>: picks the match score settles by itself (totals, winner, double chance, both teams to score) are marked at once; the rest are still only suggested. Anything found on the web always waits for you.</p>
    <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">
      <label class="adm-label" for="rs-mode" style="margin:0">Checking</label>
      <select class="adm-input" id="rs-mode" style="width:auto"<?php echo $owner?'':' disabled'; ?>><?php foreach (TipsterResults::MODES as $k=>$label): ?><option value="<?php echo $k; ?>"<?php echo $mode===$k?' selected':''; ?>><?php tp_e($label); ?></option><?php endforeach; ?></select>
      <button type="button" class="adm-btn adm-btn-gold" data-check>Check now</button>
    </div>
    <?php if (!TipsterAiSports::configured()): ?><p style="margin:10px 0 0;font-size:12px;color:#f0b429">No match data key is saved, so scores cannot be checked. Add it under Naval AI.</p><?php endif; ?>
    <?php if (!TipsterAiClient::searches() || TipsterAiClient::key() === ''): ?><p style="margin:10px 0 0;font-size:12px;color:var(--white4)">Web search is off (it needs Claude under Naval AI), so only match scores are used.</p><?php endif; ?>
    <?php if ($last[0] !== ''): ?><p style="margin:10px 0 0;font-size:12px;color:var(--white4)">Last check <?php tp_e($last[0].' GMT: '.($last[1] ?? '')); ?></p><?php endif; ?>
    <?php if ($owner && $mode !== 'off' && $cron !== ''): ?><p style="margin:6px 0 0;font-size:12px;color:var(--white4)">Checks run with the scheduled job: <code style="word-break:break-all;user-select:all"><?php tp_e(tp_url('cron/ai').'?key='.$cron); ?></code></p><?php endif; ?>
  </div>

  <div class="adm-card" style="margin-bottom:18px">
    <div class="adm-card-title" style="margin-bottom:10px">Waiting for your approval <span class="adm-badge adm-badge-gold"><?php echo count($open); ?></span></div>
    <?php if (!$open): ?><p style="margin:0;font-size:13px;color:var(--white4)">Nothing to approve.</p><?php else: ?>
    <?php foreach ($open as $r): ?>
    <label style="<?php echo $row; ?>;cursor:pointer;justify-content:flex-start">
      <input type="checkbox" data-pick value="<?php echo (int)$r->id; ?>" checked style="margin-top:3px">
      <span style="flex:1;min-width:200px">
        <b style="font-size:13px"><?php tp_e($r->home.' v '.$r->away); ?></b> <span class="adm-badge <?php echo $badge[$r->result] ?? ''; ?>"><?php tp_e(strtoupper($r->result)); ?></span><br>
        <span style="font-size:13px"><?php tp_e($r->tip_val.' @ '.$r->odds); ?></span><br>
        <span style="font-size:12px;color:var(--white4)"><?php tp_e(date('D j M H:i', strtotime($r->kickoff)).($r->booking_code !== '' ? ' · slip '.$r->booking_code : '').' · '.($basis[$r->basis] ?? '').($r->old_result !== 'pending' ? ' · now '.$r->old_result : '').($r->note !== '' ? ' · '.$r->note : '')); ?></span>
        <?php if ($r->source_url !== ''): ?> <a href="<?php tp_e($r->source_url); ?>" target="_blank" rel="noopener noreferrer" style="font-size:12px;color:var(--gold)">Source: <?php tp_e(parse_url($r->source_url, PHP_URL_HOST)); ?></a><?php endif; ?>
      </span>
    </label>
    <?php endforeach; ?>
    <div style="display:flex;gap:8px;margin-top:10px;flex-wrap:wrap"><button type="button" class="adm-btn adm-btn-gold" data-bulk="approve">Approve ticked</button><button type="button" class="adm-btn adm-btn-ghost" data-bulk="reject">Reject ticked</button></div>
    <?php endif; ?>
  </div>

  <div class="adm-card" style="margin-bottom:18px">
    <div class="adm-card-title" style="margin-bottom:10px">Started and still pending</div>
    <?php if (!$waiting): ?><p style="margin:0;font-size:13px;color:var(--white4)">None.</p><?php endif; ?>
    <?php foreach ($waiting as $t): ?>
    <div style="<?php echo $row; ?>">
      <div style="flex:1;min-width:200px"><b style="font-size:13px"><?php tp_e($t->home.' v '.$t->away); ?></b><br><span style="font-size:13px"><?php tp_e($t->tip_val.' @ '.$t->odds); ?></span><br><span style="font-size:12px;color:var(--white4)"><?php tp_e(date('D j M H:i', strtotime($t->kickoff)).($t->booking_code !== '' ? ' · slip '.$t->booking_code : '')); ?></span></div>
      <div style="display:flex;gap:6px"><?php foreach (TipsterResults::RESULTS as $res): ?><button type="button" class="adm-btn adm-btn-sm adm-btn-ghost" data-mark="<?php echo $res; ?>" data-id="<?php echo (int)$t->id; ?>"><?php echo ucfirst($res); ?></button><?php endforeach; ?></div>
    </div>
    <?php endforeach; ?>
  </div>

  <div class="adm-card">
    <div class="adm-card-title" style="margin-bottom:10px">Recently marked</div>
    <?php if (!$marked): ?><p style="margin:0;font-size:13px;color:var(--white4)">None yet.</p><?php endif; ?>
    <?php foreach ($marked as $r): ?>
    <div style="<?php echo $row; ?>">
      <div style="flex:1;min-width:200px"><b style="font-size:13px"><?php tp_e($r->home.' v '.$r->away); ?></b> <span class="adm-badge <?php echo $badge[$r->result] ?? ''; ?>"><?php tp_e(strtoupper($r->result)); ?></span><br><span style="font-size:12px;color:var(--white4)"><?php tp_e($r->tip_val.' · '.((int)$r->user_id === 0 ? 'Automatic' : ($basis[$r->basis] ?? '')).' · '.date('D j M H:i', strtotime($r->decided_at)).($r->note !== '' ? ' · '.$r->note : '')); ?></span></div>
      <button type="button" class="adm-btn adm-btn-sm adm-btn-ghost" data-undo="<?php echo (int)$r->id; ?>">Undo</button>
    </div>
    <?php endforeach; ?>
  </div>
</div>
<script>
(function(){
  var msg = document.getElementById('rs-msg');
  function show(ok, text){ msg.className = 'adm-alert ' + (ok?'success':'error'); msg.textContent = text; msg.style.display = 'block'; msg.scrollIntoView({block:'nearest'}); }
  function send(action, values, btn, stay){
    var d = new FormData(); for (var k in values) d.append(k, values[k]); d.append('_csrf', TP.csrf); if (btn) btn.disabled = true;
    fetch(TP.apiBase + '/admin/results/' + action, { method:'POST', body:d, credentials:'same-origin' }).then(function(r){ return r.json(); })
      .then(function(j){ show(j.success, j.message); if (btn) btn.disabled = false; if (j.success && !stay) setTimeout(function(){ location.reload(); }, 900); })
      .catch(function(){ show(false, 'Network error.'); if (btn) btn.disabled = false; });
  }
  document.getElementById('rs-mode').addEventListener('change', function(){ send('mode', { mode: this.value }); });
  document.querySelector('[data-check]').addEventListener('click', function(){ show(true, 'Checking… this can take a minute or two.'); send('check', {}, this); });
  document.querySelectorAll('[data-bulk]').forEach(function(b){ b.addEventListener('click', function(){
    var ids = [].map.call(document.querySelectorAll('[data-pick]:checked'), function(c){ return c.value; });
    if (!ids.length) return show(false, 'Tick at least one.');
    if (confirm((b.dataset.bulk === 'approve' ? 'Mark ' : 'Reject ') + ids.length + ' result' + (ids.length > 1 ? 's' : '') + '?')) send(b.dataset.bulk, { ids: ids.join(',') }, b);
  }); });
  document.querySelectorAll('[data-mark]').forEach(function(b){ b.addEventListener('click', function(){ if (confirm('Mark this tip ' + b.dataset.mark + '?')) send('mark', { tip_id: b.dataset.id, result: b.dataset.mark }, b); }); });
  document.querySelectorAll('[data-undo]').forEach(function(b){ b.addEventListener('click', function(){ if (confirm('Undo this mark?')) send('undo', { id: b.dataset.undo }, b); }); });
})();
</script>
<?php require TIPSTER_ROOT.'/templates/admin/partials/admin_footer.php'; ?>
