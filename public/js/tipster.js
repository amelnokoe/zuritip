/* Zuri Tip v4 — Frontend JS (Standalone Edition) */
(function () {
'use strict';

const TP = window.TP || {};

/* ── Utils ──────────────────────────────────────────── */
const tpI = (d) => '<svg class="tp-i" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + d + '</svg> ';
const tpTick = '<path d="M20 6 9 17l-5-5"/>', tpCross = '<path d="M18 6 6 18M6 6l12 12"/>';
function msg(sel, type, text) {
    const el = document.querySelector(sel);
    if (!el) return;
    el.className = 'tp-alert ' + type;
    el.innerHTML = tpI(type === 'success' ? tpTick : tpCross) + text;
    el.style.display = 'flex';
    if (type === 'success') setTimeout(() => el.style.display = 'none', 5000);
}

function loading(btn, on) {
    if (on) {
        btn.dataset.orig = btn.innerHTML;
        btn.disabled = true;
        btn.innerHTML = '<span class="tp-spin"></span> Please wait…';
    } else {
        btn.disabled = false;
        btn.innerHTML = btn.dataset.orig || btn.innerHTML;
    }
}

function post(url, data, callback) {
    data['_csrf'] = TP.csrf || '';
    const fd = new FormData();
    Object.keys(data).forEach(k => fd.append(k, data[k]));
    fetch(url, { method: 'POST', body: fd })
        .then(r => r.json())
        .then(callback)
        .catch(() => callback({ success: false, message: 'Network error.' }));
}

function counter(el, target, suffix, dur) {
    if (!el || !target) return;
    let cur = 0, steps = 60, inc = target / steps, iv = (dur || 1600) / steps;
    const t = setInterval(() => {
        cur += inc;
        if (cur >= target) { cur = target; clearInterval(t); }
        el.textContent = Math.floor(cur) + (suffix || '');
    }, iv);
}

/* ── AUTH TABS (login / sign-up links) ──────────────── */
function authTab(name) {
    const panel = document.getElementById('tp-panel-' + name); if (!panel) return;
    document.querySelectorAll('.tp-auth-panel').forEach(p => p.style.display = 'none');
    panel.style.display = 'block'; panel.style.animation = 'fadeIn .25s ease';
    const first = panel.querySelector('input:not([type=hidden])'); if (first && window.innerWidth > 700) first.focus({ preventScroll: true });
}
document.querySelectorAll('[data-auth-tab]').forEach(a => a.addEventListener('click', e => {
    e.preventDefault(); authTab(a.dataset.authTab);
    const q = new URLSearchParams(location.search); q.set('tab', a.dataset.authTab); q.delete('err'); history.replaceState(null, '', '?' + q.toString());
}));
const urlTab = new URLSearchParams(location.search).get('tab');
if (urlTab === 'register') authTab('register');
/* ── REGISTER ───────────────────────────────────────── */
const regForm = document.getElementById('tp-reg-form');
if (regForm) regForm.addEventListener('submit', e => {
    e.preventDefault();
    const btn = document.getElementById('tp-reg-btn');
    loading(btn, true);
    document.getElementById('tp-reg-msg').style.display = 'none';
    post(TP.apiBase + '/auth/register', {
        username: document.getElementById('reg-user').value.trim(),
        email:    document.getElementById('reg-email').value,
        phone:    document.getElementById('reg-phone')?.value.trim() || '',
        sms_optin: document.getElementById('reg-sms')?.checked ? '1' : '0',
        password: document.getElementById('reg-pass').value,
    }, r => {
        loading(btn, false);
        if (r.success) {
            msg('#tp-reg-msg', 'success', r.message);
            setTimeout(() => location.href = r.redirect, 1100);
        } else {
            msg('#tp-reg-msg', 'error', r.message);
        }
    });
});

/* ── LOGIN ──────────────────────────────────────────── */
const loginForm = document.getElementById('tp-login-form');
if (loginForm) loginForm.addEventListener('submit', e => {
    e.preventDefault();
    const btn = document.getElementById('tp-login-btn');
    loading(btn, true);
    document.getElementById('tp-login-msg').style.display = 'none';
    post(TP.apiBase + '/auth/login', {
        login:    document.getElementById('login-user').value,
        password: document.getElementById('login-pass').value,
        remember: document.getElementById('login-rem')?.checked ? 1 : 0,
        next:     new URLSearchParams(location.search).get('next') || '',
    }, r => {
        loading(btn, false);
        if (r.success && r.need_2fa) { show2fa(); return; }
        if (r.success && r.need_pin) { showLoginPin(); return; }
        if (r.success) {
            msg('#tp-login-msg', 'success', r.message);
            setTimeout(() => location.href = r.redirect, 700);
        } else {
            msg('#tp-login-msg', 'error', r.message);
        }
    });
});
/* two-factor second step: swap the form for a code box */
function show2fa() {
    const f = document.getElementById('tp-login-form'); if (!f) return;
    f.querySelectorAll('.tp-field, .tp-toggle, .tp-forgot, .pa-field, .pa-check').forEach(n => n.style.display = 'none');
    const box = document.createElement('div'); box.className = 'pa-field';
    box.innerHTML = '<label for="login-code">Authentication code</label><input class="pa-input" id="login-code" inputmode="numeric" autocomplete="one-time-code" maxlength="11" placeholder="123456 or a recovery code" style="letter-spacing:3px;text-align:center"><p style="font-size:12px;color:var(--white4);margin-top:8px">Open your authenticator app, or use one of your recovery codes.</p>';
    f.insertBefore(box, f.firstChild); const inp = box.querySelector('input'); inp.focus();
    const nf = f.cloneNode(true); f.parentNode.replaceChild(nf, f);
    nf.addEventListener('submit', e => {
        e.preventDefault(); const btn = document.getElementById('tp-login-btn'); loading(btn, true);
        post(TP.apiBase + '/auth/2fa', { code: document.getElementById('login-code').value }, r => {
            loading(btn, false);
            if (r.success && r.need_pin) { showLoginPin(); return; }
            if (r.success) { msg('#tp-login-msg', 'success', r.message); setTimeout(() => location.href = r.redirect, 600); }
            else if (r.restart) { location.reload(); }
            else msg('#tp-login-msg', 'error', r.message);
        });
    });
    document.getElementById('login-code').focus();
}

function showLoginPin() {
    const f = document.getElementById('tp-login-form'); if (!f) return;
    f.innerHTML = '<div class="pa-field"><label for="login-pin">Security PIN</label><input class="pa-input" id="login-pin" type="password" inputmode="numeric" autocomplete="one-time-code" maxlength="6" placeholder="Enter your 4–6 digit PIN" style="letter-spacing:5px;text-align:center" required><p style="font-size:12px;color:var(--white4);margin-top:8px">Your password has been verified. Enter your Security PIN to finish signing in.</p></div><button type="submit" class="pa-btn" id="tp-login-btn">Verify Security PIN</button><div id="tp-login-msg" class="tp-alert" style="display:none"></div>';
    f.addEventListener('submit', function(e) {
        e.preventDefault(); const btn=document.getElementById('tp-login-btn'); loading(btn,true);
        post(TP.apiBase + '/auth/pin', {mode:'login',pin:document.getElementById('login-pin').value}, r => {
            loading(btn,false);
            if(r.success){msg('#tp-login-msg','success',r.message);setTimeout(()=>location.href=r.redirect,600);}
            else if(r.restart){location.reload();}
            else msg('#tp-login-msg','error',r.message);
        });
    }, {once:true});
    document.getElementById('login-pin').focus();
}
if (new URLSearchParams(location.search).get('need2fa') === '1') show2fa();
if (new URLSearchParams(location.search).get('needpin') === '1') showLoginPin();   // came back from Google with 2FA still to do

/* ── LOGOUT ─────────────────────────────────────────── */
document.querySelectorAll('.tp-logout').forEach(el => {
    el.addEventListener('click', e => {
        e.preventDefault();
        post(TP.apiBase + '/auth/logout', {}, r => {
            location.href = r.redirect || TP.authUrl;
        });
    });
});

/* ── PASSWORD TOGGLE ────────────────────────────────── */
document.querySelectorAll('.tp-pass-toggle').forEach(btn => {
    btn.addEventListener('click', () => {
        const inp = btn.closest('.tp-pass-row').querySelector('input');
        inp.type = inp.type === 'password' ? 'text' : 'password';
        btn.setAttribute('aria-pressed', inp.type !== 'password');
    });
});

/* ── PASSWORD STRENGTH ──────────────────────────────── */
const regPass = document.getElementById('reg-pass');
if (regPass) regPass.addEventListener('input', function () {
    const v = this.value, bar = document.querySelector('.tp-pass-fill');
    if (!bar) return;
    let s = 0;
    if (v.length >= 6) s++; if (v.length >= 10) s++;
    if (/[A-Z]/.test(v)) s++; if (/[0-9]/.test(v)) s++; if (/[^A-Za-z0-9]/.test(v)) s++;
    const pcts = ['0%','20%','40%','60%','80%','100%'];
    const clrs = ['','#ef4444','#fb923c','#f59e0b','#10b981','#f5a623'];
    const lbls = ['','Weak','Fair','Good','Strong','Excellent'];
    bar.style.width      = pcts[s];
    bar.style.background = clrs[s];
    const lbl = document.getElementById('pass-str-lbl');
    if (lbl) { lbl.textContent = lbls[s]; lbl.style.color = clrs[s]; }
});

function showWalletPinModal(onSubmit) {
    const old=document.getElementById('tp-pin-authorize-modal'); if(old) old.remove();
    const wrap=document.createElement('div'); wrap.id='tp-pin-authorize-modal';
    wrap.innerHTML='<div class="tp-pin-backdrop" style="position:fixed;inset:0;background:rgba(0,0,0,.78);z-index:9998"></div><div role="dialog" aria-modal="true" aria-labelledby="tp-pin-modal-title" style="position:fixed;z-index:9999;left:50%;top:50%;transform:translate(-50%,-50%);width:min(92vw,390px);padding:26px;border:1px solid var(--goldline);border-radius:16px;background:var(--ink2);box-shadow:0 24px 80px rgba(0,0,0,.55);color:var(--white)"><div style="font-size:30px;margin-bottom:10px">'+tpI('<rect x="4" y="10" width="16" height="11" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3"/>')+'</div><h3 id="tp-pin-modal-title" style="margin:0 0 8px;color:var(--gold)">Authorize wallet purchase</h3><p style="font-size:13px;color:var(--white4);margin:0 0 18px">Enter your Security PIN to confirm this VIP subscription.</p><form id="tp-pin-modal-form"><input id="tp-pin-modal-input" type="password" inputmode="numeric" autocomplete="one-time-code" maxlength="6" minlength="4" pattern="[0-9]{4,6}" required placeholder="4–6 digit PIN" style="box-sizing:border-box;width:100%;padding:13px;border:1px solid var(--goldline);border-radius:9px;background:var(--ink);color:var(--white);font-size:20px;letter-spacing:7px;text-align:center"><div id="tp-pin-modal-error" style="min-height:20px;margin-top:8px;color:#ff9a8b;font-size:12px"></div><div style="display:flex;gap:10px;margin-top:12px"><button type="button" id="tp-pin-modal-cancel" class="tp-btn" style="flex:1;background:transparent;border:1px solid var(--goldline);color:var(--white4)">Cancel</button><button type="submit" class="tp-btn tp-btn-gold" style="flex:1">Verify PIN</button></div></form></div>';
    document.body.appendChild(wrap);
    const form=wrap.querySelector('#tp-pin-modal-form'),input=wrap.querySelector('#tp-pin-modal-input'),error=wrap.querySelector('#tp-pin-modal-error');
    const close=()=>wrap.remove();
    wrap.querySelector('#tp-pin-modal-cancel').addEventListener('click',close);
    wrap.querySelector('.tp-pin-backdrop').addEventListener('click',close);
    form.addEventListener('submit',e=>{e.preventDefault();const pin=input.value;const submit=form.querySelector('button[type=submit]');submit.disabled=true;submit.textContent='Verifying…';error.textContent='';onSubmit(pin);close();});
    input.focus();
}
/* ── SUBSCRIBE ──────────────────────────────────────── */
document.querySelectorAll('.tp-subscribe').forEach(btn => {
    btn.addEventListener('click', () => {
        if (!TP.isLogged) { location.href = TP.authUrl + '?tab=login'; return; }
        const pid = btn.dataset.plan, price = btn.dataset.price, name = btn.dataset.name;
        if (!confirm(`Subscribe to ${name}?\n\nCost: ${TP.symbol}${price} from wallet.`)) return;
        loading(btn, true);
        const msgEl = document.getElementById('tp-price-msg');
        if (msgEl) msgEl.style.display = 'none';
        post(TP.apiBase + '/subscribe', { plan_id: pid }, r => {
            loading(btn, false);
            if (r.success) {
                if (pid === 'banger') { location.reload(); return; }
                if (msgEl) msg('#tp-price-msg', 'success', r.message);
                btn.innerHTML = tpI(tpTick) + 'Active';
                btn.classList.add('active');
                btn.disabled = true;
            } else if (r.need_pin) {
                showWalletPinModal(pin => {
                    post(TP.apiBase + '/auth/pin', {mode:'action',scope:'wallet_purchase',pin}, v => {
                        if (!v.success) { if (msgEl) msg('#tp-price-msg','error',v.message); return; }
                        loading(btn,true);
                        post(TP.apiBase + '/subscribe', {plan_id:pid}, done => {
                            loading(btn,false);
                            if (done.success && pid === 'banger') location.reload();
                            else if (done.success) { if (msgEl) msg('#tp-price-msg','success',done.message); btn.innerHTML=tpI(tpTick)+'Active'; btn.classList.add('active'); btn.disabled=true; }
                            else { if (msgEl) msg('#tp-price-msg','error',done.message); if(done.need_topup)setTimeout(()=>location.href=TP.topupUrl,2000); }
                        });
                    });
                });
            } else {
                if (msgEl) msg('#tp-price-msg', 'error', r.message);
                if (r.need_topup) setTimeout(() => location.href = TP.topupUrl, 2000);
            }
        });
    });
});

/* ── PAYMENT METHOD TABS ────────────────────────────── */
document.querySelectorAll('.tp-pm-tab').forEach(tab => {
    tab.addEventListener('click', () => {
        document.querySelectorAll('.tp-pm-tab').forEach(t => t.classList.remove('active'));
        tab.classList.add('active');
        document.querySelectorAll('.tp-pm-body').forEach(b => b.classList.remove('show'));
        const body = document.getElementById('tpm-' + tab.dataset.method);
        if (body) body.classList.add('show');
        const hiddenMethod = document.getElementById('tp-topup-method');
        if (hiddenMethod) hiddenMethod.value = tab.dataset.method;
        const submitWrap = document.getElementById('tp-submit-wrap');
        if (submitWrap) submitWrap.style.display = 'block';
        const go = document.getElementById('tp-topup-btn');
        if (go) go.textContent = go.dataset[tab.dataset.method] || go.dataset.manual;
    });
});

/* ── TOPUP FORM ─────────────────────────────────────── */
const topupForm = document.getElementById('tp-topup-form');
if (topupForm) topupForm.addEventListener('submit', e => {
    e.preventDefault();
    const method = document.getElementById('tp-topup-method')?.value;
    if (!method) { msg('#tp-topup-msg', 'error', 'Please select a payment method.'); return; }
    const body   = document.getElementById('tpm-' + method);
    const amount = body?.querySelector('.tp-amt-input')?.value;
    const ref    = body?.querySelector('.tp-ref-input')?.value;
    if (!amount || parseFloat(amount) < 1) { msg('#tp-topup-msg', 'error', 'Please enter a valid amount.'); return; }
    if (method !== 'paystack' && method !== 'flutterwave' && (!ref || !ref.trim())) {
        msg('#tp-topup-msg', 'error', 'Please enter your transaction reference.'); return;
    }
    const btn = document.getElementById('tp-topup-btn');
    loading(btn, true);
    post(TP.apiBase + '/topup', { method, amount, reference: ref || '' }, r => {
        loading(btn, false);
        if (r.success && r.url) { msg('#tp-topup-msg', 'success', r.message); window.location.href = r.url; return; }
        if (r.success) {
            msg('#tp-topup-msg', 'success', r.message);
            if (body) {
                const ai = body.querySelector('.tp-amt-input');
                const ri = body.querySelector('.tp-ref-input');
                if (ai) ai.value = '';
                if (ri) ri.value = '';
            }
        } else {
            msg('#tp-topup-msg', 'error', r.message);
        }
    });
});

/* ── COPY ───────────────────────────────────────────── */
document.querySelectorAll('.tp-copy').forEach(btn => {
    btn.addEventListener('click', () => {
        const text = btn.dataset.copy;
        navigator.clipboard?.writeText(text).catch(() => {});
        const orig = btn.textContent;
        btn.innerHTML = tpI(tpTick) + 'Copied';
        setTimeout(() => btn.textContent = orig, 2000);
    });
});

/* ── LOCK CTA ───────────────────────────────────────── */
document.querySelectorAll('.lock-cta').forEach(btn => {
    btn.addEventListener('click', () => {
        location.href = TP.authUrl + '?tab=login&next=' + encodeURIComponent(location.href);
    });
});

/* ── STAT COUNTERS ──────────────────────────────────── */
setTimeout(() => {
    counter(document.getElementById('tp-cnt-wr'),  parseInt(TP.winRate) || 78, '%');
    counter(document.getElementById('tp-cnt-sk'),  parseInt(TP.streak) || 7, '');
    const te = document.getElementById('tp-cnt-tips');
    if (te) counter(te, parseInt(te.dataset.count || 0), '');
}, 500);

/* ── MOBILE NAV TOGGLE ──────────────────────────────── */
const mobileToggle = document.getElementById('tp-mobile-menu');
const mobileNav    = document.getElementById('tp-mobile-nav');
if (mobileToggle && mobileNav) {
    mobileToggle.addEventListener('click', () => {
        mobileNav.classList.toggle('open');
    });
}

/* ── FLASH auto-hide ────────────────────────────────── */
const flash = document.querySelector('.tp-flash-auto');
if (flash) setTimeout(() => flash.style.opacity = '0', 4000);

})();

/* ── Mobile drawer ─────────────────────────────────── */
(function(){
  var b=document.querySelector('[data-tp-menu]'), d=document.querySelector('.tp-drawer');
  if(!b||!d) return;
  var x=d.querySelector('.tp-drawer-x');
  function isOpen(){return document.body.classList.contains('tp-nav-open');}
  function set(o){
    if(o===isOpen()) return;
    document.body.classList.toggle('tp-nav-open',o);b.setAttribute('aria-expanded',o?'true':'false');
    var to=o?x:b; if(to) setTimeout(function(){to.focus({preventScroll:true});},o?60:0);
  }
  b.addEventListener('click',function(){set(!isOpen());});
  document.querySelectorAll('[data-tp-menu-close]').forEach(function(el){el.addEventListener('click',function(){set(false);});});
  document.addEventListener('keydown',function(e){if(e.key==='Escape')set(false);});
  window.addEventListener('resize',function(){if(window.innerWidth>860)set(false);});
})();

/* Copy share link */
document.addEventListener('click', function (e) {
  var b = e.target.closest ? e.target.closest('[data-copy-link]') : null; if (!b) return;
  var url = b.getAttribute('data-copy-link');
  var done = function () { if (b.dataset.busy) return; var t = b.innerHTML; b.dataset.busy = '1'; b.textContent = 'Copied'; setTimeout(function () { b.innerHTML = t; delete b.dataset.busy; }, 1600); };
  if (navigator.clipboard && window.isSecureContext) navigator.clipboard.writeText(url).then(done, function () { window.prompt('Copy this link', url); });
  else window.prompt('Copy this link', url);
});

/* ── Icons for add-on pages ──────────────────────────
   Add-on files are signed and cannot be edited, so the emojis they draw are
   swapped for site icons here. Emoji reactions in chats are left as members type them. */
(function(){
  var ref = document.querySelector('use[href*="sprite.svg"]');
  if (!ref) return;
  var sprite = ref.getAttribute('href').split('#')[0];
  var icons = {'📊':'bar-chart-3','📈':'trending-up','🔐':'lock','🎉':'trophy','✓':'check','📎':'file-text','📄':'file-text','👋':''};
  var places = '.q-icon,.tc-ds-ico,.ztlw-mark,.ztlw-step-check,.ztlw-alldone,#ztl-pin-page>div:first-child>div:first-child,.tc-file,.tc-chat-empty';
  var found = /📊|📈|🔐|🎉|✓|📎|📄|👋|✦/;
  function swap(el){
    var walk = document.createTreeWalker(el, NodeFilter.SHOW_TEXT), nodes = [], n;
    while ((n = walk.nextNode())) if (found.test(n.nodeValue)) nodes.push(n);
    nodes.forEach(function(node){
      var sym = node.nodeValue.match(found)[0];
      var name = sym === '✦' ? (el.closest('.tc-dashboard-shortcut') ? 'users' : 'rocket') : icons[sym];
      var frag = document.createDocumentFragment();
      if (name) {
        var svg = document.createElementNS('http://www.w3.org/2000/svg','svg'), use = document.createElementNS('http://www.w3.org/2000/svg','use');
        svg.setAttribute('class','tp-i'); svg.setAttribute('aria-hidden','true');
        var size = el.matches('.q-icon,#ztl-pin-page>div:first-child>div:first-child') ? 24 : 16;
        svg.setAttribute('width',size); svg.setAttribute('height',size);
        use.setAttribute('href', sprite + '#' + name); svg.appendChild(use); frag.appendChild(svg);
      }
      frag.appendChild(document.createTextNode(node.nodeValue.replace(sym,'').replace(/^\s+/, ' ')));
      node.parentNode.replaceChild(frag, node);
    });
  }
  function run(){ document.querySelectorAll(places).forEach(swap); }
  run();
  var due = false;
  new MutationObserver(function(){ if (!due) { due = true; requestAnimationFrame(function(){ due = false; run(); }); } })
    .observe(document.body, {childList:true, subtree:true, characterData:true});
})();

/* ── Tap to copy: codes, numbers, keys ─────────────── */
document.addEventListener('click', function (e) {
  var el = e.target.closest ? e.target.closest('[data-tap-copy]') : null; if (!el) return;
  e.preventDefault();
  var text = el.getAttribute('data-tap-copy') || el.textContent.trim();
  var done = function () { el.classList.add('copied'); clearTimeout(el._t); el._t = setTimeout(function () { el.classList.remove('copied'); }, 1600); };
  if (navigator.clipboard && window.isSecureContext) navigator.clipboard.writeText(text).then(done, function () { window.prompt('Copy this', text); });
  else window.prompt('Copy this', text);
});
/* A short page keeps its footer at the bottom of the screen. */
(function () {
  var f = document.querySelector('.tp-footer'); if (!f) return;
  var settle = function () {
    f.style.marginTop = '';
    var gap = window.innerHeight - (f.getBoundingClientRect().bottom + window.scrollY) - parseFloat(getComputedStyle(document.body).paddingBottom);
    if (gap > 1) f.style.marginTop = (parseFloat(getComputedStyle(f).marginTop) + gap) + 'px';
  };
  /* Phones fire resize when the address bar slides during a scroll, so only a width change counts. */
  var width = window.innerWidth;
  window.addEventListener('load', settle); window.addEventListener('resize', function () { if (window.innerWidth !== width) { width = window.innerWidth; settle(); } }); settle();
})();
/* The language menu closes on a click elsewhere or Escape. */
['click','keydown'].forEach(function (type) {
  document.addEventListener(type, function (e) {
    if (type === 'keydown' && e.key !== 'Escape') return;
    document.querySelectorAll('details.tp-lang[open]').forEach(function (d) { if (type === 'keydown' || !d.contains(e.target)) d.open = false; });
  });
});
