/* Zuri Tip — PWA: service worker registration, update prompt, install button */
(function () {
  'use strict';
  if (!('serviceWorker' in navigator) || !window.TP || !TP.sw) return;
  if (location.protocol !== 'https:' && location.hostname !== 'localhost' && location.hostname !== '127.0.0.1') return;

  function toast(msg, label, cb) {
    var t = document.createElement('div');
    t.className = 'zy-toast'; t.setAttribute('role', 'status');
    t.innerHTML = '<span></span>';
    t.firstChild.textContent = msg;
    if (label) { var b = document.createElement('button'); b.textContent = label; b.onclick = cb; t.appendChild(b); }
    document.body.appendChild(t);
    requestAnimationFrame(function () { t.classList.add('show'); });
    return t;
  }

  var refreshing = false;
  navigator.serviceWorker.addEventListener('controllerchange', function () { if (!refreshing) { refreshing = true; location.reload(); } });

  var scope = (TP.base || '') + '/';
  navigator.serviceWorker.register(TP.sw, { scope: scope }).then(function (reg) {
    function prompt(worker) { toast('A new version is available.', 'Update', function () { worker.postMessage('SKIP_WAITING'); }); }
    if (reg.waiting && navigator.serviceWorker.controller) prompt(reg.waiting);
    reg.addEventListener('updatefound', function () {
      var w = reg.installing;
      if (w) w.addEventListener('statechange', function () { if (w.state === 'installed' && navigator.serviceWorker.controller) prompt(w); });
    });
    setInterval(function () { reg.update().catch(function () {}); }, 3600 * 1000);
  }).catch(function () {});

  // Install prompt
  var deferred;
  window.addEventListener('beforeinstallprompt', function (e) {
    e.preventDefault(); deferred = e;
    if (localStorage.getItem('tp_install_dismissed')) return;
    toast('Install this app for quick access.', 'Install', function () { deferred.prompt(); deferred = null; document.querySelectorAll('.zy-toast').forEach(function (n) { n.remove(); }); });
  });

  // Never leave account data behind on logout
  document.addEventListener('click', function (e) {
    if (e.target.closest && e.target.closest('.tp-logout') && navigator.serviceWorker.controller) navigator.serviceWorker.controller.postMessage('CLEAR');
  });
})();
