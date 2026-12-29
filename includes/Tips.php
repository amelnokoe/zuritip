<?php
if (!defined('TIPSTER_ROOT')) exit;

class TipsterTips {
    /* ── Post/Update tip AJAX ───────────────────────── */
    public static function ajaxPost(): void {
        TipsterCSRF::verify();
        TipsterAuth::requirePerm('tips');
        self::saveOrUpdate();
    }

    public static function ajaxUpdate(): void {
        TipsterCSRF::verify();
        TipsterAuth::requirePerm('tips');
        self::saveOrUpdate(true);
    }

    private static function saveOrUpdate(bool $update = false): void {
        $home    = tp_post('home');
        $away    = tp_post('away');
        $tipVal  = tp_post('tip_val');
        $odds    = floatval($_POST['odds'] ?? 0);
        $kickoff = tp_post('kickoff');

        if (!$home || !$away) tp_json(['success'=>false,'message'=>'Home and Away teams required.']);
        if (!$tipVal)         tp_json(['success'=>false,'message'=>'Tip/Prediction required.']);
        if (!$odds)           tp_json(['success'=>false,'message'=>'Odds required.']);
        if (!$kickoff)        tp_json(['success'=>false,'message'=>'Kickoff date required.']);

        $p = TipsterConfig::get('db_prefix','tp_');
        $access = in_array(tp_post('access','free'), ['free','vip'], true) ? tp_post('access','free') : 'free';
        $result = in_array(tp_post('result','pending'), ['pending','won','lost','void'], true) ? tp_post('result','pending') : 'pending';
        $sport  = in_array(tp_post('sport','football'), ['football','basketball'], true) ? tp_post('sport','football') : 'football';
        $data = [
            'home'         => $home,
            'away'         => $away,
            'sport'        => $sport,
            'tip_val'      => $tipVal,
            'odds'         => $odds,
            'kickoff'      => date('Y-m-d H:i:s', strtotime($kickoff)),
            'access'       => $access,
            'result'       => $result,
            'confidence'   => intval($_POST['confidence'] ?? 0) ?: null,
            'stake'        => tp_post('stake','medium'),
            'is_banker'    => empty($_POST['is_banker']) ? 0 : 1,
            'booking_code' => tp_post('booking_code'),
            'home_score'   => strlen($_POST['home_score']??'') ? intval($_POST['home_score']) : null,
            'away_score'   => strlen($_POST['away_score']??'') ? intval($_POST['away_score']) : null,
        ];

        // League
        $lgId = intval($_POST['league_id'] ?? 0);
        if ($lgId) {
            $lg = TipsterDB::row("SELECT name,slug FROM `{$p}leagues` WHERE id=?",[$lgId]);
            if ($lg) { $data['league']=$lg->name; $data['league_id']=$lgId; }
        }

        if ($update) {
            $id = intval($_POST['id'] ?? 0);
            if (!$id) tp_json(['success'=>false,'message'=>'Tip ID required.']);
            TipsterDB::update("{$p}tips", $data, ['id'=>$id]);
            tp_json(['success'=>true,'message'=>"Tip updated: {$home} vs {$away}",'id'=>$id]);
        } else {
            $data['published_at'] = tp_now();
            $data['posted_by']    = TipsterAccess::uid();
            $id = TipsterDB::insert("{$p}tips", $data);
            TipsterHooks::action('tip_posted', $id);
            tp_json(['success'=>true,'message'=>"Tip posted: {$home} vs {$away}",'id'=>$id]);
        }
    }

    /** True once the match has kicked off. */
    public static function started(object $tip): bool { return $tip->kickoff && strtotime($tip->kickoff) <= time(); }

    /* ── Fetch tips ─────────────────────────────────── */
    public static function getToday(string $access = 'all', int $limit = 50): array {
        $p    = TipsterConfig::get('db_prefix','tp_');
        $cond = $access !== 'all' ? "AND access=?" : '';
        $sql  = "SELECT * FROM `{$p}tips` WHERE DATE(published_at)=CURDATE() $cond ORDER BY kickoff ASC LIMIT $limit";
        $args = [];
        if ($access !== 'all') $args[] = $access;
        return TipsterDB::rows($sql, $args);
    }

    public static function getAll(array $filters = [], int $limit = 50, int $offset = 0): array {
        $p    = TipsterConfig::get('db_prefix','tp_');
        $conds = ['1=1'];
        $args  = [];
        if (!empty($filters['access']))  { $conds[]="access=?";   $args[]=$filters['access']; }
        if (!empty($filters['sport']))   { $conds[]="sport=?";    $args[]=$filters['sport'];  }
        if (!empty($filters['league_id'])){ $conds[]="league_id=?";$args[]=$filters['league_id']; }
        if (!empty($filters['result']))  { $conds[]="result=?";   $args[]=$filters['result']; }
        if (!empty($filters['today']))   { $conds[]="DATE(published_at)=CURDATE()"; }
        $where = implode(' AND ', $conds);
        $allowedOrder = ['kickoff ASC','kickoff DESC','published_at DESC','published_at ASC','odds DESC'];
        $order = in_array($filters['order'] ?? '', $allowedOrder, true) ? $filters['order'] : 'kickoff ASC';
        $limit = max(1, min(500, (int)$limit)); $offset = max(0, (int)$offset);
        return TipsterDB::rows("SELECT * FROM `{$p}tips` WHERE $where ORDER BY $order LIMIT $limit OFFSET $offset", $args);
    }

    /**
     * One page of public tips. Page 1 is only the newest post; every older post moves back a page.
     * A post is the tips sharing a booking code (same posting day); tips without a code belong
     * together when posted within 15 minutes of each other. No tip ever drops off the site.
     */
    public static function slips(array $filters, int $page, int $size = 30): array {
        $p = TipsterConfig::get('db_prefix','tp_');
        $conds = ['1=1']; $args = [];
        foreach (['access', 'sport'] as $k) if (!empty($filters[$k])) { $conds[] = "$k=?"; $args[] = $filters[$k]; }
        $where = implode(' AND ', $conds);
        $rows = TipsterDB::rows("SELECT id, booking_code, published_at FROM `{$p}tips` WHERE $where ORDER BY published_at DESC, id DESC", $args);
        $posts = []; $loose = 0; $last = 0;
        foreach ($rows as $r) {
            $code = strtoupper(trim((string)$r->booking_code));
            $at = (int)strtotime((string)$r->published_at);
            if ($code !== '') $key = 'c|'.$code.'|'.substr((string)$r->published_at, 0, 10);
            else { if (!$loose || $last - $at > 900) $loose++; $last = $at; $key = 'n|'.$loose; }
            $posts[$key][] = (int)$r->id;
        }
        $pages = [];
        foreach ($posts as $ids) foreach (array_chunk($ids, $size) as $chunk) $pages[] = $chunk;
        $total = count($pages);
        $page = max(1, min($page, max(1, $total))); $tips = [];
        if ($total) {
            $ids = $pages[$page - 1];
            $marks = implode(',', array_fill(0, count($ids), '?'));
            $tips = TipsterDB::rows("SELECT * FROM `{$p}tips` WHERE id IN ($marks) ORDER BY kickoff ASC, id ASC", $ids);
        }
        return ['tips'=>$tips, 'page'=>$page, 'total'=>$total, 'label'=>$total - $page + 1];
    }

    /** Small page bar; keeps the other query settings (sport filter, the other list's page). */
    public static function pager(string $param, int $page, int $total): string {
        if ($total < 2) return '';
        $url = static function (int $n) use ($param): string {
            $q = $_GET; $q[$param] = $n;
            return htmlspecialchars((string)strtok($_SERVER['REQUEST_URI'] ?? '/', '?').'?'.http_build_query($q), ENT_QUOTES, 'UTF-8');
        };
        $arrow = static fn(int $n, string $sign, string $label) => $n >= 1 && $n <= $total
            ? '<a class="tp-page-btn" href="'.$url($n).'" aria-label="'.$label.'">'.$sign.'</a>' : '<span class="tp-page-btn off">'.$sign.'</span>';
        $show = [1, $total]; for ($i = $page - 1; $i <= $page + 1; $i++) if ($i >= 1 && $i <= $total) $show[] = $i;
        $show = array_unique($show); sort($show);
        $out = '<nav class="tp-pagination" aria-label="Tip pages">'.$arrow($page - 1, '&lsaquo;', 'Newer tips'); $last = 0;
        foreach ($show as $n) {
            if ($n > $last + 1) $out .= '<span class="tp-page-gap">&hellip;</span>';
            $out .= '<a class="tp-page-btn'.($n === $page ? ' active' : '').'" href="'.$url($n).'"'.($n === $page ? ' aria-current="page"' : '').'>'.$n.'</a>'; $last = $n;
        }
        return $out.$arrow($page + 1, '&rsaquo;', 'Older tips').'</nav>';
    }

    public static function count(array $filters = []): int {
        $p    = TipsterConfig::get('db_prefix','tp_');
        $conds = ['1=1'];
        $args  = [];
        if (!empty($filters['access']))  { $conds[]="access=?";   $args[]=$filters['access']; }
        if (!empty($filters['sport']))   { $conds[]="sport=?";    $args[]=$filters['sport'];  }
        if (!empty($filters['today']))   { $conds[]="DATE(published_at)=CURDATE()"; }
        $where = implode(' AND ', $conds);
        return (int)TipsterDB::val("SELECT COUNT(*) FROM `{$p}tips` WHERE $where", $args);
    }
}
