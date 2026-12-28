/* The member card: drawn on the member's own device, 1200×630 so it also works as a share picture. */
(function(){
  var box = document.getElementById('ns-card');
  if (!box) return;
  var d = JSON.parse(box.getAttribute('data-card'));
  var W = 1200, H = 630, canvas = box.querySelector('canvas'), c = canvas.getContext('2d');
  canvas.width = W; canvas.height = H;
  var font = function(sel){ var el = document.querySelector(sel); return el ? getComputedStyle(el).fontFamily : 'sans-serif'; };
  var display = font('h1,h2,h3,.tp-card-title'), body = font('body');
  // The same member always gets the same rings.
  var seed = (d.no * 2654435761) >>> 0;
  var rnd = function(){ seed = (Math.imul(seed, 1664525) + 1013904223) >>> 0; return seed / 4294967296; };
  function text(v, x, y, f, color, align){ c.font = f; c.fillStyle = color; c.textAlign = align || 'left'; c.textBaseline = 'alphabetic'; c.fillText(v, x, y); }
  function fit(v, size, width){ for (; size > 34; size -= 2) { c.font = '800 ' + size + 'px ' + display; if (c.measureText(v).width <= width) break; } return '800 ' + size + 'px ' + display; }
  function round(x, y, w, h, r){ c.beginPath(); c.moveTo(x + r, y); c.arcTo(x + w, y, x + w, y + h, r); c.arcTo(x + w, y + h, x, y + h, r); c.arcTo(x, y + h, x, y, r); c.arcTo(x, y, x + w, y, r); c.closePath(); }
  function draw(logo){
    c.fillStyle = '#05070c'; c.fillRect(0, 0, W, H);
    var glow = c.createRadialGradient(1000, 80, 0, 1000, 80, 700);
    glow.addColorStop(0, 'rgba(244,193,93,.16)'); glow.addColorStop(1, 'rgba(244,193,93,0)');
    c.fillStyle = glow; c.fillRect(0, 0, W, H);
    var x = 48, y = 48, w = W - 96, h = H - 96;
    c.save(); round(x, y, w, h, 34);
    var g = c.createLinearGradient(x, y, x + w, y + h);
    g.addColorStop(0, '#182036'); g.addColorStop(1, '#090c14');
    c.fillStyle = g; c.fill(); c.clip();
    var cx = 780 + rnd() * 300, cy = 90 + rnd() * 220, gap = 26 + (d.no % 6) * 4;
    c.lineWidth = 1.5; c.strokeStyle = 'rgba(244,193,93,.13)';
    for (var r = 40; r < 1100; r += gap) { c.beginPath(); c.arc(cx, cy, r, 0, Math.PI * 2); c.stroke(); }
    c.fillStyle = '#d7262b';                                   // the red of the logo
    c.beginPath(); c.moveTo(x + w - 150, y + h); c.lineTo(x + w - 118, y + h); c.lineTo(x + w, y + h - 150); c.lineTo(x + w, y + h - 190); c.closePath(); c.fill();
    c.restore();
    round(x, y, w, h, 34); c.lineWidth = 2.5; c.strokeStyle = 'rgba(244,193,93,.55)'; c.stroke();

    if (logo) { var lh = 118, lw = logo.naturalWidth * lh / logo.naturalHeight; if (lw > 380) { lw = 380; lh = logo.naturalHeight * lw / logo.naturalWidth; } c.drawImage(logo, 92, 92, lw, lh); }
    else text(d.site, 92, 160, '800 54px ' + display, '#f6f8fb');
    text('No. ' + String(d.no).padStart(4, '0'), W - 92, 138, '800 40px ' + display, '#f4c15d', 'right');

    text(d.tier.toUpperCase(), 92, 346, '700 24px ' + body, '#f4c15d');
    text(d.name, 92, 432, fit(d.name, 88, 940), '#f6f8fb');
    c.fillStyle = 'rgba(255,255,255,.14)'; c.fillRect(92, 468, 760, 1.5);
    text('MEMBER SINCE', 92, 508, '700 18px ' + body, '#8793a8');
    text(d.since, 92, 540, '700 26px ' + body, '#f6f8fb');
    text('WEBSITE', 420, 508, '700 18px ' + body, '#8793a8');
    text(d.host, 420, 540, '700 26px ' + body, '#f6f8fb');
    text('18+ · Bet responsibly', 700, 540, '600 20px ' + body, '#8793a8');
  }

  var logo = new Image();
  var ready = new Promise(function(done){ logo.onload = function(){ done(logo); }; logo.onerror = function(){ done(null); }; logo.src = d.logo; });
  var fonts = document.fonts ? Promise.all(['800 80px ' + display, '700 24px ' + body].map(function(f){ return document.fonts.load(f).catch(function(){}); })) : Promise.resolve();
  Promise.all([ready, fonts]).then(function(a){
    draw(a[0]);
    var file = null;
    canvas.toBlob(function(blob){
      if (!blob) return;
      file = new File([blob], 'naval-stakes-card.png', { type: 'image/png' });
      var link = box.querySelector('[data-card-download]'); link.href = URL.createObjectURL(blob); link.hidden = false;
      var share = box.querySelector('[data-card-share]');
      if (navigator.canShare && navigator.canShare({ files: [file] })) { share.hidden = false; share.onclick = function(){ navigator.share({ files: [file] }).catch(function(){}); }; }
      var use = box.querySelector('[data-card-use]');
      if (use) { use.hidden = false; use.onclick = function(){
        var msg = box.querySelector('[role=status]'), body = new FormData();
        body.append('_csrf', TP.csrf); body.append('kind', 'image'); body.append('background', 'dark'); body.append('share_image', file);
        msg.textContent = 'Saving…'; use.disabled = true;
        fetch(use.getAttribute('data-card-use'), { method: 'POST', body: body, credentials: 'same-origin' }).then(function(r){ return r.json(); })
          .then(function(j){ msg.textContent = j.message || ''; if (j.success) location.href = location.pathname + '#share-image', location.reload(); else use.disabled = false; })
          .catch(function(){ msg.textContent = 'Could not save the card.'; use.disabled = false; });
      }; }
    }, 'image/png');
  });

  // A slight tilt under the pointer, as on a card held in the hand.
  var shot = box.querySelector('.ns-card-shot');
  if (!matchMedia('(prefers-reduced-motion: reduce)').matches) {
    shot.addEventListener('pointermove', function(e){
      var r = shot.getBoundingClientRect(), px = (e.clientX - r.left) / r.width, py = (e.clientY - r.top) / r.height;
      shot.style.transform = 'perspective(1100px) rotateY(' + (px - .5) * 8 + 'deg) rotateX(' + (.5 - py) * 7 + 'deg)';
    });
    shot.addEventListener('pointerleave', function(){ shot.style.transform = ''; });
  }
  if (/[?&]welcome=1/.test(location.search)) box.scrollIntoView({ block: 'center' });
})();
