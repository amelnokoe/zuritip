<?php if (!defined('TIPSTER_ROOT')) exit; ?>
<?php
require TIPSTER_ROOT.'/templates/admin/partials/admin_header.php';
$rows = $edit ? $edit->games : [[]];
$local = static fn($v) => $v ? date('Y-m-d\TH:i', strtotime($v)) : '';
$row = static function (array $g) use ($local) { ?>
  <div class="bg-row" style="border:1px solid var(--border);border-radius:10px;padding:10px;margin-bottom:8px">
    <div class="adm-grid-2">
      <input class="adm-input" data-k="home" placeholder="Home team" value="<?php tp_e($g['home'] ?? ''); ?>">
      <input class="adm-input" data-k="away" placeholder="Away team" value="<?php tp_e($g['away'] ?? ''); ?>">
      <input class="adm-input" data-k="tip" placeholder="Pick, e.g. Over 2.5 goals" value="<?php tp_e($g['tip'] ?? ''); ?>">
      <input class="adm-input" data-k="odds" type="number" step="0.01" min="1.01" placeholder="Odds" value="<?php tp_e($g['odds'] ?? ''); ?>">
      <input class="adm-input" data-k="kickoff" type="datetime-local" aria-label="Kickoff (GMT)" value="<?php tp_e($local($g['kickoff'] ?? '')); ?>">
      <input class="adm-input" data-k="league" placeholder="League (optional)" value="<?php tp_e($g['league'] ?? ''); ?>">
      <select class="adm-select" data-k="sport" aria-label="Sport"><?php foreach (['football','basketball'] as $s): ?><option value="<?php echo $s; ?>"<?php if (($g['sport'] ?? '') === $s) echo ' selected'; ?>><?php echo ucfirst($s); ?></option><?php endforeach; ?></select>
      <select class="adm-select" data-k="result" aria-label="Result"><?php foreach (TipsterBanger::RESULTS as $s): ?><option value="<?php echo $s; ?>"<?php if (($g['result'] ?? 'pending') === $s) echo ' selected'; ?>><?php echo ucfirst($s); ?></option><?php endforeach; ?></select>
    </div>
    <button type="button" class="adm-btn adm-btn-ghost adm-btn-sm bg-remove" style="margin-top:8px">Remove match</button>
  </div>
<?php };
?>
<div class="adm-content">
  <div class="adm-page-title">Naval Banger</div>
  <div class="adm-alert" id="bg-msg" style="margin-bottom:14px"></div>

  <form class="adm-card" id="bg-form" style="margin-bottom:16px">
    <div class="adm-card-title" style="margin-bottom:12px"><?php echo $edit ? 'Edit Banger' : 'Publish a Banger'; ?></div>
    <input type="hidden" name="id" value="<?php echo $edit ? (int)$edit->id : 0; ?>">
    <div class="adm-grid-2">
      <div class="adm-field"><label class="adm-label">Booking code</label><input class="adm-input" name="booking_code" maxlength="60" value="<?php tp_e($edit->booking_code ?? ''); ?>"></div>
      <div class="adm-field"><label class="adm-label">Note to members (optional)</label><input class="adm-input" name="note" maxlength="300" value="<?php tp_e($edit->note ?? ''); ?>"></div>
    </div>
    <div style="font-size:12px;color:var(--white5);margin-bottom:8px">Kickoff times are GMT. To mark results, press Edit on a Banger below and set each match.</div>
    <div id="bg-rows"><?php foreach ($rows as $g) $row((array)$g); ?></div>
    <template id="bg-blank"><?php $row([]); ?></template>
    <div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:8px">
      <button type="button" class="adm-btn adm-btn-ghost" id="bg-add">+ Add match</button>
      <?php if ($edit): ?><button type="button" class="adm-btn adm-btn-ghost" data-all="won">All won</button><button type="button" class="adm-btn adm-btn-ghost" data-all="lost">All lost</button><?php endif; ?>
      <button type="submit" class="adm-btn adm-btn-gold"><?php echo $edit ? 'Save changes' : 'Publish Banger'; ?></button>
      <?php if ($edit): ?><a class="adm-btn adm-btn-ghost" href="<?php echo tp_url('admin/banger'); ?>">Cancel</a><?php endif; ?>
    </div>
  </form>

  <div class="adm-card" style="margin-bottom:16px">
    <div class="adm-card-title" style="margin-bottom:12px">Published</div>
    <?php if (!$list): ?><div class="adm-empty">No Banger yet.</div><?php else: ?>
    <table class="adm-table"><thead><tr><th>Slip</th><th>Posted</th><th>Result</th><th></th></tr></thead><tbody>
      <?php foreach ($list as $b): ?><tr>
        <td><strong><?php tp_e($b->booking_code ?: '#'.$b->id); ?></strong><br><small><?php echo count($b->games); ?> games · <?php tp_e($b->odds); ?> odds</small></td>
        <td style="font-size:12px"><?php tp_e(date('d M H:i', strtotime($b->published_at))); ?></td>
        <td><span class="adm-badge <?php echo $b->state === 'won' ? 'adm-badge-green' : ($b->state === 'lost' ? 'adm-badge-red' : 'adm-badge-gray'); ?>"><?php echo strtoupper($b->state); ?></span></td>
        <td style="white-space:nowrap"><a class="adm-btn adm-btn-ghost adm-btn-sm" href="<?php echo tp_url('admin/banger?edit='.$b->id); ?>">Edit / results</a> <button type="button" class="adm-btn adm-btn-red adm-btn-sm bg-delete" data-id="<?php echo (int)$b->id; ?>">Delete</button></td>
      </tr><?php endforeach; ?>
    </tbody></table>
    <?php endif; ?>
  </div>

  <?php if (TipsterAuth::can('members')): ?>
  <div class="adm-card" style="margin-bottom:16px">
    <div class="adm-card-title" style="margin-bottom:12px">Subscribers (<?php echo count($subs); ?>)</div>
    <?php if ($subs): ?><table class="adm-table"><thead><tr><th>Member</th><th>Until</th><th></th></tr></thead><tbody>
      <?php foreach ($subs as $s): ?><tr><td><?php tp_e($s->username ?: $s->name); ?><br><small><?php tp_e($s->phone); ?></small></td><td style="font-size:12px"><?php tp_e(date('d M Y H:i', strtotime($s->expires_at))); ?></td>
        <td><button type="button" class="adm-btn adm-btn-red adm-btn-sm bg-revoke" data-id="<?php echo (int)$s->user_id; ?>">Remove</button></td></tr><?php endforeach; ?>
    </tbody></table><?php endif; ?>
    <form id="bg-grant" style="display:flex;gap:8px;flex-wrap:wrap;margin-top:12px"><input class="adm-input" name="who" placeholder="Username or email" style="max-width:260px" required><button class="adm-btn adm-btn-gold" type="submit">Give 7 days</button></form>
    <div style="font-size:12px;color:var(--white5);margin-top:6px">For a member you want to add by hand. Members paying the normal way are added automatically when you confirm the payment as Naval Banger.</div>
  </div>
  <?php endif; ?>

  <?php if (TipsterAuth::can('settings')): ?>
  <form class="adm-card" id="bg-settings">
    <div class="adm-card-title" style="margin-bottom:12px">Offer</div>
    <div class="adm-grid-2">
      <div class="adm-field"><label class="adm-label">Price per week (<?php tp_e(TipsterAccess::currency()); ?>)</label><input class="adm-input" name="price" type="number" step="0.01" min="1" value="<?php tp_e(TipsterBanger::price()); ?>"></div>
      <div class="adm-field"><label class="adm-label">Places (0 means no limit)</label><input class="adm-input" name="slots" type="number" min="0" value="<?php echo TipsterBanger::slots(); ?>"></div>
    </div>
    <label style="display:flex;gap:8px;align-items:center;margin:8px 0;font-size:13px"><input type="checkbox" name="enabled" value="1"<?php if (TipsterBanger::enabled()) echo ' checked'; ?>> Naval Banger is open for VIP members to join</label>
    <button class="adm-btn adm-btn-gold" type="submit">Save</button>
  </form>
  <?php endif; ?>
</div>
<script>
(function () {
  var box = document.getElementById('bg-msg');
  function say(ok, text) { box.className = 'adm-alert ' + (ok ? 'success' : 'error'); box.style.display = 'block'; box.textContent = text; box.scrollIntoView({block: 'nearest'}); }
  function api(action, data, then) {
    var fd = data instanceof FormData ? data : new FormData();
    if (!(data instanceof FormData)) Object.keys(data).forEach(function (k) { fd.append(k, data[k]); });
    fd.append('_csrf', TP.csrf);
    fetch(TP.apiBase + '/admin/banger/' + action, {method: 'POST', body: fd}).then(function (r) { return r.json(); })
      .catch(function () { return {success: false, message: 'Network error.'}; })
      .then(function (r) { say(r.success, r.message); if (r.success && then) setTimeout(then, 700); else if (!r.success) busy = false; });
  }
  var busy = false, rows = document.getElementById('bg-rows'), home = '<?php echo tp_url('admin/banger'); ?>';
  function reload() { location.href = home; }
  document.getElementById('bg-add').addEventListener('click', function () { rows.appendChild(document.getElementById('bg-blank').content.cloneNode(true)); });
  rows.addEventListener('click', function (e) { if (e.target.classList.contains('bg-remove') && rows.children.length > 1) e.target.closest('.bg-row').remove(); });
  document.querySelectorAll('[data-all]').forEach(function (b) { b.addEventListener('click', function () { rows.querySelectorAll('[data-k=result]').forEach(function (s) { s.value = b.dataset.all; }); }); });
  document.getElementById('bg-form').addEventListener('submit', function (e) {
    e.preventDefault();
    if (busy) return;
    var fd = new FormData(e.target), games = Array.prototype.map.call(rows.querySelectorAll('.bg-row'), function (r) {
      var g = {}; r.querySelectorAll('[data-k]').forEach(function (i) { g[i.dataset.k] = i.value.replace(i.type === 'datetime-local' ? 'T' : '', i.type === 'datetime-local' ? ' ' : ''); }); return g;
    });
    fd.append('games', JSON.stringify(games));
    busy = true; api('save', fd, reload);
  });
  document.querySelectorAll('.bg-delete').forEach(function (b) { b.addEventListener('click', function () { if (confirm('Delete this Banger? Members will no longer see it.')) api('delete', {id: b.dataset.id}, reload); }); });
  document.querySelectorAll('.bg-revoke').forEach(function (b) { b.addEventListener('click', function () { if (confirm('Remove this member from Naval Banger? No money is returned automatically.')) api('revoke', {user_id: b.dataset.id}, reload); }); });
  var grant = document.getElementById('bg-grant'), set = document.getElementById('bg-settings');
  if (grant) grant.addEventListener('submit', function (e) { e.preventDefault(); api('grant', new FormData(grant), reload); });
  if (set) set.addEventListener('submit', function (e) { e.preventDefault(); api('settings', new FormData(set)); });
})();
</script>
<?php require TIPSTER_ROOT.'/templates/admin/partials/admin_footer.php'; ?>
