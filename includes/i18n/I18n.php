<?php
if (!defined('TIPSTER_ROOT')) exit;

/**
 * Translations. English text in the templates is the source key; lang/<code>.php returns ['_name'=>..., '_dir'=>'ltr|rtl', 'English text'=>'Translation', ...].
 * A missing key falls back to the English text, so partial packs never break a page.
 * Add a language by dropping a file into /lang — no code changes.
 */
class TipsterI18n {
    private static ?string $code = null; private static array $dict = []; private static ?array $avail = null;

    public static function available(): array {
        if (self::$avail !== null) return self::$avail;
        $out = ['en'=>['name'=>'English','dir'=>'ltr','count'=>0]];
        foreach (glob(TIPSTER_ROOT.'/lang/*.php') ?: [] as $f) {
            $c = basename($f, '.php'); if (!preg_match('/^[a-z]{2,3}(-[A-Za-z]{2,4})?$/', $c) || $c === 'en') continue;
            $d = @include $f; if (!is_array($d)) continue;
            $out[$c] = ['name'=>(string)($d['_name'] ?? $c),'dir'=>(($d['_dir'] ?? 'ltr') === 'rtl') ? 'rtl' : 'ltr','count'=>count($d) - count(array_filter(array_keys($d), fn($k)=>$k[0] === '_'))];
        }
        return self::$avail = $out;
    }
    /** Languages offered to visitors (admin can switch some off). */
    public static function enabled(): array {
        $all = self::available(); $set = TipsterDB::getSetting('enabled_langs', '');
        if ($set === '') return $all;
        $on = array_filter(explode(',', $set)); $on[] = 'en';
        return array_intersect_key($all, array_flip($on));
    }
    public static function defaultCode(): string { $d = TipsterDB::getSetting('default_lang', 'en'); return isset(self::enabled()[$d]) ? $d : 'en'; }

    public static function init(): void {
        $en = self::enabled(); $c = null;
        $ck = $_COOKIE['tp_lang'] ?? ''; if (is_string($ck) && isset($en[$ck])) $c = $ck;
        if (!$c && TipsterDB::getSetting('lang_autodetect', '1') === '1') {
            foreach (explode(',', strtolower($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? '')) as $part) { $l = trim(explode(';', $part)[0]); $l2 = substr($l, 0, 2); if (isset($en[$l])) { $c = $l; break; } if (isset($en[$l2])) { $c = $l2; break; } }
        }
        self::$code = $c ?: self::defaultCode();
        self::$dict = [];
        if (self::$code !== 'en') { $d = @include TIPSTER_ROOT.'/lang/'.self::$code.'.php'; if (is_array($d)) self::$dict = $d; }
    }
    public static function code(): string { if (self::$code === null) self::init(); return self::$code; }
    public static function dir(): string { return self::available()[self::code()]['dir'] ?? 'ltr'; }
    public static function t(string $s): string { if (self::$code === null) self::init(); return self::$dict[$s] ?? $s; }

    /** GET /language/{code}: remember the choice and go back (same-site only). */
    public static function switchRoute(array $p = []): void {
        $c = (string)($p['code'] ?? ''); $en = self::enabled();
        if (isset($en[$c])) setcookie('tp_lang', $c, ['expires'=>time()+365*86400,'path'=>TIPSTER_BASE ?: '/','secure'=>TIPSTER_HTTPS,'httponly'=>true,'samesite'=>'Lax']);
        $ref = (string)($_SERVER['HTTP_REFERER'] ?? ''); $to = tp_url();
        if ($ref !== '' && (parse_url($ref, PHP_URL_HOST) === parse_url(TIPSTER_URL, PHP_URL_HOST))) $to = $ref;
        tp_redirect($to);
    }

    /** Footer/header switcher markup (empty when only one language is on). */
    /** Small drawn flags (emoji flags do not show on Windows). */
    public static function flag(string $code): string {
        $f = [
            'en'=>'<path fill="#012169" d="M0 0h24v16H0z"/><path stroke="#fff" stroke-width="3.2" d="m0 0 24 16M24 0 0 16"/><path stroke="#c8102e" stroke-width="1.3" d="m0 0 24 16M24 0 0 16"/><path stroke="#fff" stroke-width="5.4" d="M12 0v16M0 8h24"/><path stroke="#c8102e" stroke-width="3.2" d="M12 0v16M0 8h24"/>',
            'ar'=>'<path fill="#006c35" d="M0 0h24v16H0z"/><path stroke="#fff" stroke-width="1.6" stroke-linecap="round" d="M6 6h12M8 4.2v1.8M11 4.2v1.8M14 4.2v1.8M16.5 4.8 15 6M6.5 11.2h10M15 10.2v2"/>',
            'es'=>'<path fill="#aa151b" d="M0 0h24v16H0z"/><path fill="#f1bf00" d="M0 4h24v8H0z"/><path fill="#aa151b" d="M5 6h3v3.2a1.5 1.5 0 0 1-3 0z"/>',
            'fr'=>'<path fill="#fff" d="M0 0h24v16H0z"/><path fill="#0055a4" d="M0 0h8v16H0z"/><path fill="#ef4135" d="M16 0h8v16h-8z"/>',
            'pt'=>'<path fill="#f00" d="M0 0h24v16H0z"/><path fill="#060" d="M0 0h9.6v16H0z"/><circle cx="9.6" cy="8" r="3.2" fill="#ff0"/><circle cx="9.6" cy="8" r="1.7" fill="#fff" stroke="#c00" stroke-width=".7"/>',
        ][$code] ?? '<path fill="#3f3f46" d="M0 0h24v16H0z"/>';
        return '<svg class="tp-flag" viewBox="0 0 24 16" width="22" height="15" aria-hidden="true" focusable="false">'.$f.'</svg>';
    }

    /** A flag button that opens the list of languages, each with its flag and name. */
    public static function switcher(string $class = ''): string {
        $en = self::enabled(); if (count($en) < 2) return '';
        $now = $en[self::code()]['name'] ?? 'English';
        $h = '<details class="tp-lang '.tp_h($class).'"><summary aria-label="Language: '.tp_h($now).'">'.self::flag(self::code()).'<span class="tp-lang-now">'.tp_h($now).'</span>'.tp_icon('chevron-down', 13).'</summary><div class="tp-lang-list">';
        foreach ($en as $c => $m) $h .= '<a href="'.tp_h(tp_url('language/'.$c)).'" hreflang="'.tp_h($c).'" lang="'.tp_h($c).'"'.($c === self::code() ? ' aria-current="true" class="on"' : '').'>'.self::flag($c).'<span>'.tp_h($m['name']).'</span></a>';
        return $h.'</div></details>';
    }

    /* ── Admin ── */
    public static function adminPage(): void {
        TipsterAuth::requirePerm('languages');
        $avail = self::available(); $on = array_keys(self::enabled()); $def = self::defaultCode(); $auto = TipsterDB::getSetting('lang_autodetect', '1');
        $total = max(1, $avail['en']['count'] ?: (self::sourceCount()));
        require TIPSTER_ROOT.'/templates/admin/languages.php';
    }
    public static function sourceCount(): int { $m = 0; foreach (glob(TIPSTER_ROOT.'/lang/*.php') ?: [] as $f) { $d = @include $f; if (is_array($d)) $m = max($m, count($d) - count(array_filter(array_keys($d), fn($k)=>$k[0] === '_'))); } return $m; }
    public static function ajaxSave(): void {
        TipsterCSRF::verify(); TipsterAuth::requirePerm('languages');
        $avail = self::available(); $on = array_values(array_filter((array)($_POST['langs'] ?? []), fn($c)=>is_string($c) && isset($avail[$c])));
        $def = tp_post('default'); if (!isset($avail[$def]) || ($def !== 'en' && !in_array($def, $on, true))) $def = 'en';
        TipsterDB::setSetting('enabled_langs', implode(',', array_diff($on, ['en'])) ?: 'none-extra');
        TipsterDB::setSetting('default_lang', $def); TipsterDB::setSetting('lang_autodetect', tp_post('auto') === '1' ? '1' : '0');
        TipsterDB::audit('languages.save', implode(',', $on).' default='.$def);
        tp_json(['success'=>true,'message'=>'Saved.']);
    }
}
