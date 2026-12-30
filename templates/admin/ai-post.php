<?php if (!defined('TIPSTER_ROOT')) exit; require TIPSTER_ROOT.'/templates/admin/partials/admin_header.php';
TipsterAi::migrate();
$owner = TipsterAuth::can('settings');
$drafts = TipsterDrafts::open();
$url = tp_url('mcp');
$adminOnly = TipsterDB::getSetting('mcp_publish','chat') === 'admin';
$used = (string)TipsterDB::getSetting('mcp_last_used','');
$signed = TipsterMcpAuth::signedIn();
$changes = TipsterMcpTools::recent();
$steps = [
  'ChatGPT (sign-in, no key)' => "1. On a computer open chatgpt.com, then Settings > Apps & connectors, and turn on developer mode under Advanced.\n2. Press Create. Name: Naval Stakes. URL: $url\n3. Authentication: OAuth. Save, sign in to Naval Stakes and press Allow.\n4. In a new chat add Naval Stakes from the + menu.",
  'Claude: phone, desktop or claude.ai' => "1. Open claude.ai in a browser, then Settings > Connectors > Add custom connector.\n2. Name: Naval Stakes\n3. URL: $url\n4. Sign-in method: API key. Send as: Authorization: Bearer. Paste the key.\n5. Save. In a new chat turn Naval Stakes on. It then works in the phone app too, where you can speak to it.",
  'Claude Code' => "claude mcp add --transport http naval-stakes $url --header \"Authorization: Bearer YOUR_KEY\"",
  'Codex' => "Add to ~/.codex/config.toml:\n\n[mcp_servers.naval_stakes]\nurl = \"$url\"\nhttp_headers = { \"Authorization\" = \"Bearer YOUR_KEY\" }",
  'Gemini CLI' => "Add to ~/.gemini/settings.json:\n\n{\n  \"mcpServers\": {\n    \"naval-stakes\": {\n      \"httpUrl\": \"$url\",\n      \"headers\": { \"Authorization\": \"Bearer YOUR_KEY\" }\n    }\n  }\n}",
];
$say = "I want to post tips on Naval Stakes. Read my picks (voice, text or photo), ask me about anything missing, save them as a draft, show me the rows, and publish only when I say yes.";
$col = ['home'=>['Home',150], 'away'=>['Away',150], 'tip'=>['Pick',170], 'odds'=>['Odds',80], 'kickoff'=>['Kickoff (GMT)',180]];
?>
<div class="adm-content">
  <div class="adm-page-title" style="display:flex;align-items:center;gap:10px"><img src="<?php echo tp_asset('public/img/naval-ai.png'); ?>" alt="" width="40" height="40" style="border-radius:50%">Post with AI</div>
  <div id="dr-msg" class="adm-alert" role="status" style="display:none"></div>

  <form class="adm-card" id="dr-read" data-panel="Photo or notes" style="margin-bottom:18px">
    <div class="adm-card-title" style="margin-bottom:6px">From a photo or your notes</div>
    <p style="margin:0 0 12px;font-size:13px;color:var(--white3)">Take a picture of your handwritten picks, or paste them. The AI copies them into rows below. Nothing is posted until you check and publish.</p>
    <div class="adm-field"><label class="adm-label" for="dr-photo">Photo</label><input class="adm-input" type="file" id="dr-photo" name="photo" accept="image/*"></div>
    <div class="adm-field"><label class="adm-label" for="dr-notes">Or type / paste the picks</label><textarea class="adm-textarea" id="dr-notes" name="notes" rows="3" placeholder="Porto to win 1.80, today 19:00, free"></textarea></div>
    <button type="submit" class="adm-btn adm-btn-gold"<?php echo TipsterAi::ready()?'':' disabled'; ?>>Read them</button>
    <?php if (!TipsterAi::ready()): ?><span style="font-size:12px;color:var(--white4)"> Turn Naval AI on and add a key first.</span><?php endif; ?>
  </form>

  <?php foreach ($drafts as $d): ?>
  <form class="adm-card" data-panel="Photo or notes" data-draft="<?php echo $d['id']; ?>" style="margin-bottom:18px">
    <div class="adm-card-title" style="margin-bottom:10px">Draft <?php echo $d['id']; ?> <span class="adm-badge adm-badge-gold">Not published</span> <span style="font-size:12px;color:var(--white4);font-weight:400">from <?php echo $d['source']==='assistant'?'your AI assistant':($d['source']==='photo'?'a photo':'your notes'); ?>, <?php tp_e(date('D j M H:i', strtotime($d['created']))); ?></span></div>
    <?php foreach ($d['tips'] as $t): [$c, $bad] = TipsterDrafts::clean($t); ?>
    <div data-row data-keep="<?php echo tp_h(json_encode($t)); ?>" style="border-top:1px solid rgba(255,255,255,.07);padding:10px 0">
      <div style="display:flex;gap:8px;flex-wrap:wrap">
        <?php foreach ($col as $k=>[$label,$w]): ?><input class="adm-input" data-f="<?php echo $k; ?>" aria-label="<?php echo $label; ?>" placeholder="<?php echo $label; ?>" title="<?php echo $label; ?>" value="<?php tp_e($k==='odds' ? ($t['odds']>0 ? number_format($t['odds'],2,'.','') : '') : ($k==='kickoff' ? str_replace(' ','T',$t['kickoff']) : $t[$k])); ?>" <?php echo $k==='kickoff'?'type="datetime-local"':($k==='odds'?'inputmode="decimal"':''); ?> style="width:auto;flex:1 1 <?php echo $w; ?>px;min-width:0"><?php endforeach; ?>
        <select class="adm-input" data-f="access" aria-label="Who sees it" style="width:auto"><option value="free">Free</option><option value="vip" <?php echo $t['access']==='vip'?'selected':''; ?>>VIP</option></select>
        <button type="button" class="adm-btn adm-btn-sm adm-btn-ghost" data-drop>Remove</button>
      </div>
      <?php if ($bad): ?><p style="margin:6px 0 0;font-size:12px;color:#f0b429">Check <?php tp_e(implode(', ', $bad)); ?>.</p><?php elseif (TipsterDrafts::already($c)): ?><p style="margin:6px 0 0;font-size:12px;color:#f0b429">This looks to be on the site already.</p><?php endif; ?>
    </div>
    <?php endforeach; ?>
    <div style="display:flex;gap:8px;margin-top:8px;flex-wrap:wrap"><button type="submit" class="adm-btn adm-btn-gold">Publish to the site</button><button type="button" class="adm-btn adm-btn-ghost" data-discard>Delete draft</button></div>
  </form>
  <?php endforeach; ?>

  <?php if ($owner): ?>
  <div class="adm-card" data-panel="Connect an assistant">
    <div class="adm-card-title" style="margin-bottom:6px">Connect your own AI assistant</div>
    <p style="margin:0 0 12px;font-size:13px;color:var(--white3)">Speak or send a photo to your assistant, check what it reads back, say yes, and it is posted. It can post tips, correct them before kickoff, mark results, answer questions about your numbers, and change basic site details, the logo and pages. It shows every change before making it. <?php echo TipsterMcp::connected() ? 'A key is active'.($used ? ', last used '.tp_h($used) : ', not used yet').'.' : 'No key yet.'; ?><?php if ($signed) echo ' Signed in: '.tp_h(implode(', ', $signed)).'.'; ?></p>
    <div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:12px">
      <button type="button" class="adm-btn adm-btn-gold" data-key><?php echo TipsterMcp::connected()?'Make a new key':'Make a key'; ?></button>
      <?php if (TipsterMcp::connected() || $signed): ?><button type="button" class="adm-btn adm-btn-ghost" data-revoke>Disconnect</button><?php endif; ?>
    </div>
    <div id="dr-key" style="display:none;margin-bottom:14px"><p style="margin:0 0 6px;font-size:13px">Your key, shown only now. Treat it like a password.</p><div style="display:flex;gap:8px"><input class="adm-input" readonly aria-label="Your new key"><button type="button" class="adm-btn adm-btn-ghost" data-copy="key">Copy</button></div><p style="margin:6px 0 0;font-size:12px;color:var(--white4)">It is already filled into the steps below until you leave this page.</p></div>
    <div class="adm-field"><label class="adm-label" for="dr-mode">Who can press publish</label><select class="adm-input" id="dr-mode"><option value="chat">The assistant, after I say yes in the chat (tips and changes)</option><option value="admin" <?php echo $adminOnly?'selected':''; ?>>Only me, here in the admin</option></select></div>
    <?php foreach ($steps as $name => $text): ?>
    <div style="border-top:1px solid rgba(255,255,255,.07);padding:12px 0">
      <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:6px"><b style="font-size:14px"><?php tp_e($name); ?></b><button type="button" class="adm-btn adm-btn-sm adm-btn-ghost" data-copy="step">Copy</button></div>
      <pre style="margin:0;white-space:pre-wrap;word-break:break-word;font-size:12px;color:var(--white2);user-select:all"><?php tp_e($text); ?></pre>
    </div>
    <?php endforeach; ?>
    <div style="border-top:1px solid rgba(255,255,255,.07);padding:12px 0 0">
      <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:6px"><b style="font-size:14px">First message to send it</b><button type="button" class="adm-btn adm-btn-sm adm-btn-ghost" data-copy="step">Copy</button></div>
      <pre style="margin:0;white-space:pre-wrap;font-size:12px;color:var(--white2)"><?php tp_e($say); ?></pre>
    </div>
  </div>
  <div class="adm-card" data-panel="Changes">
    <div class="adm-card-title" style="margin-bottom:6px">Changes by your assistant</div>
    <p style="margin:0 0 12px;font-size:13px;color:var(--white3)">Tip corrections, site details, logo and pages it has prepared or changed. Undo puts them back.</p>
    <?php if (!$changes): ?><p style="margin:0;font-size:13px;color:var(--white4)">None yet.</p><?php endif; ?>
    <?php foreach ($changes as $c): ?>
    <div style="border-top:1px solid rgba(255,255,255,.07);padding:12px 0;display:flex;gap:12px;align-items:flex-start;justify-content:space-between">
      <details style="min-width:0;flex:1"><summary style="cursor:pointer;font-size:13px"><?php tp_e(mb_substr(strtok($c->summary, "\n"), 0, 110)); ?> <span class="adm-badge<?php echo $c->status==='proposed'?' adm-badge-gold':''; ?>"><?php echo ['proposed'=>'Not applied','applied'=>'Applied','undone'=>'Undone'][$c->status] ?? ''; ?></span></summary><pre style="margin:8px 0 0;white-space:pre-wrap;word-break:break-word;font-size:12px;color:var(--white3)"><?php tp_e($c->summary); ?></pre></details>
      <?php if ($c->status !== 'undone'): ?><button type="button" class="adm-btn adm-btn-sm adm-btn-ghost" data-change="<?php echo $c->status==='proposed'?'apply':'undo'; ?>" data-id="<?php echo (int)$c->id; ?>"><?php echo $c->status==='proposed'?'Apply':'Undo'; ?></button><?php endif; ?>
    </div>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>
</div>
<script>
(function(){
  var msg = document.getElementById('dr-msg');
  function show(ok, text){ msg.className = 'adm-alert ' + (ok?'success':'error'); msg.textContent = text; msg.style.display = 'block'; msg.scrollIntoView({block:'nearest'}); }
  function send(action, data, then, btn){
    data.append('_csrf', TP.csrf); if (btn) btn.disabled = true;
    fetch(TP.apiBase + '/admin/drafts/' + action, { method:'POST', body:data, credentials:'same-origin' }).then(function(r){ return r.json(); })
      .then(function(j){ show(j.success, j.message); if (btn) btn.disabled = false; if (j.success && then) then(j); })
      .catch(function(){ show(false, 'Network error.'); if (btn) btn.disabled = false; });
  }
  function reload(){ setTimeout(function(){ location.reload(); }, 900); }
  function form(o){ var d = new FormData(); for (var k in o) d.append(k, o[k]); return d; }
  // Phone photos are large: shrink them before sending.
  function shrink(file){
    return createImageBitmap(file, { imageOrientation:'from-image' }).then(function(b){
      var s = Math.min(1, 2000 / Math.max(b.width, b.height)), c = document.createElement('canvas'); c.width = b.width * s; c.height = b.height * s;
      c.getContext('2d').drawImage(b, 0, 0, c.width, c.height);
      return new Promise(function(done){ c.toBlob(function(x){ done(x || file); }, 'image/jpeg', 0.85); });
    }).catch(function(){ return file; });
  }
  var read = document.getElementById('dr-read');
  read.addEventListener('submit', function(e){
    e.preventDefault(); var btn = read.querySelector('[type=submit]'), f = document.getElementById('dr-photo').files[0];
    btn.disabled = true; show(true, 'Reading… this can take up to a minute.');
    (f ? shrink(f) : Promise.resolve(null)).then(function(blob){
      var d = form({ notes: document.getElementById('dr-notes').value }); if (blob) d.append('photo', blob, 'picks.jpg'); send('read', d, reload, btn);
    });
  });
  document.querySelectorAll('[data-draft]').forEach(function(f){
    f.addEventListener('submit', function(e){
      e.preventDefault();
      var rows = [].map.call(f.querySelectorAll('[data-row]'), function(r){
        var t = JSON.parse(r.dataset.keep); r.querySelectorAll('[data-f]').forEach(function(i){ t[i.dataset.f] = i.value.replace('T', i.dataset.f === 'kickoff' ? ' ' : 'T'); }); return t;
      });
      if (confirm('Publish ' + rows.length + ' tip' + (rows.length > 1 ? 's' : '') + ' to the site now?')) send('publish', form({ id: f.dataset.draft, tips: JSON.stringify(rows) }), reload, f.querySelector('[type=submit]'));
    });
    f.querySelectorAll('[data-drop]').forEach(function(b){ b.addEventListener('click', function(){ b.closest('[data-row]').remove(); }); });
    f.querySelector('[data-discard]').addEventListener('click', function(){ if (confirm('Delete this draft?')) send('discard', form({ id: f.dataset.draft }), reload); });
  });
  document.querySelectorAll('[data-change]').forEach(function(b){ b.addEventListener('click', function(){ if (confirm(b.textContent + ' this change?')) send(b.dataset.change, form({ id: b.dataset.id }), reload, b); }); });
  var key = document.querySelector('[data-key]');
  if (key) {
    key.addEventListener('click', function(){
      if (key.textContent.trim() !== 'Make a key' && !confirm('The current key stops working. Continue?')) return;
      send('key', form({}), function(j){
        var box = document.getElementById('dr-key'); box.style.display = 'block'; box.querySelector('input').value = j.key;
        document.querySelectorAll('pre').forEach(function(p){ p.textContent = p.textContent.split('YOUR_KEY').join(j.key); });
      }, key);
    });
    var rv = document.querySelector('[data-revoke]'); if (rv) rv.addEventListener('click', function(){ if (confirm('Disconnect every assistant using the key?')) send('revoke', form({}), reload); });
    document.getElementById('dr-mode').addEventListener('change', function(){ send('mode', form({ mode: this.value })); });
    document.querySelectorAll('[data-copy]').forEach(function(b){ b.addEventListener('click', function(){
      var t = b.dataset.copy === 'key' ? document.querySelector('#dr-key input').value : b.parentNode.parentNode.querySelector('pre').textContent;
      navigator.clipboard.writeText(t).then(function(){ b.textContent = 'Copied'; setTimeout(function(){ b.textContent = 'Copy'; }, 1500); });
    }); });
  }
})();
</script>
<?php require TIPSTER_ROOT.'/templates/admin/partials/admin_footer.php'; ?>
