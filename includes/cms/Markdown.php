<?php
if (!defined('TIPSTER_ROOT')) exit;

/**
 * Small Markdown renderer that is safe by construction: ALL input is HTML-escaped first, then a limited
 * set of tags is generated. Raw HTML in content is therefore shown as text, never executed.
 * Supports: # headings, paragraphs, **bold**, *italic*, `code`, fenced ``` code, lists, > quotes, ---, [links](url), ![images](url).
 */
class TipsterMarkdown {
    private static function safeUrl(string $u, bool $img = false): ?string {
        $u = trim(html_entity_decode($u, ENT_QUOTES, 'UTF-8'));
        if ($u === '' || preg_match('/[\x00-\x20"\'<>`\\\\]/', $u)) return null;
        if (preg_match('#^(https?://|/|\#)#i', $u) || (!$img && preg_match('#^mailto:[^\s@]+@[^\s@]+$#i', $u))) {
            if ($u[0] === '/' && isset($u[1]) && $u[1] === '/') return null;          // protocol-relative
            if ($u[0] === '/' && TIPSTER_BASE !== '' && strpos($u, TIPSTER_BASE.'/') !== 0) $u = TIPSTER_BASE.$u;
            return $u;
        }
        if (preg_match('#^[A-Za-z0-9_\-][A-Za-z0-9_\-./%]*$#', $u)) return tp_url($u);   // relative path -> site URL
        return null;
    }

    private static function inline(string $t): string {
        $t = htmlspecialchars($t, ENT_QUOTES, 'UTF-8');
        $codes = [];
        $t = preg_replace_callback('/`([^`\n]+)`/', function($m) use (&$codes) { $codes[] = '<code>'.$m[1].'</code>'; return "\x01".(count($codes)-1)."\x01"; }, $t);
        $t = preg_replace_callback('/!\[([^\]]*)\]\(([^)\s]+)\)/', function($m) {
            $u = self::safeUrl($m[2], true); return $u ? '<img src="'.htmlspecialchars($u,ENT_QUOTES).'" alt="'.$m[1].'" loading="lazy">' : $m[0];
        }, $t);
        $t = preg_replace_callback('/\[([^\]]+)\]\(([^)\s]+)\)/', function($m) {
            $u = self::safeUrl($m[2]); if (!$u) return $m[1];
            $ext = preg_match('#^https?://#i', $u) && stripos($u, TIPSTER_HOST) === false;
            return '<a href="'.htmlspecialchars($u,ENT_QUOTES).'"'.($ext ? ' target="_blank" rel="noopener noreferrer nofollow"' : '').'>'.$m[1].'</a>';
        }, $t);
        $t = preg_replace('/\*\*(.+?)\*\*/s', '<strong>$1</strong>', $t);
        $t = preg_replace('/(?<![*\w])\*(?!\s)(.+?)(?<!\s)\*(?!\w)/s', '<em>$1</em>', $t);
        $t = preg_replace_callback("/\x01(\d+)\x01/", fn($m) => $codes[(int)$m[1]], $t);
        return $t;
    }

    public static function render(string $md): string {
        $md = str_replace(["\r\n","\r"], "\n", $md);
        $lines = explode("\n", $md); $out = []; $i = 0; $n = count($lines);
        while ($i < $n) {
            $l = $lines[$i];
            if (trim($l) === '') { $i++; continue; }
            if (preg_match('/^```/', $l)) {                                   // fenced code
                $buf = []; $i++;
                while ($i < $n && !preg_match('/^```/', $lines[$i])) $buf[] = $lines[$i++];
                $i++; $out[] = '<pre><code>'.htmlspecialchars(implode("\n",$buf), ENT_QUOTES, 'UTF-8').'</code></pre>'; continue;
            }
            if (preg_match('/^(#{1,4})\s+(.+)$/', $l, $m)) { $lv = strlen($m[1]) + 1; $out[] = "<h{$lv}>".self::inline(trim($m[2]))."</h{$lv}>"; $i++; continue; }
            if (preg_match('/^(-{3,}|\*{3,})\s*$/', $l)) { $out[] = '<hr>'; $i++; continue; }
            if (preg_match('/^>\s?/', $l)) { $buf = []; while ($i < $n && preg_match('/^>\s?(.*)$/', $lines[$i], $m)) { $buf[] = $m[1]; $i++; } $out[] = '<blockquote>'.self::inline(implode(' ', $buf)).'</blockquote>'; continue; }
            if (preg_match('/^\s*[-*]\s+/', $l)) { $li = []; while ($i < $n && preg_match('/^\s*[-*]\s+(.*)$/', $lines[$i], $m)) { $li[] = '<li>'.self::inline($m[1]).'</li>'; $i++; } $out[] = '<ul>'.implode('', $li).'</ul>'; continue; }
            if (preg_match('/^\s*\d+[.)]\s+/', $l)) { $li = []; while ($i < $n && preg_match('/^\s*\d+[.)]\s+(.*)$/', $lines[$i], $m)) { $li[] = '<li>'.self::inline($m[1]).'</li>'; $i++; } $out[] = '<ol>'.implode('', $li).'</ol>'; continue; }
            $buf = [];
            while ($i < $n && trim($lines[$i]) !== '' && !preg_match('/^(```|#{1,4}\s|>\s?|\s*[-*]\s+|\s*\d+[.)]\s+|-{3,}\s*$)/', $lines[$i])) $buf[] = trim($lines[$i++]);
            if ($buf) $out[] = '<p>'.implode('<br>', array_map([self::class,'inline'], $buf)).'</p>';
            else $i++;
        }
        return implode("\n", $out);
    }

    public static function excerpt(string $md, int $len = 160): string {
        $t = preg_replace('/!\[[^\]]*\]\([^)]*\)/', '', $md);
        $t = preg_replace('/\[([^\]]+)\]\([^)]*\)/', '$1', $t);
        $t = preg_replace('/[#>*`_\-]+/', ' ', $t);
        $t = trim(preg_replace('/\s+/', ' ', $t));
        return mb_strlen($t) > $len ? rtrim(mb_substr($t, 0, $len-1)).'…' : $t;
    }
}
