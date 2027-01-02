<?php
if (!defined('TIPSTER_ROOT')) exit;

/** PWA plumbing (manifest + service worker) and basic SEO endpoints (robots.txt, sitemap.xml). */
class TipsterPwa {
    public static function manifest(): void {
        $name  = TipsterDB::getSetting('site_name','Naval Stakes');
        $short = TipsterDB::getSetting('pwa_short_name','') ?: mb_substr($name, 0, 12);
        $theme = TipsterDB::getSetting('pwa_theme_color','#07080d');
        $scope = (TIPSTER_BASE ?: '').'/';
        header('Content-Type: application/manifest+json; charset=utf-8');
        header('Cache-Control: no-cache');
        echo json_encode([
            'name'=>$name,'short_name'=>$short,'description'=>TipsterDB::getSetting('site_tagline','Daily betting tips and VIP predictions.'),
            'id'=>$scope,'start_url'=>$scope,'scope'=>$scope,'display'=>'standalone','display_override'=>['standalone','minimal-ui'],'orientation'=>'any','dir'=>TipsterI18n::dir(),'categories'=>['sports','news'],
            'background_color'=>'#07080d','theme_color'=>$theme,'lang'=>TipsterI18n::code(),
            'icons'=>[
                ['src'=>tp_url('public/img/icon-192.png'),'sizes'=>'192x192','type'=>'image/png','purpose'=>'any'],
                ['src'=>tp_url('public/img/icon-512.png'),'sizes'=>'512x512','type'=>'image/png','purpose'=>'any'],
                ['src'=>tp_url('public/img/icon-maskable-512.png'),'sizes'=>'512x512','type'=>'image/png','purpose'=>'maskable'],
            ],
            'shortcuts'=>[
                ['name'=>'Free Tips','url'=>$scope.'tips'],
                ['name'=>'VIP Tips','url'=>$scope.'vip-tips'],
                ['name'=>'Pricing','url'=>$scope.'pricing'],
            ],
        ], JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);
        exit;
    }

    /**
     * Service worker. PRIVACY RULES (do not relax):
     *  - HTML pages, /api, /admin, /account, /topup, /vip-tips, /canvas, /auth, payments are NEVER cached.
     *  - Only versioned static assets (css/js/fonts/icons/images) are cached.
     *  - Offline navigations get the generic offline page only.
     */
    public static function serviceWorker(): void {
        $base = TIPSTER_BASE ?: '';
        $ver  = TIPSTER_VER.'-'.substr(md5(TipsterDB::getSetting('app_version','').TIPSTER_VER),0,6);
        header('Content-Type: application/javascript; charset=utf-8');
        header('Cache-Control: no-cache, no-store, must-revalidate');
        header('Service-Worker-Allowed: '.$base.'/');
        $precache = array_map('tp_url', ['offline','public/css/fonts.css','public/css/tipster.css','public/css/glass.css','public/icons/sprite.svg','public/img/icon-192.png',
            'public/fonts/inter-latin-400-normal.woff2','public/fonts/manrope-latin-800-normal.woff2']);
        echo 'const VERSION='.json_encode($ver).';const BASE='.json_encode($base).";\n";
        echo 'const PRECACHE='.json_encode($precache,JSON_UNESCAPED_SLASHES).";\n";
        // Pushes arrive empty: the worker asks for the words, and falls back to these.
        echo 'const ALERT='.json_encode(['title'=>TipsterDB::getSetting('site_name','Naval Stakes'), 'body'=>'There is VIP news. Tap to see it.',
            'icon'=>tp_url('public/img/icon-192.png'), 'url'=>tp_url('vip-tips'), 'tag'=>'vip', 'latest'=>tp_url('api/push/latest')], JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE).";\n";
        echo <<<'JS'
const STATIC = 'tp-static-' + VERSION;
const PRIVATE = /\/(api|admin|account|topup|vip-tips|canvas|auth|install|payment|webhook|cron)(\/|$|\?)/;
self.addEventListener('install', e => {
  e.waitUntil(caches.open(STATIC).then(c => Promise.all(PRECACHE.map(u => c.add(new Request(u, {cache:'reload'})).catch(()=>{})))));
});
self.addEventListener('activate', e => {
  e.waitUntil(caches.keys().then(keys => Promise.all(keys.filter(k => k.startsWith('tp-') && k !== STATIC).map(k => caches.delete(k)))).then(() => self.clients.claim()));
});
self.addEventListener('message', e => {
  if (e.data === 'SKIP_WAITING') self.skipWaiting();
  if (e.data === 'CLEAR') caches.keys().then(keys => keys.forEach(k => caches.delete(k)));
});
self.addEventListener('push', e => {
  e.waitUntil(fetch(ALERT.latest, {cache: 'no-store'}).then(r => r.json()).catch(() => ({})).then(said => {
    const m = Object.assign({}, ALERT, said);
    return self.registration.showNotification(m.title, {body: m.body, icon: ALERT.icon, badge: ALERT.icon, tag: m.tag, renotify: true, data: {url: m.url}});
  }));
});
self.addEventListener('notificationclick', e => {
  e.notification.close();
  const url = (e.notification.data && e.notification.data.url) || ALERT.url;
  e.waitUntil(self.clients.matchAll({type: 'window', includeUncontrolled: true}).then(list => {
    const open = list.find(c => c.url === url);
    return open ? open.focus() : self.clients.openWindow(url);
  }));
});
self.addEventListener('fetch', e => {
  const req = e.request, url = new URL(req.url);
  if (req.method !== 'GET' || url.origin !== location.origin) return;
  const path = url.pathname.slice(BASE.length);
  if (PRIVATE.test(path)) return;                    // never touch private routes: straight to network
  if (req.mode === 'navigate') {                     // pages: network only, generic offline fallback
    e.respondWith(fetch(req).catch(() => caches.match(BASE + '/offline').then(r => r || new Response('Offline', {status:503}))));
    return;
  }
  if (/^\/public\//.test(path) || /\.(css|js|woff2|svg|png|jpg|jpeg|webp|ico)$/.test(path)) {   // static: stale-while-revalidate
    e.respondWith(caches.open(STATIC).then(async c => {
      const hit = await c.match(req);
      const net = fetch(req).then(r => { if (r.ok) c.put(req, r.clone()); return r; }).catch(() => hit);
      return hit || net;
    }));
  }
});
JS;
        exit;
    }

    public static function robots(): void {
        header('Content-Type: text/plain; charset=utf-8');
        $extra = trim(TipsterDB::getSetting('seo_robots_extra',''));
        if (TipsterDB::getSetting('seo_noindex','0') === '1') { echo "User-agent: *\nDisallow: /\n"; exit; }
        $b = TIPSTER_BASE;
        echo "User-agent: *\n";
        foreach (['admin','canvas','api','install','account','topup','vip-tips','naval-banger','auth','payment','webhook','cron','offline'] as $d) echo "Disallow: {$b}/{$d}\n";
        echo "Allow: {$b}/public/\n";
        if ($extra !== '') echo $extra."\n";
        echo "\nSitemap: ".tp_url('sitemap.xml')."\n";
        exit;
    }

    public static function sitemap(): void {
        header('Content-Type: application/xml; charset=utf-8');
        $urls = [['',1.0,'daily'],['tips',0.9,'hourly'],['pricing',0.6,'monthly']];
        echo '<?xml version="1.0" encoding="UTF-8"?>'."\n".'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";
        foreach ($urls as [$u,$pr,$freq]) {
            echo '<url><loc>'.htmlspecialchars(tp_url($u)).'</loc><changefreq>'.$freq.'</changefreq><priority>'.$pr.'</priority></url>'."\n";
        }
        foreach (TipsterCms::sitemapUrls() as [$u,$lm]) echo '<url><loc>'.htmlspecialchars(tp_url($u)).'</loc>'.($lm ? '<lastmod>'.$lm.'</lastmod>' : '').'<changefreq>weekly</changefreq><priority>0.5</priority></url>'."\n";
        echo '</urlset>';
        exit;
    }
}
