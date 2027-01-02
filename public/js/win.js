/* VIP win banner: close button, and one burst of confetti each time it shows */
(function () {
  'use strict';
  var boxes = document.querySelectorAll('.ns-win');
  if (!boxes.length) return;
  // Closing hides it while you move around the site. A reload, a fresh visit or half an hour away brings it back.
  var nav = (performance.getEntriesByType('navigation')[0] || {}).type,
      inside = document.referrer.indexOf(location.origin + '/') === 0, showing = 0;
  Array.prototype.forEach.call(boxes, function (box) {
    var seen = 'ns_win_closed:' + box.dataset.win, closed = null;
    try { closed = JSON.parse(sessionStorage.getItem(seen)); } catch (e) {}
    function keep() { try { sessionStorage.setItem(seen, JSON.stringify({at: Date.now()})); } catch (e) {} }
    box.querySelector('.ns-win-x').addEventListener('click', function () { box.hidden = true; keep(); });
    if (closed && Date.now() - closed.at < 18e5 && nav !== 'reload' && (inside || nav === 'back_forward')) { keep(); box.hidden = true; return; }
    try { sessionStorage.removeItem(seen); } catch (e) {}
    showing++;
  });
  if (!showing) return;
  if (matchMedia('(prefers-reduced-motion: reduce)').matches) return;

  var c = document.createElement('canvas'), g = c.getContext('2d');
  c.className = 'ns-confetti'; c.setAttribute('aria-hidden', 'true');
  c.width = innerWidth; c.height = innerHeight;
  document.body.appendChild(c);
  var colors = ['#f0b429', '#10b981', '#ef4444', '#60a5fa', '#ffffff'], bits = [];
  for (var i = 0; i < 140; i++) bits.push({x: Math.random() * c.width, y: -Math.random() * c.height * 0.6, vx: Math.random() * 3 - 1.5, vy: 2 + Math.random() * 4,
    a: Math.random() * 6.28, s: 5 + Math.random() * 6, color: colors[i % colors.length]});
  var start = performance.now();
  (function frame(now) {
    var t = (now || start) - start;
    g.clearRect(0, 0, c.width, c.height);
    g.globalAlpha = t < 2000 ? 1 : Math.max(0, 1 - (t - 2000) / 800);
    bits.forEach(function (b) {
      b.x += b.vx; b.y += b.vy; b.a += 0.15;
      g.save(); g.translate(b.x, b.y); g.rotate(b.a); g.fillStyle = b.color; g.fillRect(-b.s / 2, -b.s / 4, b.s, b.s / 2); g.restore();
    });
    if (t < 2800) requestAnimationFrame(frame); else c.remove();
  })();
})();
