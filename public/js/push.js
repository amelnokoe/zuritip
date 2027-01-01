/* VIP browser notifications: the on/off card (templates/partials/push_card.php) */
(function () {
  'use strict';
  var box = document.querySelector('.ns-push');
  if (!box || !window.TP) return;
  var float = box.classList.contains('ns-push-float'), text = box.querySelector('.ns-push-text'),
      on = box.querySelector('.ns-push-on'), off = box.querySelector('.ns-push-off'), later = box.querySelector('.ns-push-later');

  var snoozed = false;
  try { snoozed = Date.now() < Number(localStorage.getItem('ns_push_later') || 0); } catch (e) {}
  if (later) later.addEventListener('click', function () { box.hidden = true; try { localStorage.setItem('ns_push_later', Date.now() + 3 * 864e5); } catch (e) {} });

  function show(message, canOn, canOff) {
    text.textContent = message; on.hidden = !canOn; off.hidden = !canOff;
    box.hidden = float && (snoozed || canOff);
  }
  var ios = /iPhone|iPad|iPod/.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1),
      installed = navigator.standalone === true || matchMedia('(display-mode: standalone)').matches;

  if (ios && !installed) return show('On iPhone or iPad: tap Share, then “Add to Home Screen”. Open Naval Stakes from that icon, log in, and turn notifications on there.', false, false);
  if (!('serviceWorker' in navigator) || !('PushManager' in window) || !('Notification' in window)) {
    if (!float) show('This browser cannot show notifications. Try Chrome, Edge or Firefox.', false, false);
    return;
  }

  function post(sub, turnOff) {
    var fd = new FormData();
    fd.append('endpoint', sub.endpoint); fd.append('off', turnOff ? '1' : '0'); fd.append('_csrf', TP.csrf);
    return fetch(box.dataset.url, {method: 'POST', body: fd}).then(function (r) { return r.json(); }).then(function (r) { if (!r.success) throw new Error(r.message); return r; });
  }
  function key() {
    var s = atob(box.dataset.key.replace(/-/g, '+').replace(/_/g, '/') + '==='.slice((box.dataset.key.length + 3) % 4));
    return Uint8Array.from(s, function (c) { return c.charCodeAt(0); });
  }
  // A waiting update carries the notification code, so let it take over (the page then reloads).
  function activate(reg) { if (reg.waiting) reg.waiting.postMessage('SKIP_WAITING'); }
  var blocked = 'Notifications are blocked for this site. Allow them in your browser’s site settings, then reload.',
      offText = 'Get an alert on this device as soon as a new VIP prediction is posted.',
      onText = 'Notifications are on for this device.';

  function state() {
    if (Notification.permission === 'denied') return show(blocked, false, false);
    navigator.serviceWorker.ready.then(function (reg) {
      return reg.pushManager.getSubscription().then(function (sub) {
        if (!sub || Notification.permission !== 'granted') return show(offText, true, false);
        show(onText, false, true);
        post(sub, false).then(function () { activate(reg); }).catch(function () { show(offText, true, false); });
      });
    });
  }

  on.addEventListener('click', function () {
    on.disabled = true;
    Notification.requestPermission().then(function (p) {
      if (p !== 'granted') { on.disabled = false; return show(p === 'denied' ? blocked : offText, p !== 'denied', false); }
      return navigator.serviceWorker.ready.then(function (reg) {
        return reg.pushManager.getSubscription()
          .then(function (sub) { return sub || reg.pushManager.subscribe({userVisibleOnly: true, applicationServerKey: key()}); })
          .then(function (sub) { return post(sub, false); })
          .then(function () { on.disabled = false; show(onText, false, true); box.hidden = false; setTimeout(function () { if (float) box.hidden = true; activate(reg); }, 1500); });
      });
    }).catch(function () { on.disabled = false; show('Notifications could not be turned on. Please try again.', true, false); });
  });

  off.addEventListener('click', function () {
    navigator.serviceWorker.ready.then(function (reg) { return reg.pushManager.getSubscription(); }).then(function (sub) {
      if (!sub) return show(offText, true, false);
      return post(sub, true).then(function () { return sub.unsubscribe(); }).then(function () { show(offText, true, false); });
    }).catch(function () { show(onText, false, true); });
  });

  state();
})();
