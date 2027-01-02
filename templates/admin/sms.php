<?php if (!defined('TIPSTER_ROOT')) exit; ?>
<?php
require TIPSTER_ROOT.'/templates/admin/partials/admin_header.php';
$p = TipsterConfig::get('db_prefix', 'tp_');
$slips = TipsterSms::slips();
$log = TipsterDB::rows("SELECT l.*, u.username FROM `{$p}sms_log` l LEFT JOIN `{$p}users` u ON u.id=l.user_id ORDER BY l.id DESC LIMIT 60");
$queued = (int)TipsterDB::val("SELECT COUNT(*) FROM `{$p}sms_log` WHERE status='queued'");
$people = TipsterDB::row("SELECT COUNT(*) n, SUM(phone IS NOT NULL AND phone<>'') phones, SUM(sms_optin=1 AND phone<>'') optin FROM `{$p}users` WHERE role='member' AND status='active'");
$hasKey = TipsterSms::key() !== '';
TipsterPush::migrate();
$devices = TipsterDB::row("SELECT COUNT(DISTINCT s.user_id) m, COUNT(*) d FROM `{$p}push_subs` s JOIN `{$p}users` u ON u.id=s.user_id WHERE u.status='active' AND u.vip_expiry>?", [tp_now()]);
$toggle = static function (string $name, bool $on, string $label) {
    echo '<label style="display:flex;gap:8px;align-items:center;margin:8px 0;font-size:13px"><input type="checkbox" name="'.tp_h($name).'" value="1"'.($on ? ' checked' : '').'> '.tp_h($label).'</label>';
};
?>
<div class="adm-content">
  <div class="adm-page-title">SMS</div>
  <div class="adm-alert" id="sms-msg" style="margin-bottom:14px"></div>
  <?php if (!TipsterSms::enabled()): ?><div class="adm-card" style="margin-bottom:16px;font-size:13px">SMS is <strong>off</strong>. Save your mNotify API key, send a test, then tick “Send SMS”, all under the Connection and Test tabs.</div><?php endif; ?>
  <div class="adm-card" style="margin-bottom:16px;font-size:13px"><?php echo (int)$people->n; ?> members · <?php echo (int)$people->phones; ?> with a phone number · <?php echo (int)$people->optin; ?> asked for SMS alerts</div>

  <div data-panel="Send alerts">
  <div class="adm-card" style="margin-bottom:16px">
    <?php $ready = array_filter($slips, static fn($s) => $s['state'] === 'won' || ($s['state'] === 'lost' && TipsterSms::lostAllowed())); ?>
    <?php if (!$ready): ?><div class="adm-empty">No slip from the last 7 days is ready. A slip appears here when every game on it has a result.</div>
    <?php else: ?>
    <table class="adm-table">
      <thead><tr><th>Slip</th><th>Posted</th><th>Result</th><th>Send to</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($ready as $s): ?>
        <tr data-slip="<?php tp_e($s['key']); ?>">
          <td><strong><?php tp_e($s['code']); ?></strong> <span class="adm-badge <?php echo $s['vip'] ? 'adm-badge-gold' : 'adm-badge-gray'; ?>"><?php echo $s['vip'] ? 'VIP' : 'Free'; ?></span><br><small><?php echo (int)$s['games'].($s['games'] === 1 ? ' game' : ' games'); ?> · <?php tp_e($s['odds']); ?> odds</small></td>
          <td style="font-size:12px"><?php tp_e(date('d M H:i', strtotime($s['published']))); ?></td>
          <td><span class="adm-badge <?php echo $s['state'] === 'won' ? 'adm-badge-green' : 'adm-badge-red'; ?>"><?php echo strtoupper($s['state']); ?></span></td>
          <td><select class="adm-select"><?php foreach (TipsterSms::AUDIENCES as $k => $v): ?><option value="<?php echo $k; ?>"><?php tp_e($v); ?></option><?php endforeach; ?></select></td>
          <td><button type="button" class="adm-btn adm-btn-gold adm-btn-sm sms-send">Review and send</button></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    <?php endif; ?>
  </div>
  </div>

  <div data-panel="Test">
  <form class="adm-card" id="sms-test" style="margin-bottom:16px">
    <div class="adm-grid-2">
      <div class="adm-field"><label class="adm-label" for="t-kind">Message</label><select class="adm-select" id="t-kind" name="kind"><?php foreach (TipsterSms::TEMPLATES as $k => $t): ?><option value="<?php echo $k; ?>"><?php tp_e($t[0]); ?></option><?php endforeach; ?></select></div>
      <div class="adm-field"><label class="adm-label" for="t-phone">Phone number</label><input class="adm-input" id="t-phone" name="phone" inputmode="tel" placeholder="0241234567"></div>
    </div>
    <div style="font-size:12px;color:var(--white4);margin-bottom:6px">With sample details, using your wording from the message tabs:</div>
    <div id="t-preview" style="font-size:13px;margin-bottom:12px;padding:10px;border:1px dashed rgba(255,255,255,.15);border-radius:8px"></div>
    <button class="adm-btn adm-btn-gold" type="submit">Send test SMS</button>
    <button class="adm-btn adm-btn-ghost" type="button" id="t-report" hidden>Check delivery</button>
  </form>
  </div>

  <form class="adm-card" id="sms-templates" data-panel="New predictions|Account messages|Result messages" style="margin-bottom:16px">
    <div data-panel="New predictions" style="margin-bottom:14px">
      <div style="font-size:13px;margin-bottom:6px">When a VIP prediction is published, active VIP members can be told. One alert per slip. VIP members with notifications on: <?php echo (int)$devices->m; ?> (devices: <?php echo (int)$devices->d; ?>).</div>
      <?php $toggle('push_enabled', TipsterPush::enabled(), 'Send browser notifications (new VIP predictions and VIP wins)');
            $toggle('push_win_free', TipsterPush::freeWins(), 'Also tell free members when a VIP slip wins');
            $toggle('win_banner', (bool)(int)TipsterDB::getSetting('win_banner', 1), 'Show the VIP win banner on the site for 48 hours after a win');
            $toggle('sms_new_enabled', TipsterSms::newAllowed(), 'Also send an SMS (uses credits; only to VIP members who asked for SMS alerts)'); ?>
      <button type="button" class="adm-btn adm-btn-ghost adm-btn-sm" data-act="pushtest">Send a test notification to my devices</button>
    </div>
    <div style="font-size:12px;color:var(--white4);margin-bottom:14px">You can use: <?php tp_e(implode('  ', TipsterSms::VARS)); ?>. One SMS holds 160 characters; symbols like GH₵ or emoji cut that to 70.</div>
    <?php foreach (TipsterSms::TEMPLATES as $k => $t): ?>
      <div class="adm-field" data-panel="<?php echo in_array($k, ['vip_new','banger_new'], true) ? 'New predictions' : ($t[3] ? 'Account messages' : 'Result messages'); ?>">
        <label class="adm-label" for="tpl-<?php echo $k; ?>"><?php tp_e($t[0]); ?></label>
        <div style="font-size:12px;color:var(--white4);margin-bottom:4px"><?php tp_e($t[1]); ?></div>
        <textarea class="adm-textarea sms-tpl" id="tpl-<?php echo $k; ?>" name="tpl_<?php echo $k; ?>" data-default="<?php tp_e($t[2]); ?>" rows="2" maxlength="480"><?php tp_e(TipsterSms::template($k)); ?></textarea>
        <div style="display:flex;gap:12px;justify-content:space-between;font-size:11px;color:var(--white4)"><span class="sms-count"></span><a href="#" class="sms-reset">Use the default text</a></div>
        <?php if ($t[3]) $toggle('on_'.$k, TipsterSms::on($k), 'Send this automatically'); ?>
      </div>
    <?php endforeach; ?>
    <button class="adm-btn adm-btn-gold" type="submit">Save</button>
  </form>

  <div data-panel="Log">
  <div class="adm-card">
    <div style="display:flex;gap:8px;margin-bottom:10px">
      <button type="button" class="adm-btn adm-btn-ghost adm-btn-sm" data-act="retry">Retry failed (last 3 days)</button>
      <?php if ($queued): ?><button type="button" class="adm-btn adm-btn-gold adm-btn-sm" id="sms-resume">Send <?php echo $queued; ?> waiting</button><?php endif; ?>
    </div>
    <?php if (!$log): ?><div class="adm-empty">Nothing sent yet.</div><?php else: ?>
    <table class="adm-table">
      <thead><tr><th>When</th><th>To</th><th>Message</th><th>Status</th></tr></thead>
      <tbody><?php foreach ($log as $m): ?>
        <tr><td style="font-size:11px"><?php tp_e(date('d/m H:i', strtotime($m->created_at))); ?></td>
          <td style="font-size:12px"><?php tp_e($m->username ?: 'test'); ?><br><small><?php tp_e($m->phone); ?></small></td>
          <td style="font-size:12px"><?php tp_e($m->message); ?></td>
          <td><span class="adm-badge <?php echo $m->status === 'sent' || $m->status === 'emailed' ? 'adm-badge-green' : ($m->status === 'failed' ? 'adm-badge-red' : 'adm-badge-gold'); ?>"><?php tp_e(strtoupper($m->status)); ?></span><?php if ($m->error): ?><br><small><?php tp_e($m->error); ?></small><?php endif; ?></td></tr>
      <?php endforeach; ?></tbody>
    </table>
    <?php endif; ?>
  </div>
  </div>

  <div data-panel="Connection">
  <form class="adm-card" id="sms-settings" style="margin-bottom:16px" autocomplete="off">
    <div class="adm-grid-2">
      <div class="adm-field"><label class="adm-label" for="s-key">API key</label><input class="adm-input" id="s-key" name="api_key" type="password" autocomplete="new-password" placeholder="<?php echo $hasKey ? 'Saved. Leave empty to keep it' : 'Paste your mNotify API key'; ?>"></div>
      <div class="adm-field"><label class="adm-label" for="s-sender">Sender ID (11 characters at most)</label><input class="adm-input" id="s-sender" name="sender" maxlength="11" value="<?php tp_e(TipsterSms::sender()); ?>"></div>
    </div>
    <?php $toggle('sms_enabled', (bool)(int)TipsterDB::getSetting('sms_enabled', 0), 'Send SMS');
          $toggle('sms_lost_enabled', TipsterSms::lostAllowed(), 'Also let me send messages for lost slips');
          $toggle('sms_require_phone', TipsterSms::phoneRequired(), 'Require a phone number when someone signs up'); ?>
    <div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:12px">
      <button class="adm-btn adm-btn-gold" type="submit">Save</button>
      <button class="adm-btn adm-btn-ghost" type="button" data-act="balance">Check balance</button>
      <button class="adm-btn adm-btn-ghost" type="button" data-act="register">Register sender ID</button>
      <button class="adm-btn adm-btn-ghost" type="button" data-act="sender">Check sender approval</button>
    </div>
  </form>
  </div>
</div>
<script>
(function () {
  var box = document.getElementById('sms-msg'), campaign = '';
  var sample = <?php echo json_encode(TipsterSms::sample() + ['site'=>preg_replace('#^https?://#', '', rtrim(tp_url(''), '/'))], JSON_HEX_TAG); ?>;
  function say(ok, text) { box.className = 'adm-alert ' + (ok ? 'success' : 'error'); box.style.display = 'block'; box.textContent = text; box.scrollIntoView({block: 'nearest'}); }
  function api(action, data) {
    var fd = data instanceof FormData ? data : new FormData();
    if (data && !(data instanceof FormData)) Object.keys(data).forEach(function (k) { fd.append(k, data[k]); });
    fd.append('_csrf', TP.csrf);
    return fetch(TP.apiBase + '/admin/sms/' + action, {method: 'POST', body: fd}).then(function (r) { return r.json(); })
      .catch(function () { return {success: false, message: 'Network error.'}; });
  }
  function drain() {
    return api('process').then(function (r) {
      if (!r.success) return say(false, r.message);
      if (r.left && (r.sent || r.failed)) { say(true, r.left + ' still to send… keep this page open.'); return drain(); }
      location.reload();
    });
  }
  function filled(id) { return document.getElementById('tpl-' + id).value.replace(/\{(\w+)\}/g, function (m, k) { return k in sample ? sample[k] : m; }); }
  function preview() { document.getElementById('t-preview').textContent = filled(document.getElementById('t-kind').value); }
  document.getElementById('t-kind').addEventListener('change', preview);
  document.querySelectorAll('.sms-tpl').forEach(function (t) {
    var count = t.parentNode.querySelector('.sms-count');
    function update() {
      var text = filled(t.id.slice(4)), uni = /[^\x20-\x7E\n\r£¥èéùìòÇØøÅåÆæßÉ¤¡ÄÖÑÜ§¿äöñüà€]/.test(text), one = uni ? 70 : 160;
      count.textContent = text.length + ' characters with sample details, ' + (text.length <= one ? 1 : Math.ceil(text.length / (uni ? 67 : 153))) + ' SMS';
      preview();
    }
    t.addEventListener('input', update); update();
    t.parentNode.querySelector('.sms-reset').addEventListener('click', function (e) { e.preventDefault(); t.value = t.dataset.default; update(); });
  });
  document.getElementById('sms-test').addEventListener('submit', function (e) {
    e.preventDefault();
    var kind = document.getElementById('t-kind').value;
    say(true, 'Sending…');
    api('test', {kind: kind, phone: document.getElementById('t-phone').value, text: document.getElementById('tpl-' + kind).value}).then(function (r) {
      say(r.success, r.message); campaign = r.campaign || ''; document.getElementById('t-report').hidden = !campaign;
    });
  });
  document.getElementById('t-report').addEventListener('click', function () { api('delivery', {campaign: campaign}).then(function (r) { say(r.success, r.message); }); });
  ['sms-settings:save', 'sms-templates:templates'].forEach(function (pair) {
    var p = pair.split(':');
    document.getElementById(p[0]).addEventListener('submit', function (e) {
      e.preventDefault();
      api(p[1], new FormData(e.target)).then(function (r) { say(r.success, r.message); if (r.success && p[1] === 'save') setTimeout(function () { location.reload(); }, 700); });
    });
  });
  document.querySelectorAll('[data-act]').forEach(function (b) {
    b.addEventListener('click', function () {
      if (b.dataset.act === 'register' && !confirm('Send the saved sender ID to mNotify for approval?')) return;
      api(b.dataset.act).then(function (r) { say(r.success, r.message); if (b.dataset.act === 'retry' && r.success) drain(); });
    });
  });
  var resume = document.getElementById('sms-resume');
  if (resume) resume.addEventListener('click', function () { resume.disabled = true; drain(); });
  document.querySelectorAll('.sms-send').forEach(function (b) {
    b.addEventListener('click', function () {
      var row = b.closest('tr'), data = {slip: row.dataset.slip, audience: row.querySelector('select').value};
      b.disabled = true;
      api('preview', data).then(function (r) {
        b.disabled = false;
        if (!r.success) return say(false, r.message);
        var skipped = Object.keys(r.skipped || {}).map(function (k) { return r.skipped[k] + ' ' + k; }).join(', ');
        if (!r.count && !r.emails) return say(false, 'Nobody to send to' + (skipped ? ' (' + skipped + ')' : '') + '.');
        var text = 'Send ' + r.count + ' texts (' + r.parts + ' SMS credits)' + (r.emails ? ' and ' + r.emails + ' emails' : '') + '?\n\n' + r.example +
          (skipped ? '\n\nLeft out: ' + skipped : '') + (r.balance === null ? '' : '\nBalance: ' + r.balance) +
          (r.balance !== null && r.balance < r.parts ? '\nNOT ENOUGH BALANCE for everyone.' : '') + '\n\nA sent message cannot be taken back.';
        if (!confirm(text)) return;
        b.disabled = true;
        api('send', data).then(function (s) { say(s.success, s.message); if (s.success) drain(); else b.disabled = false; });
      });
    });
  });
})();
</script>
<?php require TIPSTER_ROOT.'/templates/admin/partials/admin_footer.php'; ?>
