/* Admin conveniences: tabs for long pages, search + "show more" for long tables, sidebar position. */
(function () {
  var content = document.querySelector('.adm-content');
  var side = document.querySelector('.adm-sidebar');
  var store = { get: function (k) { try { return sessionStorage.getItem(k); } catch (e) { return null; } }, set: function (k, v) { try { sessionStorage.setItem(k, v); } catch (e) {} } };
  if (side) {
    var at = store.get('adm-side'); if (at !== null) side.scrollTop = +at;
    else { var on = side.querySelector('a.active'); if (on) on.scrollIntoView({ block: 'nearest' }); }
    side.addEventListener('scroll', function () { store.set('adm-side', side.scrollTop); }, { passive: true });
  }
  if (!content) return;

  /* ── Add-on pages: they are signed and cannot be edited, so they are arranged from here ── */
  if (/\/admin\/module\//.test(location.pathname)) {
    content.classList.add('adm-module');
    var walk = document.createTreeWalker(content, NodeFilter.SHOW_TEXT), node;
    while ((node = walk.nextNode())) if (node.nodeValue.indexOf('Zuri Tip') > -1) node.nodeValue = node.nodeValue.replace(/Zuri Tip/g, 'Naval Stakes');
    var cards = [].filter.call(content.children, function (e) { return e.matches('.adm-card') && e.querySelector('h2,h3'); });
    var short = { 'Post straight from ChatGPT': 'Connect ChatGPT', 'Free: use ChatGPT': 'Paste a reply', 'Automatic (needs a paid OpenAI key)': 'From a photo', 'Check, then post': 'Check and post' };
    if (cards.length >= 3) cards.forEach(function (c) { var h = c.querySelector('h2,h3').textContent.trim(); c.dataset.panel = short[h] || h; });
    var preview = content.querySelector(':scope > .adm-card .zsc-preview');
    if (preview) {
      var side2 = preview.closest('.adm-content > .adm-card'), form = content.querySelector(':scope > form.adm-card');
      if (form && side2 !== form) { var split = document.createElement('div'); split.className = 'adm-split'; content.insertBefore(split, form); split.appendChild(form); split.appendChild(side2); side2.classList.add('adm-sticky'); }
    }
    content.querySelectorAll('input[readonly]').forEach(function (i) { if (/^https:/.test(i.value)) { var b = document.createElement('button'); b.type = 'button'; b.className = 'adm-btn adm-btn-ghost adm-btn-sm'; b.setAttribute('data-tap-copy', i.value); b.textContent = 'Copy'; b.style.marginTop = '8px'; i.parentNode.insertBefore(b, i.nextSibling); } });
  }

  /* ── Tabs: any [data-panel="Name"] (or "A|B") inside the page, or inside a [data-tabs] box ── */
  var groups = [];
  content.querySelectorAll('[data-panel]').forEach(function (el) {
    var box = el.closest('[data-tabs]') || content;
    var g = groups.filter(function (x) { return x.box === box; })[0];
    if (!g) groups.push(g = { box: box, panels: [], names: [] });
    g.panels.push(el);
    el.dataset.panel.split('|').forEach(function (n) { if (g.names.indexOf(n) < 0) g.names.push(n); });
  });
  groups.forEach(function (g, i) {
    if (g.names.length < 2) return;
    var key = 'adm-tab:' + location.pathname + location.search + ':' + i;
    var bar = document.createElement('div'); bar.className = 'adm-tabbar'; bar.setAttribute('role', 'tablist');
    var show = function (name) {
      if (g.names.indexOf(name) < 0) name = g.names[0];
      g.panels.forEach(function (p) { p.hidden = p.dataset.panel.split('|').indexOf(name) < 0; });
      [].forEach.call(bar.children, function (b) { var is = b.textContent === name; b.classList.toggle('active', is); b.setAttribute('aria-selected', is ? 'true' : 'false'); });
      store.set(key, name);
    };
    g.names.forEach(function (n) {
      var b = document.createElement('button'); b.type = 'button'; b.setAttribute('role', 'tab'); b.textContent = n;
      b.addEventListener('click', function () { show(n); b.scrollIntoView({ block: 'nearest', inline: 'nearest' }); });
      bar.appendChild(b);
    });
    var first = g.panels[0]; while (first.parentNode !== g.box) first = first.parentNode;
    g.box.insertBefore(bar, first);
    // A backing only while the bar is stuck under the header, so content does not show through it.
    var stuck = function () { bar.classList.toggle('stuck', window.scrollY > 0 && getComputedStyle(bar).position === 'sticky' && bar.getBoundingClientRect().top <= 57); };
    window.addEventListener('scroll', stuck, { passive: true }); stuck();
    var wanted = decodeURIComponent((location.hash.match(/tab=([^&]+)/) || [])[1] || '');
    // Picks waiting to be checked come first.
    show(wanted || (g.names.indexOf('Check and post') > -1 ? 'Check and post' : store.get(key)) || g.names[0]);
    // A required field on a closed tab must not fail silently.
    g.box.addEventListener('invalid', function (e) {
      var p = e.target.closest('[data-panel]'); if (p && p.hidden) show(p.dataset.panel.split('|')[0]);
    }, true);
  });

  /* ── Save rows that ride the bottom of the screen: glass only while they are riding ── */
  var bars = content.querySelectorAll('.adm-savebar');
  var ride = function () { bars.forEach(function (b) { var r = b.getBoundingClientRect(); b.classList.toggle('stuck', r.height > 0 && r.bottom >= window.innerHeight - 1 && b.parentNode.getBoundingClientRect().bottom - r.bottom > 24); }); };
  window.addEventListener('scroll', ride, { passive: true }); window.addEventListener('resize', ride); content.addEventListener('click', function () { setTimeout(ride, 0); }); ride();

  /* ── Long tables: find a row, and show them a page at a time ── */
  var PAGE = 20;
  content.querySelectorAll('.adm-table').forEach(function (table) {
    var rows = table.tBodies[0] ? [].slice.call(table.tBodies[0].rows) : [];
    if (rows.length <= PAGE) return;
    var host = table.closest('.adm-table-wrap') || table, shown = PAGE;
    var find = document.createElement('input'); find.type = 'search'; find.className = 'adm-input adm-find'; find.placeholder = 'Search ' + rows.length + ' rows…'; find.setAttribute('aria-label', 'Search this list');
    var more = document.createElement('button'); more.type = 'button'; more.className = 'adm-btn adm-btn-ghost adm-more';
    var draw = function () {
      var q = find.value.trim().toLowerCase(), n = 0;
      rows.forEach(function (r) { var hit = !q || r.textContent.toLowerCase().indexOf(q) > -1; if (hit) n++; r.hidden = !hit || n > shown; });
      more.hidden = n <= shown; more.textContent = 'Show more (' + (n - shown) + ' left)';
    };
    host.parentNode.insertBefore(find, host); host.parentNode.insertBefore(more, host.nextSibling);
    find.addEventListener('input', function () { shown = PAGE; draw(); });
    more.addEventListener('click', function () { shown += PAGE; draw(); });
    draw();
  });
})();
