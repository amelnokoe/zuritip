<?php if (!defined('TIPSTER_ROOT')) exit; ?>
<?php require TIPSTER_ROOT.'/templates/admin/partials/admin_header.php'; ?>
<?php
$editId = intval($_GET['edit'] ?? 0);
$editTip = null;
if ($editId) {
    $p2 = TipsterConfig::get('db_prefix','tp_');
    $editTip = TipsterDB::row("SELECT * FROM `{$p2}tips` WHERE id=?", [$editId]);
}
?>
<div class="adm-content">
  <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:12px;margin-bottom:22px">
    <div class="adm-page-title"><?php echo $editTip ? tp_icon('pencil',22).' Edit Tip' : tp_icon('target',22).' Canvas — Post Tips'; ?></div>
    <div style="display:flex;gap:8px">
      <a href="<?php echo tp_url('canvas'); ?>" class="adm-btn adm-btn-ghost">+ New Tip</a>
      <a href="<?php echo tp_url('admin'); ?>" class="adm-btn adm-btn-ghost">← Dashboard</a>
    </div>
  </div>

  <div style="display:grid;grid-template-columns:1fr 340px;gap:20px;align-items:start">
    <!-- TIP FORM -->
    <div class="adm-card">
      <div id="adm-canvas-msg" class="adm-alert" style="margin-bottom:16px"></div>
      <form id="adm-tip-form">
        <?php echo TipsterCSRF::field(); ?>
        <?php if ($editTip): ?><input type="hidden" name="id" value="<?php echo $editTip->id; ?>"><?php endif; ?>

        <div class="adm-section-title">Pick a match <span style="font-weight:400;color:var(--white5)">optional, football only; needed for automatic results</span></div>
        <div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:8px">
          <input class="adm-input" type="date" id="fx-date" value="<?php echo date('Y-m-d'); ?>" style="max-width:170px">
          <input class="adm-input" id="fx-q" placeholder="Team, league or country" style="flex:1;min-width:180px">
          <button type="button" class="adm-btn adm-btn-ghost" id="fx-find"><?php echo tp_icon('search', 14); ?> Find</button>
        </div>
        <div id="fx-list" style="max-height:240px;overflow:auto;margin-bottom:12px;font-size:13px"></div>
        <input type="hidden" name="fixture_id" id="fx-id" value="<?php tp_e($editTip->fixture_id ?? ''); ?>">
        <div class="adm-grid-3">
          <div class="adm-field"><label class="adm-label">Market</label><select class="adm-select" name="market" id="fx-market"><option value="">Other (mark by hand)</option>
            <?php foreach (TipsterResults::markets() as $k=>$m): ?><option value="<?php tp_e($k); ?>" <?php echo ($editTip->market ?? '')===$k?'selected':''; ?>><?php tp_e($m['label']); ?></option><?php endforeach; ?>
          </select></div>
          <div class="adm-field"><label class="adm-label">Pick</label><select class="adm-select" name="pick_side" id="fx-side" data-value="<?php tp_e($editTip->pick_side ?? ''); ?>"></select></div>
          <div class="adm-field"><label class="adm-label">Line</label><input class="adm-input" name="line" id="fx-line" type="number" step="0.25" min="0" value="<?php tp_e($editTip->line ?? ''); ?>" placeholder="e.g. 2.5"></div>
        </div>

        <div class="adm-section-title">Sport & Match Info</div>
        <div class="adm-grid-3">
          <div class="adm-field">
            <label class="adm-label">Sport</label>
            <select class="adm-select" name="sport" id="canvas-sport">
              <option value="football" <?php echo (!$editTip||$editTip->sport==='football')?'selected':''; ?>>Football</option>
              <option value="basketball" <?php echo ($editTip&&$editTip->sport==='basketball')?'selected':''; ?>>Basketball</option>
            </select>
          </div>
          <div class="adm-field">
            <label class="adm-label">League</label>
            <select class="adm-select" name="league_id" id="canvas-league">
              <option value="">— Select League —</option>
              <?php
              $prevSport = $editTip ? $editTip->sport : 'football';
              $leagueGroups = [];
              foreach ($leagues as $lg) $leagueGroups[$lg->sport][] = $lg;
              foreach ($leagueGroups as $sport => $lgs):
              ?>
              <optgroup label="<?php tp_e(ucfirst($sport)); ?>">
                <?php foreach ($lgs as $lg): ?>
                <option value="<?php echo $lg->id; ?>" <?php echo ($editTip&&$editTip->league_id==$lg->id)?'selected':''; ?>><?php tp_e($lg->name); ?></option>
                <?php endforeach; ?>
              </optgroup>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="adm-field">
            <label class="adm-label">Access</label>
            <select class="adm-select" name="access">
              <option value="free" <?php echo (!$editTip||$editTip->access==='free')?'selected':''; ?>>Free</option>
              <option value="vip"  <?php echo ($editTip&&$editTip->access==='vip')?'selected':''; ?>>VIP</option>
            </select>
          </div>
        </div>

        <div class="adm-grid-2">
          <div class="adm-field">
            <label class="adm-label">Home Team</label>
            <input class="adm-input" name="home" id="canvas-home" value="<?php tp_e($editTip?$editTip->home:''); ?>" placeholder="e.g. Hearts of Oak" required>
          </div>
          <div class="adm-field">
            <label class="adm-label">Away Team</label>
            <input class="adm-input" name="away" id="canvas-away" value="<?php tp_e($editTip?$editTip->away:''); ?>" placeholder="e.g. Kotoko" required>
          </div>
        </div>

        <div class="adm-section-title">Prediction Details</div>
        <div class="adm-grid-2">
          <div class="adm-field">
            <label class="adm-label">Tip / Prediction</label>
            <input class="adm-input" name="tip_val" value="<?php tp_e($editTip?$editTip->tip_val:''); ?>" placeholder="e.g. Over 2.5, 1X2, BTTS" required>
          </div>
          <div class="adm-field">
            <label class="adm-label">Odds</label>
            <input class="adm-input" name="odds" type="number" step="0.01" min="1" value="<?php tp_e($editTip?$editTip->odds:''); ?>" placeholder="e.g. 1.85" required>
          </div>
          <div class="adm-field">
            <label class="adm-label">Kickoff Date & Time</label>
            <input class="adm-input" name="kickoff" type="datetime-local" value="<?php echo $editTip&&$editTip->kickoff?date('Y-m-d\TH:i',strtotime($editTip->kickoff)):''; ?>" required>
          </div>
          <div class="adm-field">
            <label class="adm-label">Booking Code <span style="font-weight:400;color:var(--white5)">optional</span></label>
            <input class="adm-input" name="booking_code" value="<?php tp_e($editTip?$editTip->booking_code:''); ?>" placeholder="e.g. 3X4F7K" style="font-family:monospace">
          </div>
        </div>

        <div class="adm-grid-3">
          <div class="adm-field">
            <label class="adm-label">Confidence %</label>
            <input class="adm-input" name="confidence" type="number" min="0" max="100" value="<?php tp_e($editTip?$editTip->confidence:''); ?>" placeholder="0–100">
          </div>
          <div class="adm-field">
            <label class="adm-label">Stake Level</label>
            <select class="adm-select" name="stake">
              <?php foreach(['low'=>'Low','medium'=>'Medium','high'=>'High'] as $k=>$v): ?>
              <option value="<?php tp_e($k); ?>" <?php echo ($editTip&&$editTip->stake===$k)||(!$editTip&&$k==='medium')?'selected':''; ?>><?php tp_e($v); ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="adm-field">
            <label class="adm-label">Banker?</label>
            <label class="adm-toggle" style="margin-top:10px">
              <input type="checkbox" name="is_banker" value="1" <?php echo ($editTip&&$editTip->is_banker)?'checked':''; ?>>
              <span class="adm-toggle-track"></span>
              <span style="font-size:13px;color:var(--white3)">Mark as Banker</span>
            </label>
          </div>
        </div>

        <?php if ($editTip): ?>
        <div class="adm-section-title">Result (Edit Only)</div>
        <div class="adm-grid-3">
          <div class="adm-field">
            <label class="adm-label">Result</label>
            <select class="adm-select" name="result">
              <?php foreach(['pending'=>'Pending','won'=>'Won','lost'=>'Lost','void'=>'Void'] as $k=>$v): ?>
              <option value="<?php tp_e($k); ?>" <?php echo ($editTip->result?:'pending')===$k?'selected':''; ?>><?php tp_e($v); ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="adm-field">
            <label class="adm-label">Home Score</label>
            <input class="adm-input" name="home_score" type="number" min="0" value="<?php tp_e($editTip->home_score??''); ?>">
          </div>
          <div class="adm-field">
            <label class="adm-label">Away Score</label>
            <input class="adm-input" name="away_score" type="number" min="0" value="<?php tp_e($editTip->away_score??''); ?>">
          </div>
        </div>
        <?php endif; ?>

        <button type="submit" class="adm-btn adm-btn-gold" id="canvas-submit-btn" style="font-size:14px;padding:11px 28px">
          <?php echo $editTip ? tp_icon('check',15).' Update Tip' : tp_icon('send',15).' Post Tip'; ?>
        </button>
        <?php if ($editTip): ?>
        <a href="<?php echo tp_url('canvas'); ?>" class="adm-btn adm-btn-ghost" style="margin-left:8px">Cancel</a>
        <?php endif; ?>
      </form>
    </div>

    <!-- TODAY'S TIPS SIDEBAR -->
    <div>
      <div class="adm-card">
        <div class="adm-card-header">
          <div class="adm-card-title">Today's Tips</div>
          <span style="font-size:11px;color:var(--white4)"><?php echo count($today); ?> posted</span>
        </div>
        <?php if (empty($today)): ?>
        <div style="text-align:center;padding:24px;color:var(--white4);font-size:13px">No tips today yet.</div>
        <?php else: ?>
        <?php foreach ($today as $t): ?>
        <div style="display:flex;align-items:flex-start;justify-content:space-between;gap:10px;padding:12px 0;border-bottom:1px solid rgba(255,255,255,.04)">
          <div style="flex:1;min-width:0">
            <div style="font-size:12px;font-weight:700;color:var(--white);margin-bottom:3px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">
              <?php if($t->is_banker): ?><span style="color:var(--gold);font-size:9px;margin-right:4px"><?php echo tp_icon('star', 10); ?></span><?php endif; ?>
              <?php tp_e($t->home.' vs '.$t->away); ?>
            </div>
            <div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap">
              <span style="font-family:monospace;font-size:10px;background:rgba(0,212,255,.1);color:var(--electric);padding:2px 7px;border-radius:5px"><?php tp_e($t->tip_val); ?></span>
              <span style="font-family:var(--font-display);font-size:14px;color:var(--gold)"><?php tp_e($t->odds); ?></span>
              <span class="adm-badge <?php echo $t->access==='vip'?'adm-badge-gold':'adm-badge-gray'; ?>" style="font-size:8px"><?php tp_e(strtoupper($t->access)); ?></span>
            </div>
          </div>
          <div style="display:flex;flex-direction:column;gap:4px;flex-shrink:0">
            <a href="<?php echo tp_url('canvas?edit='.$t->id); ?>" class="adm-btn adm-btn-sm adm-btn-ghost" style="padding:4px 8px"><?php echo tp_icon('pencil', 14); ?></a>
            <button class="adm-btn adm-btn-sm adm-btn-red" style="padding:4px 8px" onclick="delTip(<?php echo $t->id; ?>,'<?php tp_e(addslashes($t->home.' vs '.$t->away)); ?>')"><?php echo tp_icon('trash-2', 14); ?></button>
          </div>
        </div>
        <?php endforeach; ?>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>

<script>
(function(){
  var markets = <?php echo json_encode(TipsterResults::markets()); ?>, $ = function(i){return document.getElementById(i);};
  var market=$('fx-market'), side=$('fx-side'), line=$('fx-line'), list=$('fx-list'), tip=document.querySelector('[name=tip_val]');
  function sides(){
    var m=markets[market.value]; side.innerHTML='';
    side.disabled=!m; line.disabled=!m||!m.line;
    if(m) Object.keys(m.sides).forEach(function(k){ var o=document.createElement('option'); o.value=k; o.textContent=m.sides[k]; if(k===side.dataset.value) o.selected=true; side.appendChild(o); });
  }
  function words(){
    var m=markets[market.value]; if(!m) return;
    tip.value = m.label+': '+(m.sides[side.value]||'')+(m.line && line.value!=='' ? ' '+parseFloat(line.value) : '');
  }
  sides();
  market.addEventListener('change',function(){ side.dataset.value=''; sides(); words(); });
  side.addEventListener('change',words); line.addEventListener('input',words);
  // A different match typed by hand must not stay tied to the picked one.
  ['canvas-home','canvas-away'].forEach(function(i){ $(i).addEventListener('input',function(){ $('fx-id').value=''; }); });
  function find(){
    var fd=new FormData(); fd.append('_csrf',TP.csrf); fd.append('date',$('fx-date').value); fd.append('q',$('fx-q').value);
    list.textContent='Searching…';
    fetch(TP.apiBase+'/admin/feed/fixtures',{method:'POST',body:fd}).then(function(r){return r.json();}).then(function(r){
      list.textContent='';
      if(!r.success){ list.textContent=r.message; return; }
      if(!r.fixtures.length){ list.textContent='No matches found.'; return; }
      r.fixtures.forEach(function(f){
        var b=document.createElement('button'); b.type='button'; b.className='adm-btn adm-btn-ghost'; b.style.cssText='display:block;width:100%;text-align:left;margin-bottom:4px';
        b.textContent=f.kickoff.slice(11)+'  '+f.home+' v '+f.away+'  ('+f.league+')';
        b.addEventListener('click',function(){
          $('fx-id').value=f.id; $('canvas-home').value=f.home; $('canvas-away').value=f.away; $('canvas-sport').value='football';
          document.querySelector('[name=kickoff]').value=f.kickoff; list.textContent='Picked: '+f.home+' v '+f.away;
        });
        list.appendChild(b);
      });
      if(r.total>r.fixtures.length){ var n=document.createElement('div'); n.textContent='Showing '+r.fixtures.length+' of '+r.total+'. Type a team or league to narrow the list.'; list.appendChild(n); }
    }).catch(function(){ list.textContent='Search failed.'; });
  }
  $('fx-find').addEventListener('click',find);
  $('fx-q').addEventListener('keydown',function(e){ if(e.key==='Enter'){ e.preventDefault(); find(); } });
})();
document.getElementById('adm-tip-form').addEventListener('submit', function(e) {
  e.preventDefault();
  const isEdit = !!<?php echo $editTip ? 'true' : 'false'; ?>;
  const btn    = document.getElementById('canvas-submit-btn');
  const orig   = btn.textContent; btn.disabled=true; btn.textContent='Posting…';
  const fd = new FormData(this);
  const endpoint = isEdit ? TP.apiBase+'/tip/update' : TP.apiBase+'/tip/post';
  fetch(endpoint, {method:'POST', body:fd})
    .then(r=>r.json()).then(r=>{
      btn.disabled=false; btn.textContent=orig;
      const msg = document.getElementById('adm-canvas-msg');
      msg.className = 'adm-alert '+(r.success?'success':'error');
      msg.style.display = 'block';
      msg.textContent = r.message;
      if (r.success && !isEdit) {
        document.getElementById('adm-tip-form').reset();
        setTimeout(()=>{ msg.style.display='none'; location.reload(); }, 1200);
      } else if (r.success) {
        setTimeout(()=>location.href='<?php echo tp_url('canvas'); ?>', 900);
      }
    });
});
function delTip(id, name) {
  if (!confirm('Delete: ' + name + '?')) return;
  const fd = new FormData(); fd.append('id',id); fd.append('_csrf',TP.csrf);
  fetch(TP.apiBase+'/admin/delete-tip',{method:'POST',body:fd}).then(r=>r.json()).then(r=>{
    if(r.success) location.reload(); else alert(r.message);
  });
}
</script>
<?php require TIPSTER_ROOT.'/templates/admin/partials/admin_footer.php'; ?>
