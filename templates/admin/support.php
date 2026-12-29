<?php if (!defined('TIPSTER_ROOT')) exit; require TIPSTER_ROOT.'/templates/admin/partials/admin_header.php';
$cats = ['technical'=>'Technical assistance','module_purchase'=>'Module purchase enquiry','module_request'=>'Request a new module','feature_request'=>'Feature request','billing'=>'Billing / license','other'=>'Other']; ?>
<div class="adm-content">
  <div class="adm-page-title">Support &amp; chat</div>
  <?php if (!$available): ?>
    <div class="adm-card"><p style="color:var(--white3)">Support is available once this installation has an active KSN Studio license. <a href="<?php echo tp_url('admin/license'); ?>" style="color:var(--gold)">Activate a license →</a></p></div>
  <?php else: ?>
  <div id="sp-msg" class="adm-alert"></div>
  <div class="sp-grid">
    <div class="adm-card sp-side adm-sticky">
      <div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:12px">
        <button class="adm-btn adm-btn-gold adm-btn-sm" id="sp-chat"><?php echo tp_icon('message-square',14); ?> Live chat</button>
        <button class="adm-btn adm-btn-ghost adm-btn-sm" id="sp-new"><?php echo tp_icon('plus',14); ?> New request</button></div>
      <div id="sp-list" style="color:var(--white4);font-size:13px">Loading…</div>
    </div>
    <div class="adm-card" id="sp-main">
      <div id="sp-new-box" style="display:none">
        <div class="adm-card-title" style="margin-bottom:12px">New support request</div>
        <form id="sp-form" onsubmit="return false">
          <div class="adm-field"><label class="adm-label">What do you need?</label><select class="adm-select" name="category" id="sp-cat"><?php foreach ($cats as $k=>$l): ?><option value="<?php echo $k; ?>"><?php echo $l; ?></option><?php endforeach; ?></select></div>
          <div class="adm-field" id="sp-mod-wrap" style="display:none"><label class="adm-label">Module</label><select class="adm-select" name="module_slug"><option value="">— choose a premium module / or describe below —</option><?php foreach ($paid as $m): ?><option value="<?php tp_e($m['slug']); ?>"><?php tp_e($m['name']); ?> — <?php tp_e($m['price_label'] ?? 'Paid'); ?><?php echo !empty($m['entitled']) ? ' (already in your license)' : ''; ?></option><?php endforeach; ?></select></div>
          <div class="adm-field"><label class="adm-label">Subject</label><input class="adm-input" name="subject" maxlength="160" required></div>
          <div class="adm-field"><label class="adm-label">Message</label><textarea class="adm-textarea" name="message" rows="6" maxlength="8000" required></textarea></div>
          <div class="adm-field"><label class="adm-label">Screenshots / files (PNG, JPG, GIF, WebP, PDF, TXT · 3 MB each · max 3)</label><input type="file" name="files[]" multiple class="adm-input"></div>
          <button class="adm-btn adm-btn-gold" id="sp-send-new"><?php echo tp_icon('send',14); ?> Send request</button>
        </form>
      </div>
      <div id="sp-thread-box" style="display:none">
        <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;margin-bottom:10px"><div><div class="adm-card-title" id="sp-title"></div><div id="sp-sub" style="font-size:12px;color:var(--white4)"></div></div><button class="adm-btn adm-btn-ghost adm-btn-sm" id="sp-close"></button></div>
        <div id="sp-thread" class="sp-thread"></div>
        <form id="sp-reply" onsubmit="return false" style="margin-top:12px"><textarea class="adm-textarea" name="message" rows="3" placeholder="Type your message…" maxlength="8000"></textarea>
          <div style="display:flex;gap:8px;align-items:center;margin-top:8px;flex-wrap:wrap"><input type="file" name="files[]" multiple class="adm-input" style="max-width:260px"><button class="adm-btn adm-btn-gold" id="sp-send"><?php echo tp_icon('send',14); ?> Send</button></div></form>
      </div>
      <p id="sp-empty" style="color:var(--white4)">Choose a conversation, start a live chat, or send a new request. KSN Studio replies appear here and a badge shows in the sidebar.</p>
    </div>
  </div>
  <?php endif; ?>
</div>
<style>.sp-grid{display:grid;grid-template-columns:300px minmax(0,1fr);gap:16px}@media(max-width:900px){.sp-grid{grid-template-columns:1fr}}
.sp-side{min-width:0}.sp-item{display:block;padding:10px;border-radius:10px;border:1px solid rgba(255,255,255,.08);margin-bottom:8px;cursor:pointer;color:inherit}.sp-item:hover,.sp-item.on{background:rgba(245,166,35,.1);border-color:rgba(245,166,35,.4)}
.sp-item b{display:block;font-size:13px;color:var(--white)}.sp-dot{display:inline-block;background:var(--gold);color:#000;border-radius:10px;padding:0 6px;font-size:11px;margin-left:6px}
.sp-thread{display:grid;gap:10px;max-height:56vh;overflow:auto;padding-right:4px}.sp-m{max-width:84%;padding:10px 14px;border-radius:14px;background:rgba(255,255,255,.06);white-space:pre-wrap;overflow-wrap:anywhere;font-size:14px}
.sp-m.customer{justify-self:end;background:rgba(245,166,35,.14)}.sp-m small{display:block;color:var(--white4);font-size:11px;margin-bottom:4px}.sp-m a{display:inline-block;margin:6px 8px 0 0;color:var(--gold)}</style>
<?php if ($available): ?>
<script>
(function(){
  var cur=0,last=0,timer=null,chat=false, msg=document.getElementById('sp-msg');
  function esc(s){var d=document.createElement('div');d.textContent=s==null?'':s;return d.innerHTML}
  function show(r){ msg.className='adm-alert '+(r.success?'success':'error'); msg.style.display='block'; msg.textContent=r.message||''; }
  function post(a,fd,done){ fd.append('_csrf',TP.csrf); fetch(TP.apiBase+'/admin/support/'+a,{method:'POST',body:fd}).then(function(r){return r.json()}).then(done).catch(function(){done({success:false,message:'Network error.'})}); }
  function form(o){ var fd=new FormData(); for(var k in o) fd.append(k,o[k]); return fd; }
  function panes(w){ ['sp-new-box','sp-thread-box','sp-empty'].forEach(function(i){document.getElementById(i).style.display=(i===w)?'':'none'}); }
  function loadList(){ post('list',form({}),function(r){ var el=document.getElementById('sp-list'); if(!r.success){ el.textContent=r.message; return; }
    el.innerHTML=(r.tickets||[]).map(function(t){ return '<a class="sp-item'+(t.id==cur?' on':'')+'" data-id="'+t.id+'"><b>#'+t.id+' '+esc(t.subject)+(t.unread_customer>0?'<span class="sp-dot">'+t.unread_customer+'</span>':'')+'</b><span style="font-size:11px">'+esc(t.channel==='chat'?'Live chat':'Ticket')+' · '+esc(t.status)+' · '+esc(t.updated_at.slice(0,16))+'</span></a>'; }).join('')||'No conversations yet.';
    el.querySelectorAll('[data-id]').forEach(function(a){ a.onclick=function(){ openT(a.dataset.id); }; }); }); }
  function render(ms){ var th=document.getElementById('sp-thread'); ms.forEach(function(m){ last=Math.max(last,m.id);
    var files=(m.files||[]).map(function(f){return '<a href="'+TP.base+'/admin/support-file?id='+f.id+'" target="_blank" rel="noopener">'+esc(f.name)+'</a>'}).join('');
    th.insertAdjacentHTML('beforeend','<div class="sp-m '+(m.author==='customer'?'customer':'staff')+'"><small>'+esc(m.author==='customer'?m.author_name:'KSN Studio Support')+' · '+esc(m.created_at)+' UTC</small>'+esc(m.body)+files+'</div>'); }); th.scrollTop=th.scrollHeight; }
  function poll(){ if(!cur) return; post('thread',form({ticket_id:cur,after_id:last}),function(r){ if(r.success&&r.messages&&r.messages.length){ render(r.messages); loadList(); } }); }
  function openT(id){ cur=+id; last=0; clearInterval(timer); document.getElementById('sp-thread').innerHTML='';
    post('thread',form({ticket_id:id,after_id:0}),function(r){ if(!r.success){ show(r); return; } var t=r.ticket; chat=t.channel==='chat'; panes('sp-thread-box');
      document.getElementById('sp-title').textContent='#'+t.id+' · '+t.subject; document.getElementById('sp-sub').textContent=(chat?'Live chat':'Ticket')+' · '+t.status;
      var cb=document.getElementById('sp-close'); cb.textContent=t.status==='closed'?'Reopen':'Close'; cb.dataset.to=t.status==='closed'?'open':'closed';
      render(r.messages); loadList(); timer=setInterval(poll, chat?4000:12000); }); }
  document.getElementById('sp-close').onclick=function(){ post('status',form({ticket_id:cur,status:this.dataset.to}),function(r){ show(r); openT(cur); }); };
  document.getElementById('sp-new').onclick=function(){ cur=0; clearInterval(timer); panes('sp-new-box'); };
  document.getElementById('sp-cat').onchange=function(){ document.getElementById('sp-mod-wrap').style.display=(this.value==='module_purchase'||this.value==='module_request')?'':'none'; };
  document.getElementById('sp-send-new').onclick=function(){ var f=document.getElementById('sp-form'); if(!f.reportValidity()) return; var fd=new FormData(f); this.disabled=true; var b=this; post('create',fd,function(r){ b.disabled=false; show(r); if(r.success){ f.reset(); loadList(); openT(r.id); } }); };
  document.getElementById('sp-chat').onclick=function(){ var fd=form({channel:'chat',category:'technical',subject:'Live chat',message:'Hi, I would like some help.'}); var b=this; b.disabled=true; post('create',fd,function(r){ b.disabled=false; show(r); if(r.success){ loadList(); openT(r.id); } }); };
  document.getElementById('sp-send').onclick=function(){ var f=document.getElementById('sp-reply'); var fd=new FormData(f); fd.append('ticket_id',cur); if(!f.elements.message.value.trim() && !f.elements['files[]'].files.length) return; var b=this; b.disabled=true;
    post('reply',fd,function(r){ b.disabled=false; if(!r.success){ show(r); return; } f.reset(); poll(); }); };
  loadList(); <?php if (tp_get('t')): ?>openT(<?php echo (int)tp_get('t'); ?>);<?php endif; ?>
})();
</script>
<?php endif; ?>
<?php require TIPSTER_ROOT.'/templates/admin/partials/admin_footer.php'; ?>
