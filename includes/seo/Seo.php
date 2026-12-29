<?php
if (!defined('TIPSTER_ROOT')) exit;

/**
 * Advanced SEO (native — Zuri Tip is not WordPress, so the Rank Math plugin itself cannot run here).
 * Covers: title templates, canonical override, Organization + Breadcrumb schema, per-page focus-keyword analysis,
 * redirects (301/302/307/410), 404 monitor, auto-redirect on slug change, and Rank Math-style CSV import/export.
 */
class TipsterSeo {
    const CODES = [301,302,307,410];
    const BLOCKED = ['/admin','/api','/installer','/install','/auth','/health-ping','/cron','/payment','/webhook','/language','/account','/topup','/canvas','/public','/uploads','/modules','/storage','/config'];
    public static function t(string $n): string { return TipsterConfig::get('db_prefix','tp_').$n; }
    private static function s(string $k, string $d = ''): string { return TipsterDB::getSetting($k, $d); }

    /* ── Titles / schema ───────────────────────────────── */
    public static function compose(string $title): string {
        $tpl = self::s('seo_title_template', '%title% %sep% %site%');
        return trim(str_replace(['%title%','%sep%','%site%'], [$title, self::s('seo_title_sep','—'), self::s('site_name','Naval Stakes')], $tpl));
    }
    public static function orgJsonLd(): ?array {
        $name = self::s('seo_org_name', '') ?: self::s('site_name', ''); if ($name === '') return null;
        $o = ['@context'=>'https://schema.org','@type'=>'Organization','name'=>$name,'url'=>tp_url()];
        $logo = self::s('seo_org_logo', '') ?: self::s('logo_url', ''); if ($logo !== '') $o['logo'] = preg_match('#^https?://#', $logo) ? $logo : tp_url(ltrim($logo, '/'));
        $same = array_values(array_filter(array_map('trim', preg_split('/\R+/', self::s('seo_social', ''))), fn($u)=>preg_match('#^https://[^\s"<>]+$#', $u)));
        if ($same) $o['sameAs'] = $same;
        return $o;
    }
    public static function breadcrumbJsonLd(array $crumbs): array {
        $i = 0; $items = [];
        foreach ($crumbs as [$n, $u]) $items[] = ['@type'=>'ListItem','position'=>++$i,'name'=>$n,'item'=>$u];
        return ['@context'=>'https://schema.org','@type'=>'BreadcrumbList','itemListElement'=>$items];
    }
    public static function validCanonical(string $u): bool { return $u === '' || (bool)preg_match('#^(https?://|/)[^\s"\'<>]+$#', $u); }

    /* ── Redirects ─────────────────────────────────────── */
    public static function normPath(string $p): string {
        $p = (string)(parse_url(trim($p), PHP_URL_PATH) ?? ''); $p = rawurldecode($p);
        if (TIPSTER_BASE !== '' && strpos($p, TIPSTER_BASE.'/') === 0) $p = substr($p, strlen(TIPSTER_BASE));
        $p = '/'.trim($p, '/'); return mb_strtolower(mb_substr($p, 0, 255));
    }
    public static function validateRedirect(string $from, string $to, int $code, int $ignoreId = 0): ?string {
        $from = self::normPath($from);
        if ($from === '/' || $from === '') return 'The source path cannot be the home page.';
        foreach (self::BLOCKED as $b) if ($from === $b || strpos($from, $b.'/') === 0) return 'Paths under '.$b.' cannot be redirected (it could lock you out).';
        if (!in_array($code, self::CODES, true)) return 'Redirect type must be 301, 302, 307 or 410.';
        if ($code !== 410) {
            if (!preg_match('#^(https?://|/)[^\s"\'<>]+$#', $to)) return 'Destination must be a full http(s) URL or a /path.';
            if (preg_match('#^https?://#', $to) && !preg_match('#^https?://[^/]+#i', $to)) return 'Invalid destination URL.';
            $toPath = preg_match('#^https?://([^/]+)#i', $to, $m) ? (strcasecmp($m[1], TIPSTER_HOST) === 0 ? self::normPath($to) : null) : self::normPath($to);
            if ($toPath !== null) {
                if ($toPath === $from) return 'Source and destination are the same.';
                $seen = [$from]; $cur = $toPath;                                   // loop detection through existing redirects
                for ($i = 0; $i < 10 && $cur !== null; $i++) {
                    if (in_array($cur, $seen, true)) return 'This would create a redirect loop.';
                    $seen[] = $cur; $r = TipsterDB::row("SELECT to_url FROM `".self::t('seo_redirects')."` WHERE from_path=? AND code<>410 AND id<>?", [$cur, $ignoreId]);
                    if (!$r) break; $cur = preg_match('#^https?://([^/]+)#i', $r->to_url, $m2) ? (strcasecmp($m2[1], TIPSTER_HOST) === 0 ? self::normPath($r->to_url) : null) : self::normPath($r->to_url);
                }
            }
        }
        return null;
    }
    public static function addRedirect(string $from, string $to, int $code = 301): array {
        $from = self::normPath($from); $to = trim($to); if ($code === 410) $to = '';
        if ($e = self::validateRedirect($from, $to, $code)) return ['success'=>false,'message'=>$e];
        if (TipsterDB::val("SELECT COUNT(*) FROM `".self::t('seo_redirects')."` WHERE from_path=?", [$from])) return ['success'=>false,'message'=>'A redirect from that path already exists.'];
        if (TipsterDB::val("SELECT COUNT(*) FROM `".self::t('seo_redirects')."`") >= 5000) return ['success'=>false,'message'=>'Redirect limit (5000) reached.'];
        TipsterDB::insert(self::t('seo_redirects'), ['from_path'=>$from,'to_url'=>$to,'code'=>$code,'hits'=>0,'created_at'=>tp_now()]);
        TipsterDB::query("DELETE FROM `".self::t('seo_404')."` WHERE path=?", [$from]);
        return ['success'=>true,'message'=>'Redirect saved.'];
    }
    /** Called when a request would 404. Redirects (and exits) on a match, otherwise records the miss. */
    public static function on404(string $uri): void {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET' || !TipsterDB::getSetting('db_version', 0)) return;
        try {
            $p = self::normPath($uri); $T = self::t('seo_redirects');
            $r = TipsterDB::row("SELECT * FROM `{$T}` WHERE from_path=?", [$p]);
            if ($r) {
                TipsterDB::query("UPDATE `{$T}` SET hits=hits+1 WHERE id=?", [$r->id]);
                if ((int)$r->code === 410) { http_response_code(410); header('Content-Type: text/html; charset=utf-8'); echo '<!doctype html><meta charset="utf-8"><meta name="robots" content="noindex"><title>Gone</title><h1>410 — This page has been removed.</h1>'; exit; }
                $to = preg_match('#^https?://#', $r->to_url) ? $r->to_url : tp_url(ltrim($r->to_url, '/'));
                header('Location: '.$to, true, (int)$r->code); exit;
            }
            if (strlen($p) > 255 || preg_match('/[\x00-\x1f]/', $p) || preg_match('#\.(png|jpe?g|gif|webp|svg|ico|css|js|map|woff2?)$#', $p)) return;
            $T4 = self::t('seo_404'); $ref = mb_substr((string)($_SERVER['HTTP_REFERER'] ?? ''), 0, 255);
            TipsterDB::query("INSERT INTO `{$T4}` (path,hits,referrer,first_seen,last_seen) VALUES (?,1,?,?,?) ON DUPLICATE KEY UPDATE hits=hits+1,last_seen=VALUES(last_seen),referrer=IF(VALUES(referrer)<>'',VALUES(referrer),referrer)", [$p,$ref,tp_now(),tp_now()]);
            if (random_int(1, 40) === 1 && (int)TipsterDB::val("SELECT COUNT(*) FROM `{$T4}`") > 1000) TipsterDB::query("DELETE FROM `{$T4}` ORDER BY last_seen ASC LIMIT 200");
        } catch (\Throwable $e) {}
    }

    /* ── Content analysis ──────────────────────────────── */
    private static function words(string $s): int { return count(preg_split('/[^\p{L}\p{N}\']+/u', $s, -1, PREG_SPLIT_NO_EMPTY)); }
    private static function has(string $hay, string $kw): bool { return $kw !== '' && mb_stripos($hay, $kw) !== false; }
    public static function analyze(array $f, int $ignoreId = 0): array {
        $kw = mb_strtolower(trim((string)($f['focus_keyword'] ?? ''))); $title = trim((string)($f['seo_title'] ?? '')) ?: trim((string)($f['title'] ?? ''));
        $desc = trim((string)($f['seo_description'] ?? '')); $slug = (string)($f['slug'] ?? ''); $body = (string)($f['body'] ?? '');
        $html = TipsterMarkdown::render(mb_substr($body, 0, 200000)); $text = trim(html_entity_decode(strip_tags(preg_replace('#</(p|h[1-6]|li|div)>#', ' ', $html)), ENT_QUOTES, 'UTF-8'));
        $wc = self::words($text); $checks = []; $earned = 0; $total = 0;
        $add = function(string $st, int $w, string $label, string $detail) use (&$checks, &$earned, &$total) { $total += $w; $earned += $st === 'ok' ? $w : ($st === 'warn' ? $w / 2 : 0); $checks[] = ['status'=>$st,'label'=>$label,'detail'=>$detail]; };
        $kwSlug = tp_slugify($kw);
        if ($kw === '') $add('bad', 10, 'Focus keyword', 'Set a focus keyword — the phrase you want this page to rank for.');
        else {
            $add('ok', 10, 'Focus keyword', '“'.$kw.'”');
            $add(self::has($title, $kw) ? 'ok' : 'bad', 8, 'Keyword in SEO title', self::has($title, $kw) ? 'Found.' : 'Add the keyword to the SEO title (ideally near the start).');
            $add(self::has($desc, $kw) ? 'ok' : 'bad', 8, 'Keyword in meta description', self::has($desc, $kw) ? 'Found.' : 'Mention the keyword in the meta description.');
            $add($kwSlug !== '' && strpos($slug, $kwSlug) !== false ? 'ok' : 'warn', 6, 'Keyword in URL', $kwSlug !== '' && strpos($slug, $kwSlug) !== false ? 'Found.' : 'Consider using the keyword in the URL slug.');
            $first = mb_substr($text, 0, max(200, (int)(mb_strlen($text) * 0.1)));
            $add(self::has($first, $kw) ? 'ok' : 'bad', 8, 'Keyword in the introduction', self::has($first, $kw) ? 'Found.' : 'Use the keyword in the first paragraph.');
            preg_match_all('#<h[2-6][^>]*>(.*?)</h[2-6]>#is', $html, $hm); $inH = false; foreach ($hm[1] as $h) if (self::has(strip_tags($h), $kw)) $inH = true;
            $add($inH ? 'ok' : 'warn', 6, 'Keyword in a subheading', $inH ? 'Found.' : 'Use the keyword in at least one H2/H3 subheading.');
            $occ = $wc ? mb_substr_count(mb_strtolower($text), $kw) : 0; $den = $wc ? round($occ * max(1, self::words($kw)) / $wc * 100, 2) : 0;
            $add($den >= 0.5 && $den <= 2.5 ? 'ok' : ($occ ? 'warn' : 'bad'), 6, 'Keyword density', $occ.' use(s), '.$den.'% — aim for 0.5–2.5%.');
            $dup = TipsterDB::val("SELECT COUNT(*) FROM `".TipsterCms::t('cms_pages')."` WHERE LOWER(focus_keyword)=? AND id<>?", [$kw, $ignoreId]);
            $add($dup ? 'warn' : 'ok', 4, 'Keyword used once', $dup ? 'Another page uses the same focus keyword — they will compete in search.' : 'Unique.');
        }
        $add($wc >= 600 ? 'ok' : ($wc >= 300 ? 'warn' : 'bad'), 10, 'Content length', $wc.' words — 600+ recommended.');
        $tl = mb_strlen($title); $add($tl >= 30 && $tl <= 60 ? 'ok' : ($tl ? 'warn' : 'bad'), 6, 'SEO title length', $tl.' characters — aim for 30–60.');
        $dl = mb_strlen($desc); $add($dl >= 120 && $dl <= 160 ? 'ok' : ($dl ? 'warn' : 'bad'), 6, 'Meta description length', $dl.' characters — aim for 120–160.');
        preg_match_all('#<a\s[^>]*href="([^"]*)"#i', $html, $am); $int = 0; $ext = 0; foreach ($am[1] as $h) { if (preg_match('#^https?://#i', $h) && stripos($h, TIPSTER_HOST) === false) $ext++; else $int++; }
        $add($int ? 'ok' : 'warn', 5, 'Internal links', $int ? $int.' found.' : 'Link to at least one other page on your site.');
        $add($ext ? 'ok' : 'warn', 3, 'External links', $ext ? $ext.' found.' : 'Consider linking to a trusted external source.');
        preg_match_all('#<img\b[^>]*>#i', $html, $im); $noAlt = 0; foreach ($im[0] as $t) if (!preg_match('#\balt="[^"]+"#i', $t)) $noAlt++;
        $add(!$im[0] ? 'warn' : ($noAlt ? 'bad' : 'ok'), 4, 'Images', !$im[0] ? 'No images — consider adding one.' : ($noAlt ? $noAlt.' image(s) without alt text.' : count($im[0]).' image(s) with alt text.'));
        $add(preg_match('#<h[2-6]#i', $html) ? 'ok' : 'warn', 4, 'Subheadings', preg_match('#<h[2-6]#i', $html) ? 'Content is structured with subheadings.' : 'Break long text up with H2/H3 subheadings.');
        $score = $total ? (int)round($earned / $total * 100) : 0;
        return ['score'=>$score,'grade'=>$score >= 80 ? 'good' : ($score >= 50 ? 'ok' : 'bad'),'checks'=>$checks,'words'=>$wc];
    }

    /* ── CSV helpers (Rank Math-style) ─────────────────── */
    private static function cell(string $v): string { return preg_match('/^[=+\-@\t\r]/', $v) ? "'".$v : $v; }
    private static function readCsv(string $tmp): array {
        if (filesize($tmp) > 1048576) return [null, 'File is larger than 1 MB.'];
        $fh = fopen($tmp, 'rb'); $head = fgetcsv($fh); if (!$head) return [null, 'Empty file.'];
        $head[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string)$head[0]); $h = array_map(fn($c)=>strtolower(trim((string)$c)), $head); $rows = [];
        while (($r = fgetcsv($fh)) !== false && count($rows) < 2000) { if ($r === [null]) continue; $row = []; foreach ($h as $i => $k) $row[$k] = trim((string)($r[$i] ?? '')); $rows[] = $row; }
        fclose($fh); return [$rows, null];
    }
    private static function pick(array $row, array $names): string { foreach ($names as $n) if (isset($row[$n]) && $row[$n] !== '') return $row[$n]; return ''; }

    public static function importRedirects(string $tmp): array {
        [$rows, $err] = self::readCsv($tmp); if ($err) return ['success'=>false,'message'=>$err];
        $ok = 0; $skip = 0; $why = [];
        foreach ($rows as $r) {
            $from = self::pick($r, ['source','sources','from','url_to_redirect_from','old','old_url']); $to = self::pick($r, ['destination','to','url_to_redirect_to','target','new','new_url']);
            $code = (int)(self::pick($r, ['type','code','header_code','redirect_type','status_code']) ?: 301); $cmp = strtolower(self::pick($r, ['matching','comparison','match']));
            if ($cmp !== '' && !in_array($cmp, ['exact','exact match','equals'], true)) { $skip++; $why['pattern rules (regex/contains/starts-with) are not supported'] = 1; continue; }
            if (stripos($from, 'a:') === 0) { $skip++; continue; }
            $res = self::addRedirect($from, $to, $code); if ($res['success']) $ok++; else { $skip++; $why[$res['message']] = 1; }
        }
        TipsterDB::audit('seo.import_redirects', "{$ok} ok, {$skip} skipped");
        return ['success'=>true,'message'=>"Imported {$ok} redirect(s); skipped {$skip}.".($why ? ' Reasons: '.implode('; ', array_keys($why)) : '')];
    }
    public static function importPages(string $tmp): array {
        [$rows, $err] = self::readCsv($tmp); if ($err) return ['success'=>false,'message'=>$err];
        $T = TipsterCms::t('cms_pages'); $ok = 0; $miss = 0; $site = self::s('site_name', '');
        foreach ($rows as $r) {
            $slug = self::pick($r, ['slug','url','permalink','page','post_name']); if ($slug === '') { $miss++; continue; }
            $slug = tp_slugify(basename(rtrim((string)(parse_url($slug, PHP_URL_PATH) ?? $slug), '/')));
            $page = TipsterDB::row("SELECT * FROM `{$T}` WHERE slug=? ORDER BY type='page' DESC LIMIT 1", [$slug]); if (!$page) { $miss++; continue; }
            $title = self::pick($r, ['seo_title','rank_math_title','meta_title','title']); $desc = self::pick($r, ['seo_description','rank_math_description','meta_description','description']);
            $conv = fn($s) => trim(preg_replace('/\s{2,}/', ' ', preg_replace('/%[a-z_]+%/i', '', str_ireplace(['%title%','%sitename%','%sitetitle%','%sep%'], [$page->title, $site, $site, '-'], $s))));
            $upd = [];
            if ($title !== '') $upd['seo_title'] = mb_substr($conv($title), 0, 120);
            if ($desc !== '') $upd['seo_description'] = mb_substr($conv($desc), 0, 300);
            $kw = self::pick($r, ['focus_keyword','focus_keywords','rank_math_focus_keyword','keyword']); if ($kw !== '') $upd['focus_keyword'] = mb_substr(trim(explode(',', $kw)[0]), 0, 120);
            $can = self::pick($r, ['canonical','canonical_url','rank_math_canonical_url']); if ($can !== '' && self::validCanonical($can)) $upd['canonical_url'] = mb_substr($can, 0, 500);
            $og = self::pick($r, ['og_image','facebook_image','rank_math_facebook_image']); if ($og !== '' && preg_match('#^(https?://|/)[^\s"\'<>]+$#', $og)) $upd['og_image'] = mb_substr($og, 0, 500);
            $rb = strtolower(self::pick($r, ['robots','rank_math_robots'])); if ($rb !== '') $upd['noindex'] = strpos($rb, 'noindex') !== false ? 1 : 0;
            if (!$upd) { $miss++; continue; }
            $upd['updated_at'] = tp_now(); TipsterDB::update($T, $upd, ['id'=>$page->id]);
            $a = self::analyze(['title'=>$page->title,'slug'=>$page->slug,'body'=>$page->body] + $upd + (array)$page, (int)$page->id); TipsterDB::update($T, ['seo_score'=>$a['score']], ['id'=>$page->id]); $ok++;
        }
        TipsterDB::audit('seo.import_pages', "{$ok} updated, {$miss} unmatched");
        return ['success'=>true,'message'=>"Updated SEO fields on {$ok} page(s); {$miss} row(s) skipped (no matching page or nothing to import)."];
    }
    public static function export(string $what): void {
        TipsterAuth::requirePerm('seo');
        header('Content-Type: text/csv; charset=utf-8'); header('Content-Disposition: attachment; filename="tipster-seo-'.($what === 'redirects' ? 'redirects' : 'pages').'.csv"'); header('X-Content-Type-Options: nosniff');
        $o = fopen('php://output', 'w');
        if ($what === 'redirects') { fputcsv($o, ['source','destination','type','hits']); foreach (TipsterDB::rows("SELECT * FROM `".self::t('seo_redirects')."` ORDER BY id") as $r) fputcsv($o, [self::cell($r->from_path), self::cell((string)$r->to_url), $r->code, $r->hits]); }
        else { fputcsv($o, ['slug','type','title','seo_title','seo_description','focus_keyword','canonical_url','og_image','noindex','seo_score']); foreach (TipsterDB::rows("SELECT * FROM `".TipsterCms::t('cms_pages')."` ORDER BY id") as $r) fputcsv($o, [$r->slug,$r->type,self::cell((string)$r->title),self::cell((string)$r->seo_title),self::cell((string)$r->seo_description),self::cell((string)$r->focus_keyword),self::cell((string)$r->canonical_url),self::cell((string)$r->og_image),$r->noindex,$r->seo_score]); }
        fclose($o); exit;
    }

    /* ── Admin ─────────────────────────────────────────── */
    public static function adminPage(): void {
        TipsterAuth::requirePerm('seo');
        $keys = ['seo_title_template','seo_title_sep','seo_org_name','seo_org_logo','seo_social','seo_twitter','bing_verification','gsc_verification','seo_title','seo_description','seo_og_image','seo_robots_extra','seo_noindex'];
        $cfg = []; foreach ($keys as $k) $cfg[$k] = self::s($k, $k === 'seo_title_template' ? '%title% %sep% %site%' : ($k === 'seo_title_sep' ? '—' : ''));
        $redirects = TipsterDB::rows("SELECT * FROM `".self::t('seo_redirects')."` ORDER BY id DESC LIMIT 500");
        $log404 = TipsterDB::rows("SELECT * FROM `".self::t('seo_404')."` ORDER BY hits DESC, last_seen DESC LIMIT 100");
        $scores = TipsterDB::rows("SELECT id,type,slug,title,status,noindex,focus_keyword,seo_score FROM `".TipsterCms::t('cms_pages')."` ORDER BY (seo_score IS NULL), seo_score ASC LIMIT 100");
        require TIPSTER_ROOT.'/templates/admin/seo.php';
    }
    public static function ajax(array $p = []): void {
        TipsterCSRF::verify(); TipsterAuth::requirePerm('seo'); $a = $p['action'] ?? '';
        $R = self::t('seo_redirects'); $F = self::t('seo_404');
        switch ($a) {
            case 'save':
                $title = mb_substr(tp_post('seo_title_template'), 0, 200); if ($title === '' || strpos($title, '%title%') === false) tp_json(['success'=>false,'message'=>'The title template must contain %title%.']);
                foreach (['seo_title_sep','seo_org_name','seo_org_logo','seo_twitter','bing_verification','gsc_verification','seo_title','seo_description','seo_og_image','seo_robots_extra'] as $k) if (array_key_exists($k, $_POST)) TipsterDB::setSetting($k, mb_substr(trim((string)$_POST[$k]), 0, 1000));
                TipsterDB::setSetting('seo_title_template', $title);
                $tw = ltrim(trim(tp_post('seo_twitter')), '@'); if ($tw !== '' && !preg_match('/^\w{1,15}$/', $tw)) tp_json(['success'=>false,'message'=>'Twitter/X handle looks invalid.']); TipsterDB::setSetting('seo_twitter', $tw);
                $soc = array_filter(array_map('trim', preg_split('/\R+/', tp_post('seo_social')))); foreach ($soc as $u) if (!preg_match('#^https://[^\s"<>]+$#', $u)) tp_json(['success'=>false,'message'=>'Social profile URLs must start with https://']);
                TipsterDB::setSetting('seo_social', implode("\n", array_slice($soc, 0, 10)));
                TipsterDB::setSetting('seo_noindex', tp_post('seo_noindex') === '1' ? '1' : '0'); TipsterDB::audit('seo.settings'); tp_json(['success'=>true,'message'=>'SEO settings saved.']);
            case 'redirect-add': $r = self::addRedirect(tp_post('from'), tp_post('to'), (int)tp_post('code', '301')); if ($r['success']) TipsterDB::audit('seo.redirect_add', tp_post('from')); tp_json($r);
            case 'redirect-delete': TipsterDB::query("DELETE FROM `{$R}` WHERE id=?", [(int)tp_post('id')]); tp_json(['success'=>true,'message'=>'Deleted.']);
            case '404-delete': TipsterDB::query("DELETE FROM `{$F}` WHERE id=?", [(int)tp_post('id')]); tp_json(['success'=>true,'message'=>'Removed.']);
            case '404-clear': TipsterDB::query("DELETE FROM `{$F}`"); tp_json(['success'=>true,'message'=>'404 log cleared.']);
            case 'import-redirects': case 'import-pages':
                $f = $_FILES['csv'] ?? null; if (!$f || $f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) tp_json(['success'=>false,'message'=>'Choose a CSV file.']);
                tp_json($a === 'import-redirects' ? self::importRedirects($f['tmp_name']) : self::importPages($f['tmp_name']));
        }
        tp_json(['success'=>false,'message'=>'Unknown action.'], 404);
    }
}
