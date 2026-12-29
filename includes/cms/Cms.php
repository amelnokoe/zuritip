<?php
if (!defined('TIPSTER_ROOT')) exit;

/** Built-in CMS: pages, blog posts, revisions, media. Content is Markdown rendered through TipsterMarkdown (escape-first). */
class TipsterCms {
    const RESERVED = ['tips','vip-tips','pricing','topup','account','auth','admin','api','install','canvas','offline','sw.js','manifest.webmanifest','robots.txt','sitemap.xml',
                      'blog','health-ping','lang','language','m','module-assets','cron','payment','webhook','uploads','public','config','storage','includes','core','templates','installer','modules','vendor','ai','index','index.php','login','logout','register'];
    const MAX_REVISIONS = 15, MAX_IMG = 5000000;

    public static function pfx(): string { return TipsterConfig::get('db_prefix','tp_'); }
    public static function t(string $n): string { return self::pfx().$n; }

    /* ── Reads ───────────────────────────────────────── */
    public static function bySlug(string $slug, string $type = 'page'): ?object {
        return TipsterDB::row("SELECT * FROM `".self::t('cms_pages')."` WHERE slug=? AND type=?", [$slug, $type]);
    }
    public static function byId(int $id): ?object { return TipsterDB::row("SELECT * FROM `".self::t('cms_pages')."` WHERE id=?", [$id]); }
    public static function isLive(object $p): bool { return $p->status === 'published' && (!$p->published_at || strtotime($p->published_at) <= time()); }

    /** Published pages for nav/footer (cached per request). */
    public static function menu(string $where): array {
        static $c = []; if (isset($c[$where])) return $c[$where];
        $col = $where === 'footer' ? 'in_footer' : 'in_nav';
        try { return $c[$where] = TipsterDB::rows("SELECT slug,title FROM `".self::t('cms_pages')."` WHERE type='page' AND status='published' AND {$col}=1 AND (published_at IS NULL OR published_at<=?) ORDER BY sort_order, title", [tp_now()]); }
        catch (\Throwable $e) { return $c[$where] = []; }
    }

    public static function hasPosts(): bool {
        static $h = null; if ($h !== null) return $h;
        try { return $h = (bool)TipsterDB::val("SELECT COUNT(*) FROM `".self::t('cms_pages')."` WHERE type='post' AND status='published' AND (published_at IS NULL OR published_at<=?)", [tp_now()]); } catch (\Throwable $e) { return $h = false; }
    }

    /* ── Public ──────────────────────────────────────── */
    public static function showPage(array $p = []): void {
        $row = self::bySlug((string)($p['slug'] ?? ''), 'page');
        self::render($row, 'page');
    }
    public static function showPost(array $p = []): void { self::render(self::bySlug((string)($p['slug'] ?? ''), 'post'), 'post'); }

    private static function render(?object $row, string $kind): void {
        $isAdmin = TipsterAuth::can('cms');
        if (!$row || (!self::isLive($row) && !$isAdmin)) { TipsterSeo::on404($_SERVER['REQUEST_URI'] ?? ''); http_response_code(404); require TIPSTER_ROOT.'/templates/404/index.php'; return; }
        $draft = !self::isLive($row);
        $html = TipsterMarkdown::render($row->body);
        $tp_page = [
            'title'=>TipsterSeo::compose($row->seo_title ?: $row->title),
            'canonical'=>$row->canonical_url ? (preg_match('#^https?://#', $row->canonical_url) ? $row->canonical_url : tp_url(ltrim($row->canonical_url, '/'))) : null,
            'breadcrumbs'=>array_filter([[ 'Home', tp_url() ], $kind === 'post' ? ['Blog', tp_url('blog')] : null, [$row->title, tp_url(($kind === 'post' ? 'blog/' : '').$row->slug)]]),
            'description'=>$row->seo_description ?: ($row->excerpt ?: TipsterMarkdown::excerpt($row->body)),
            'noindex'=>$draft || $row->noindex, 'image'=>$row->og_image ?: null, 'article'=>$kind === 'post' ? $row : null,
        ];
        if (!$tp_page['image']) unset($tp_page['image']);
        if (!$tp_page['canonical']) unset($tp_page['canonical']);
        require TIPSTER_ROOT.'/templates/cms/'.($kind === 'page' && ($row->slug === 'about' || ($row->slug === 'contact' && $isAdmin)) ? $row->slug : 'page').'.php';
    }

    public static function blogIndex(): void {
        $per = 10; $pg = max(1, (int)tp_get('page', 1));
        $now = tp_now(); $T = self::t('cms_pages');
        $total = (int)TipsterDB::val("SELECT COUNT(*) FROM `{$T}` WHERE type='post' AND status='published' AND (published_at IS NULL OR published_at<=?)", [$now]);
        $posts = TipsterDB::rows("SELECT * FROM `{$T}` WHERE type='post' AND status='published' AND (published_at IS NULL OR published_at<=?) ORDER BY COALESCE(published_at,created_at) DESC LIMIT {$per} OFFSET ".(($pg-1)*$per), [$now]);
        $pages = max(1, (int)ceil($total / $per));
        $tp_page = ['title'=>'Blog — '.TipsterDB::getSetting('site_name','Naval Stakes'),'description'=>'Latest articles and betting insights.'];
        require TIPSTER_ROOT.'/templates/cms/blog.php';
    }

    /** URLs for sitemap.xml */
    public static function sitemapUrls(): array {
        $out = [];
        try {
            foreach (TipsterDB::rows("SELECT slug,type,updated_at FROM `".self::t('cms_pages')."` WHERE status='published' AND noindex=0 AND (published_at IS NULL OR published_at<=?)", [tp_now()]) as $r)
                $out[] = [($r->type === 'post' ? 'blog/' : '').$r->slug, substr((string)$r->updated_at, 0, 10)];
            if ($out && TipsterDB::val("SELECT COUNT(*) FROM `".self::t('cms_pages')."` WHERE type='post' AND status='published'")) $out[] = ['blog', null];
        } catch (\Throwable $e) {}
        return $out;
    }

    /* ── Admin pages ─────────────────────────────────── */
    public static function adminList(): void {
        $type = tp_get('type', 'all'); $T = self::t('cms_pages');
        $items = TipsterDB::rows("SELECT id,type,slug,title,status,noindex,in_nav,in_footer,published_at,updated_at,seo_score FROM `{$T}`".(in_array($type,['page','post'],true) ? " WHERE type=".TipsterDB::pdo()->quote($type) : '')." ORDER BY type, updated_at DESC");
        require TIPSTER_ROOT.'/templates/admin/cms.php';
    }
    public static function adminEdit(): void {
        $id = (int)tp_get('id', 0); $row = $id ? self::byId($id) : null;
        if ($id && !$row) { tp_redirect(tp_url('admin/cms')); }
        $type = $row->type ?? (tp_get('type') === 'post' ? 'post' : 'page');
        $revisions = $row ? TipsterDB::rows("SELECT id,title,created_at FROM `".self::t('cms_revisions')."` WHERE page_id=? ORDER BY id DESC LIMIT ".self::MAX_REVISIONS, [$row->id]) : [];
        require TIPSTER_ROOT.'/templates/admin/cms-edit.php';
    }
    public static function adminMedia(): void {
        $media = TipsterDB::rows("SELECT * FROM `".self::t('cms_media')."` ORDER BY id DESC LIMIT 300");
        require TIPSTER_ROOT.'/templates/admin/media.php';
    }

    /* ── Admin AJAX ──────────────────────────────────── */
    public static function ajax(array $p = []): void {
        TipsterCSRF::verify(); TipsterAuth::requirePerm('cms');
        $a = $p['action'] ?? '';
        switch ($a) {
            case 'save':    tp_json(self::save());
            case 'delete':  tp_json(self::delete((int)tp_post('id')));
            case 'preview': tp_json(['success'=>true,'html'=>TipsterMarkdown::render(mb_substr((string)($_POST['body'] ?? ''), 0, 200000))]);
            case 'restore': tp_json(self::restore((int)tp_post('rev')));
            case 'seo-analyze': tp_json(['success'=>true] + TipsterSeo::analyze(['title'=>tp_post('title'),'slug'=>tp_slugify(tp_post('slug') ?: tp_post('title')),'body'=>(string)($_POST['body'] ?? ''),'seo_title'=>tp_post('seo_title'),'seo_description'=>tp_post('seo_description'),'focus_keyword'=>tp_post('focus_keyword')], (int)tp_post('id')));
            case 'upload':  tp_json(self::upload());
            case 'media-delete': tp_json(self::mediaDelete((int)tp_post('id')));
            case 'media-alt':    TipsterDB::query("UPDATE `".self::t('cms_media')."` SET alt=? WHERE id=?", [mb_substr(tp_post('alt'),0,200),(int)tp_post('id')]); tp_json(['success'=>true,'message'=>'Saved.']);
        }
        tp_json(['success'=>false,'message'=>'Unknown action.'], 404);
    }

    private static function uniqueSlug(string $slug, int $ignoreId, string $type): ?string {
        $slug = tp_slugify($slug); if ($slug === '') return null;
        if ($type === 'page' && in_array($slug, self::RESERVED, true)) return null;
        $dup = TipsterDB::val("SELECT COUNT(*) FROM `".self::t('cms_pages')."` WHERE slug=? AND type=? AND id<>?", [$slug, $type, $ignoreId]);
        return $dup ? null : $slug;
    }

    /** Saves a page from a list of fields, by the same rules as the editor. */
    public static function saveFrom(array $fields): array {
        $keep = $_POST; $_POST = array_map('strval', $fields);
        try { return self::save(); } finally { $_POST = $keep; }
    }

    private static function save(): array {
        $id = (int)tp_post('id'); $T = self::t('cms_pages');
        $type = tp_post('type') === 'post' ? 'post' : 'page';
        $title = trim(tp_post('title')); $body = (string)($_POST['body'] ?? '');
        if ($title === '') return ['success'=>false,'message'=>'Title is required.'];
        if (mb_strlen($title) > 200) return ['success'=>false,'message'=>'Title is too long (200 max).'];
        if (strlen($body) > 400000) return ['success'=>false,'message'=>'Content is too long.'];
        $slugIn = trim(tp_post('slug')) ?: $title;
        $slug = self::uniqueSlug($slugIn, $id, $type);
        if (!$slug) return ['success'=>false,'message'=>'That URL slug is reserved or already used. Choose another.'];
        $status = in_array(tp_post('status'), ['draft','published'], true) ? tp_post('status') : 'draft';
        $pub = trim(tp_post('published_at')); $pubAt = null;
        if ($pub !== '') { $ts = strtotime($pub); if ($ts === false) return ['success'=>false,'message'=>'Invalid publish date.']; $pubAt = date('Y-m-d H:i:s', $ts); }
        if ($status === 'published' && !$pubAt) $pubAt = tp_now();
        $og = trim(tp_post('og_image')); if ($og !== '' && !preg_match('#^(https?://|/)[^\s"\'<>]+$#', $og)) return ['success'=>false,'message'=>'Social image must be a URL or a /path.'];
        $can = trim(tp_post('canonical_url')); if (!TipsterSeo::validCanonical($can)) return ['success'=>false,'message'=>'Canonical URL must be a full http(s) URL or a /path.'];
        $d = ['title'=>$title,'slug'=>$slug,'body'=>$body,'excerpt'=>mb_substr(trim(tp_post('excerpt')),0,300),'status'=>$status,'published_at'=>$pubAt,
              'seo_title'=>mb_substr(trim(tp_post('seo_title')),0,120),'seo_description'=>mb_substr(trim(tp_post('seo_description')),0,300),'og_image'=>$og,
              'focus_keyword'=>mb_substr(trim(tp_post('focus_keyword')),0,120),'canonical_url'=>$can,
              'noindex'=>tp_post('noindex') === '1' ? 1 : 0,'in_nav'=>$type === 'page' && tp_post('in_nav') === '1' ? 1 : 0,'in_footer'=>$type === 'page' && tp_post('in_footer') === '1' ? 1 : 0,
              'sort_order'=>max(0, min(999, (int)tp_post('sort_order'))),'updated_at'=>tp_now()];
        $d['seo_score'] = TipsterSeo::analyze(['title'=>$title,'slug'=>$slug,'body'=>$body,'seo_title'=>$d['seo_title'],'seo_description'=>$d['seo_description'],'focus_keyword'=>$d['focus_keyword']], $id)['score'];
        $u = TipsterAuth::currentUser();
        if ($id && ($old = self::byId($id))) {
            if ($old->slug !== $slug && $old->status === 'published') { $pre = $type === 'post' ? '/blog/' : '/'; TipsterSeo::addRedirect($pre.$old->slug, $pre.$slug, 301); }
            if ($old->title !== $title || $old->body !== $body) {
                TipsterDB::insert(self::t('cms_revisions'), ['page_id'=>$id,'title'=>$old->title,'body'=>$old->body,'user_id'=>$u->id ?? null,'created_at'=>tp_now()]);
                TipsterDB::query("DELETE FROM `".self::t('cms_revisions')."` WHERE page_id=? AND id NOT IN (SELECT id FROM (SELECT id FROM `".self::t('cms_revisions')."` WHERE page_id=? ORDER BY id DESC LIMIT ".self::MAX_REVISIONS.") x)", [$id,$id]);
            }
            TipsterDB::update($T, $d, ['id'=>$id]); TipsterDB::audit('cms.update', "{$type} #{$id} {$slug}");
        } else {
            $d += ['type'=>$type,'author_id'=>$u->id ?? null,'created_at'=>tp_now()];
            $id = TipsterDB::insert($T, $d); TipsterDB::audit('cms.create', "{$type} #{$id} {$slug}");
        }
        return ['success'=>true,'message'=>'Saved.','id'=>$id,'url'=>tp_url(($type === 'post' ? 'blog/' : '').$slug)];
    }

    private static function delete(int $id): array {
        $r = self::byId($id); if (!$r) return ['success'=>false,'message'=>'Not found.'];
        TipsterDB::query("DELETE FROM `".self::t('cms_revisions')."` WHERE page_id=?", [$id]);
        TipsterDB::query("DELETE FROM `".self::t('cms_pages')."` WHERE id=?", [$id]);
        TipsterDB::audit('cms.delete', "{$r->type} #{$id} {$r->slug}");
        return ['success'=>true,'message'=>'Deleted.'];
    }

    private static function restore(int $rev): array {
        $r = TipsterDB::row("SELECT * FROM `".self::t('cms_revisions')."` WHERE id=?", [$rev]); if (!$r) return ['success'=>false,'message'=>'Revision not found.'];
        $cur = self::byId((int)$r->page_id); if (!$cur) return ['success'=>false,'message'=>'Page not found.'];
        TipsterDB::insert(self::t('cms_revisions'), ['page_id'=>$cur->id,'title'=>$cur->title,'body'=>$cur->body,'user_id'=>null,'created_at'=>tp_now()]);
        TipsterDB::update(self::t('cms_pages'), ['title'=>$r->title,'body'=>$r->body,'updated_at'=>tp_now()], ['id'=>$cur->id]);
        TipsterDB::audit('cms.restore', "#{$cur->id} rev {$rev}");
        return ['success'=>true,'message'=>'Revision restored.'];
    }

    /* ── Media ───────────────────────────────────────── */
    public static function uploadDir(): string { return TIPSTER_ROOT.'/uploads/cms'; }
    public static function uploadImage(): array { return self::upload(); }   // reused by Settings → Brand → logo upload
    private static function upload(): array {
        $f = $_FILES['file'] ?? null;
        if (!$f || $f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) return ['success'=>false,'message'=>'Upload failed (check upload_max_filesize in php.ini).'];
        if ($f['size'] > self::MAX_IMG) return ['success'=>false,'message'=>'Image is larger than 5 MB.'];
        $info = @getimagesize($f['tmp_name']);
        $map = [IMAGETYPE_JPEG=>['image/jpeg','jpg'], IMAGETYPE_PNG=>['image/png','png'], IMAGETYPE_GIF=>['image/gif','gif'], IMAGETYPE_WEBP=>['image/webp','webp']];
        if (!$info || !isset($map[$info[2]])) return ['success'=>false,'message'=>'Only real JPG, PNG, GIF or WebP images are allowed.'];
        if ($info[0] * $info[1] > 40000000) return ['success'=>false,'message'=>'Image dimensions are too large.'];
        [$mime, $ext] = $map[$info[2]];
        $dir = self::uploadDir().'/'.date('Y/m');
        if (!is_dir($dir) && !@mkdir($dir, 0755, true)) return ['success'=>false,'message'=>'uploads/ is not writable. Fix folder permissions.'];
        $name = bin2hex(random_bytes(8)).'.'.$ext;
        if (!move_uploaded_file($f['tmp_name'], $dir.'/'.$name)) return ['success'=>false,'message'=>'Could not save the file.'];
        $rel = 'uploads/cms/'.date('Y/m').'/'.$name;
        $orig = mb_substr(preg_replace('/[^\w .\-]/u', '', basename($f['name'])), 0, 120);
        $id = TipsterDB::insert(self::t('cms_media'), ['filename'=>$rel,'orig_name'=>$orig,'mime'=>$mime,'size'=>(int)$f['size'],'width'=>$info[0],'height'=>$info[1],'alt'=>'','created_at'=>tp_now()]);
        TipsterDB::audit('cms.upload', $rel);
        return ['success'=>true,'message'=>'Uploaded.','id'=>$id,'url'=>tp_url($rel),'markdown'=>'!['.pathinfo($orig,PATHINFO_FILENAME).']('.'/'.$rel.')'];
    }
    private static function mediaDelete(int $id): array {
        $m = TipsterDB::row("SELECT * FROM `".self::t('cms_media')."` WHERE id=?", [$id]); if (!$m) return ['success'=>false,'message'=>'Not found.'];
        $path = TIPSTER_ROOT.'/'.$m->filename;
        if (strpos(str_replace('\\','/',realpath(dirname($path)) ?: ''), str_replace('\\','/',realpath(self::uploadDir()) ?: '#')) === 0) @unlink($path);
        TipsterDB::query("DELETE FROM `".self::t('cms_media')."` WHERE id=?", [$id]); TipsterDB::audit('cms.media_delete', $m->filename);
        return ['success'=>true,'message'=>'Deleted.'];
    }
}
