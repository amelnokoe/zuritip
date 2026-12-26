<?php
if (!defined('TIPSTER_ROOT')) exit;

/**
 * Per-tipster social sharing: each tipster uploads a logo or a photo, and links to their tips / profile carry it
 * as the Open Graph image (what Facebook, WhatsApp, X, Telegram ... show in the preview).
 * Every upload is redrawn to a clean 1200x630 JPEG, so nothing from the original file is ever served.
 */
class TipsterShare {
    const W = 1200, H = 630, MAX_BYTES = 4194304, MAX_PIXELS = 24000000;
    const DIR = 'uploads/share';

    private static function users(): string { return '`'.TipsterConfig::get('db_prefix','tp_').'users`'; }

    /** Only people who can post tips have a share image and a public profile. */
    public static function eligible(?object $u): bool { return $u !== null && ($u->status ?? 'active') === 'active' && TipsterRoles::can($u->role ?? '', 'tips'); }

    public static function poster(int $id): ?object {
        if ($id < 1) return null;
        $u = TipsterDB::row("SELECT id,name,role,status,share_image FROM ".self::users()." WHERE id=?", [$id]);
        return ($u && self::eligible($u)) ? $u : null;
    }

    public static function profileUrl(int $userId): string { return tp_url('tipster/'.$userId); }
    public static function tipUrl(int $tipId): string { return tp_url('tip/'.$tipId); }

    /** The tipster's own share image, or null when they have not uploaded one. */
    public static function imageUrl(?object $u): ?string {
        $f = (string)($u->share_image ?? '');
        if (!preg_match('/^[a-f0-9]{24}\.jpg$/', $f) || !is_file(TIPSTER_ROOT.'/'.self::DIR.'/'.$f)) return null;
        return tp_url(self::DIR.'/'.$f);
    }

    /** Header settings for a page shared on behalf of $u (falls back to the site's own social image). */
    public static function meta(?object $u): array {
        $own = self::imageUrl($u);
        if ($own) return ['image' => $own, 'image_w' => self::W, 'image_h' => self::H];
        return [];
    }

    public static function save(int $userId, array $file, string $kind, string $background = 'dark'): array {
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file((string)($file['tmp_name'] ?? ''))) return ['success'=>false,'message'=>'Choose an image to upload (4 MB at most).'];
        return self::process($userId, (string)$file['tmp_name'], $kind, $background);
    }

    /** Validate and redraw an image file for one user. Separate from save() so it can be tested without an HTTP upload. */
    public static function process(int $userId, string $path, string $kind, string $background = 'dark'): array {
        if (!self::poster($userId)) return ['success'=>false,'message'=>'Only tipster accounts can set a share image.'];
        $out = self::draw($path, $kind, $background);
        if (is_string($out)) return ['success'=>false,'message'=>$out];
        $name = self::write($out, bin2hex(random_bytes(12)).'.jpg');
        if (!$name) return ['success'=>false,'message'=>'The uploads folder is not writable.'];
        self::deleteFile($userId);
        TipsterDB::update(TipsterConfig::get('db_prefix','tp_').'users', ['share_image'=>$name], ['id'=>$userId]);
        return ['success'=>true,'message'=>'Share image saved.','url'=>tp_url(self::DIR.'/'.$name)];
    }

    /** The 1200x630 canvas for an image file, or the reason it cannot be used. */
    private static function draw(string $path, string $kind, string $background = 'dark') {
        if (!function_exists('imagecreatetruecolor')) return 'The PHP "gd" extension is needed to prepare the image. Ask your host to enable it.';
        if ((int)@filesize($path) > self::MAX_BYTES) return 'The image must be 4 MB or smaller.';
        $info = @getimagesize($path);
        if (!$info || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP, IMAGETYPE_GIF], true)) return 'Use a JPG, PNG or WebP image.';
        [$w, $h] = $info;
        $min = $kind === 'fit' || $kind === 'sitelogo' ? [60, 24] : [120, 120];   // website logos are often short and wide
        if ($w < $min[0] || $h < $min[1] || $w > 8000 || $h > 8000 || $w * $h > self::MAX_PIXELS) return 'The image is too small or too large: use at least 120 x 120 pixels (60 x 24 for the site image) and no more than 24 megapixels.';
        $src = @imagecreatefromstring((string)file_get_contents($path));
        if (!$src) return 'That image could not be read.';
        if ($info[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')) {   // phone photos are often stored sideways
            $o = (int)((@exif_read_data($path)['Orientation'] ?? 1)); $deg = [3=>180, 6=>-90, 8=>90][$o] ?? 0;
            if ($deg) { $r = imagerotate($src, $deg, 0); if ($r) { $src = $r; $w = imagesx($src); $h = imagesy($src); } }
        }
        $out = imagecreatetruecolor(self::W, self::H);
        $rgb = $background === 'light' ? [255,255,255] : [7,8,13];
        imagefill($out, 0, 0, imagecolorallocate($out, $rgb[0], $rgb[1], $rgb[2]));
        if ($kind !== 'image') {                               // whole logo, centred with a margin
            $scale = $kind === 'fit' ? min(self::W / $w, self::H / $h) : min(780 / $w, 460 / $h); $dw = max(1, (int)round($w * $scale)); $dh = max(1, (int)round($h * $scale));
            imagecopyresampled($out, $src, (int)((self::W - $dw) / 2), (int)((self::H - $dh) / 2), 0, 0, $dw, $dh, $w, $h);
        } else {                                              // photo / banner: fill the frame, crop the overflow evenly
            $scale = max(self::W / $w, self::H / $h); $cw = (int)round(self::W / $scale); $ch = (int)round(self::H / $scale);
            imagecopyresampled($out, $src, 0, 0, (int)(($w - $cw) / 2), (int)(($h - $ch) / 2), self::W, self::H, $cw, $ch);
        }
        return $out;
    }

    private static function write($image, string $name): ?string {
        $dir = TIPSTER_ROOT.'/'.self::DIR;
        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) return null;
        return @imagejpeg($image, $dir.'/'.$name, 86) ? $name : null;
    }

    /** Upload for the site itself (Settings → Brand). The whole picture is kept, never cropped. */
    public static function saveSite(array $file): array {
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file((string)($file['tmp_name'] ?? ''))) return ['success'=>false,'message'=>'Choose an image to upload (4 MB at most).'];
        $out = self::draw((string)$file['tmp_name'], 'fit');
        if (is_string($out)) return ['success'=>false,'message'=>$out];
        $name = self::write($out, 'site-'.bin2hex(random_bytes(8)).'.jpg');
        if (!$name) return ['success'=>false,'message'=>'The uploads folder is not writable.'];
        $old = basename((string)TipsterDB::getSetting('seo_og_image',''));
        if (preg_match('/^site-[a-f0-9]{16}\.jpg$/', $old)) @unlink(TIPSTER_ROOT.'/'.self::DIR.'/'.$old);
        TipsterDB::setSetting('seo_og_image', tp_url(self::DIR.'/'.$name));
        return ['success'=>true];
    }

    /** What social networks show for the site: the chosen image, else the website logo, else the app icon. */
    public static function siteImage(): string {
        $set = trim((string)TipsterDB::getSetting('seo_og_image',''));
        if ($set !== '') return $set;
        $logo = trim((string)TipsterDB::getSetting('logo_url',''));
        if ($logo === '') return tp_url('public/img/icon-512.png');
        if (strpos($logo, tp_url('')) === 0) $logo = substr($logo, strlen(tp_url('')));
        if (preg_match('#^https?://#i', $logo)) return $logo;
        $root = realpath(TIPSTER_ROOT); $path = realpath(TIPSTER_ROOT.'/'.ltrim($logo, '/'));
        if (!$path || strpos($path, $root.DIRECTORY_SEPARATOR) !== 0 || !is_file($path)) return tp_url('public/img/icon-512.png');
        $name = 'logo-'.substr(sha1($path.'|'.filemtime($path).'|'.filesize($path)), 0, 16).'.jpg';
        if (!is_file(TIPSTER_ROOT.'/'.self::DIR.'/'.$name)) {
            $out = self::draw($path, 'sitelogo');
            if (is_string($out) || !self::write($out, $name)) return tp_url($logo);
        }
        return tp_url(self::DIR.'/'.$name);
    }

    private static function deleteFile(int $userId): void {
        $old = (string)TipsterDB::val("SELECT share_image FROM ".self::users()." WHERE id=?", [$userId]);
        if (preg_match('/^[a-f0-9]{24}\.jpg$/', $old)) @unlink(TIPSTER_ROOT.'/'.self::DIR.'/'.$old);
    }

    public static function remove(int $userId): void {
        self::deleteFile($userId);
        TipsterDB::update(TipsterConfig::get('db_prefix','tp_').'users', ['share_image'=>null], ['id'=>$userId]);
    }

    /* ── AJAX (always acts on the signed-in user, never on an id from the request) ── */
    public static function ajaxSave(): void {
        TipsterCSRF::verify(); TipsterAuth::requirePerm('tips');
        $u = TipsterAuth::currentUser();
        $kind = ($_POST['kind'] ?? '') === 'logo' ? 'logo' : 'image';
        $bg = ($_POST['background'] ?? '') === 'light' ? 'light' : 'dark';
        tp_json(self::save((int)$u->id, $_FILES['share_image'] ?? [], $kind, $bg));
    }
    public static function ajaxRemove(): void {
        TipsterCSRF::verify(); TipsterAuth::requirePerm('tips');
        self::remove((int)TipsterAuth::currentUser()->id);
        tp_json(['success'=>true,'message'=>'Share image removed.']);
    }

    /** Share links (WhatsApp, Facebook, X, Telegram, copy). */
    public static function buttons(string $url, string $text): string {
        $u = rawurlencode($url); $t = rawurlencode($text);
        $links = ['WhatsApp'=>"https://wa.me/?text={$t}%20{$u}", 'Facebook'=>"https://www.facebook.com/sharer/sharer.php?u={$u}",
                  'X'=>"https://twitter.com/intent/tweet?url={$u}&text={$t}", 'Telegram'=>"https://t.me/share/url?url={$u}&text={$t}"];
        $o = '<div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">';
        foreach ($links as $label => $href) $o .= '<a class="tp-btn tp-btn-outline" style="padding:8px 14px;font-size:12px" target="_blank" rel="noopener" href="'.tp_h($href).'">'.tp_h($label).'</a>';
        return $o.'<button type="button" class="tp-btn tp-btn-outline" style="padding:8px 14px;font-size:12px" data-copy-link="'.tp_h($url).'">Copy link</button></div>';
    }
}
