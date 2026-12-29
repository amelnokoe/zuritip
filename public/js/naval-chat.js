/* Naval AI: a button that opens a conversation with the assistant. */
(function () {
  'use strict';
  var cfg = window.navalChat;
  if (!cfg) return;

  function el(tag, cls, text) { var n = document.createElement(tag); if (cls) n.className = cls; if (text) n.textContent = text; return n; }
  function face() { var i = el('img'); i.src = cfg.avatar; i.alt = ''; return i; }
  function link(text, href, cls) { var a = el('a', cls, text); a.href = href; return a; }
  var IDEAS = ['Find today’s best statistical football selections', 'Build an accumulator from today’s fixtures', 'Analyse the biggest match today'];
  var WAITING = ['Checking the team sheets…', 'Reading recent form…', 'Looking at head to head…', 'Weighing it up…'];

  var root = el('div', 'nc');
  var panel = el('section', 'nc-panel'); panel.hidden = true; panel.setAttribute('aria-label', 'Naval AI Assistant');
  var head = el('header', 'nc-head');
  var who = el('div'); who.append(el('strong', '', 'Naval AI'), el('span', '', 'Match assistant'));
  var close = el('button', 'nc-close', '×'); close.type = 'button'; close.setAttribute('aria-label', 'Close chat');
  head.append(face(), who, close);
  var log = el('div', 'nc-log'); log.setAttribute('role', 'log'); log.setAttribute('aria-live', 'polite');
  panel.append(head, log);

  /* Text only, except that addresses become short links named after the page. */
  var PAGES = { '': 'Home', tips: 'Today’s tips', 'vip-tips': 'VIP tips', pricing: 'VIP plans', topup: 'Add money', auth: 'Sign in', 'reset-password': 'Reset password',
    account: 'My account', ai: 'AI picks', contact: 'Contact us', about: 'About', terms: 'Terms', privacy: 'Privacy Policy', 'responsible-gambling': 'Responsible gambling' };
  function label(url) {
    try {
      var u = new URL(url), host = u.hostname.replace(/^www\./, ''), path = u.pathname.replace(/^\/|\/$/g, '');
      if (host === 't.me') return 'Telegram';
      if (host === 'x.com') return 'X';
      return (host === location.hostname.replace(/^www\./, '') && PAGES[path]) || host;
    } catch (e) { return url; }
  }
  function write(m, text) {
    m.textContent = '';
    text.split(/(https?:\/\/[^\s<>()\[\]]*[^\s<>()\[\].,;:!?'"*])/).forEach(function (part, i) {
      if (!(i % 2)) { m.append(part.replace(/\*\*/g, '')); return; }
      var a = link(label(part), part, 'nc-src'); if (a.hostname !== location.hostname) { a.target = '_blank'; a.rel = 'noopener nofollow'; } m.append(a);
    });
  }
  function say(role, text) { var m = el('div', 'nc-msg nc-msg--' + role); write(m, text); log.append(m); log.scrollTop = log.scrollHeight; return m; }

  var input, send, note, busy = false, chat = cfg.chat;
  function left() { if (note && chat) note.textContent = (chat.limit - chat.used) + ' of ' + chat.limit + ' messages left this ' + chat.period + '. Estimates, not promises. 18+'; }

  function ask(question) {
    question = question.trim();
    if (!question || busy) return;
    busy = true; send.disabled = true; input.value = '';
    log.querySelectorAll('.nc-idea, .nc-msg--note').forEach(function (n) { n.remove(); });
    say('user', question);
    var n = Math.floor(Math.random() * WAITING.length), wait = say('assistant', WAITING[n]);
    var turn = setInterval(function () { n = (n + 1) % WAITING.length; wait.textContent = WAITING[n]; }, 2500);
    var data = new FormData(); data.append('_csrf', cfg.csrf); data.append('message', question);
    fetch(cfg.send, { method: 'POST', body: data, credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .catch(function () { return { success: false, message: 'Network error. Try again.' }; })
      .then(function (j) {
        clearInterval(turn); busy = false; send.disabled = false;
        if (j.success) { write(wait, j.reply); chat = j.chat; left(); }
        else { wait.remove(); say('note', j.message || 'No answer came back. Try again.'); input.value = question; }
        log.scrollTop = log.scrollHeight;
      });
  }

  if (!cfg.ready) {
    say('assistant', 'Ahoy! I’m Naval AI. I’m not switched on yet.');
    say('assistant', 'Only you and your team can see this button for now. Add the keys under Admin → Naval AI and turn the AI on.');
  } else if (!cfg.vip) {
    say('assistant', 'Ahoy! I’m Naval AI. I can analyse a match, explain a pick or build an accumulator from today’s fixtures.');
    say('assistant', 'Chatting with me is for VIP members.');
    if (!cfg.signedIn) panel.append(link('Sign in', cfg.signIn, 'nc-cta nc-cta--ghost'));
    panel.append(link('Get VIP', cfg.join, 'nc-cta'), link('See today’s AI picks', cfg.picks, 'nc-cta nc-cta--ghost'), el('p', 'nc-note', 'Estimates, not promises. 18+'));
  } else {
    if (cfg.messages.length) cfg.messages.forEach(function (m) { say(m.role, m.text); });
    else {
      say('assistant', 'Ahoy! Ask me about today’s or upcoming matches.');
      IDEAS.forEach(function (idea) { var b = el('button', 'nc-idea', idea); b.type = 'button'; b.addEventListener('click', function () { ask(idea); }); log.append(b); });
    }
    var form = el('form', 'nc-form');
    input = el('input'); input.type = 'text'; input.maxLength = 500; input.placeholder = 'Ask about a match'; input.setAttribute('aria-label', 'Your question');
    send = el('button', '', '↑'); send.type = 'submit'; send.setAttribute('aria-label', 'Send');
    form.append(input, send);
    form.addEventListener('submit', function (e) { e.preventDefault(); ask(input.value); });
    note = el('p', 'nc-note'); left();
    panel.append(form, note);
  }

  var button = el('button', 'nc-button'); button.type = 'button'; button.setAttribute('aria-label', 'Chat with Naval AI'); button.setAttribute('aria-expanded', 'false'); button.append(face());
  var hint = el('button', 'nc-hint', 'Ahoy! Ask me about a match.'); hint.type = 'button'; hint.hidden = true;
  root.append(panel, hint, button);
  document.body.append(root);

  /* Sit above the phone's bottom bar. */
  function lift() {
    var bar = document.querySelector('.tp-tabbar');
    root.style.bottom = bar && bar.offsetHeight ? 'calc(' + (bar.offsetHeight + 20) + 'px + env(safe-area-inset-bottom, 0px))' : '';
    panel.style.maxHeight = 'calc(100dvh - ' + (bar && bar.offsetHeight ? bar.offsetHeight + 130 : 120) + 'px)';
  }
  lift(); window.addEventListener('resize', lift);

  function open(on) {
    panel.hidden = !on; button.setAttribute('aria-expanded', on ? 'true' : 'false'); hint.hidden = true;
    if (on) { log.scrollTop = log.scrollHeight; if (input) input.focus(); }
  }
  button.addEventListener('click', function () { open(panel.hidden); });
  hint.addEventListener('click', function () { open(true); });
  close.addEventListener('click', function () { open(false); button.focus(); });
  panel.addEventListener('keydown', function (e) { if (e.key === 'Escape') { open(false); button.focus(); } });
  document.addEventListener('click', function (e) { if (e.target.closest('[data-naval-chat]')) { e.preventDefault(); open(true); } });

  /* One hello per visit. */
  try {
    if (!sessionStorage.getItem('navalHello')) setTimeout(function () {
      if (!panel.hidden) return;
      sessionStorage.setItem('navalHello', '1'); hint.hidden = false; button.classList.add('is-waving');
      setTimeout(function () { hint.hidden = true; button.classList.remove('is-waving'); }, 7000);
    }, 3500);
  } catch (e) {}
})();
