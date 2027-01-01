/* VIP win banner: close button, and one burst of confetti per page load */
(function () {
  'use strict';
  var box = document.querySelector('.ns-win');
  if (!box) return;
  var seen = 'ns_win_closed';
  try { if (sessionStorage.getItem(seen) === box.dataset.win) { box.hidden = true; return; } } catch (e) {}
  box.querySelector('.ns-win-x').addEventListener('click', function () { box.hidden = true; try { sessionStorage.setItem(seen, box.dataset.win); } catch (e) {} });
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
