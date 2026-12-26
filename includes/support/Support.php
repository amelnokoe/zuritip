<?php
if (!defined('TIPSTER_ROOT')) exit;

/** Admin ↔ KSN Studio support. Talks to the Control Panel with the install's license; the browser never sees the license key. */
class TipsterSupport {
    const MAX_FILES = 3, MAX_FILE = 3000000;
    const MIMES = ['image/png','image/jpeg','image/gif','image/webp','application/pdf','text/plain'];

    private static function auth(): array { $c = TipsterLicense::current(); return ['license_key'=>$c['key'] ?? '','install_id'=>TipsterLicense::installId(),'domain'=>TIPSTER_HOST,'tipster_version'=>TIPSTER_VER]; }
    public static function available(): bool { return !empty(TipsterLicense::current()['key']); }

    private static function curl(string $op, array $body, ?string $saveTo = null): array {
        if (!function_exists('curl_init')) return ['ok'=>false,'error'=>'The PHP cURL extension is required.'];
        $url = TipsterLicense::api().'/support/'.$op; $ch = curl_init($url);
        $o = [CURLOPT_POST=>true, CURLOPT_POSTFIELDS=>json_encode($body), CURLOPT_HTTPHEADER=>['Content-Type: application/json','X-Product: tipster-pro'], CURLOPT_TIMEOUT=>$saveTo ? 30 : 10, CURLOPT_CONNECTTIMEOUT=>5,
              CURLOPT_SSL_VERIFYPEER=>strpos($url,'https://localhost')!==0 && strpos($url,'https://127.')!==0, CURLOPT_RETURNTRANSFER=>true];
        curl_setopt_array($ch, $o); $raw = curl_exec($ch); $err = curl_error($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); $ct = (string)curl_getinfo($ch, CURLINFO_CONTENT_TYPE); curl_close($ch);
        if ($raw === false) return ['ok'=>false,'error'=>'Could not reach KSN Studio support ('.($err ?: 'network error').'). Try again shortly.'];
        return ['ok'=>true,'code'=>$code,'ctype'=>$ct,'raw'=>$raw];
    }
    private static function json(string $op, array $body): array {
        if (!self::available()) return ['success'=>false,'message'=>'Activate a license first (Admin → License) to contact KSN Studio support.'];
        $r = self::curl($op, self::auth() + $body);
        if (!$r['ok']) return ['success'=>false,'message'=>$r['error']];
        $j = json_decode($r['raw'], true);
        return is_array($j) ? $j : ['success'=>false,'message'=>'Support server sent an unreadable response (HTTP '.$r['code'].').'];
    }

    /** Validate + encode uploaded files from $_FILES['files']. Returns [files, error]. */
    private static function files(): array {
        $out = []; $f = $_FILES['files'] ?? null; if (!$f) return [[], null];
        $names = (array)$f['name'];
        foreach ($names as $i => $n) {
            if (($f['error'][$i] ?? 4) === UPLOAD_ERR_NO_FILE) continue;
            if (count($out) >= self::MAX_FILES) return [[], 'You can attach up to '.self::MAX_FILES.' files.'];
            if (($f['error'][$i] ?? 1) !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'][$i])) return [[], 'An attachment failed to upload (check upload_max_filesize).'];
            if ($f['size'][$i] > self::MAX_FILE) return [[], '“'.$n.'” is larger than 3 MB.'];
            $bytes = file_get_contents($f['tmp_name'][$i]);
            $mime = (new finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
            if (!in_array($mime, self::MIMES, true)) return [[], '“'.$n.'”: only PNG, JPG, GIF, WebP, PDF or text files are accepted.'];
            $out[] = ['name'=>basename((string)$n), 'data'=>base64_encode($bytes)];
        }
        return [$out, null];
    }

    public static function page(): void {
        $available = self::available(); $lic = TipsterLicense::current();
        $paid = [];
        if ($available) { try { $c = TipsterMarket::catalog(); foreach (($c['modules'] ?? []) as $m) if (!empty($m['paid'])) $paid[] = $m; } catch (\Throwable $e) {} }
        require TIPSTER_ROOT.'/templates/admin/support.php';
    }

    public static function ajax(array $p = []): void {
        TipsterCSRF::verify(); TipsterAuth::requirePerm('support');
        $a = $p['action'] ?? ''; $u = TipsterAuth::currentUser();
        $me = ['admin_name'=>$u->name ?? 'Site admin','site_name'=>TipsterDB::getSetting('site_name','')];
        switch ($a) {
            case 'list': case 'poll': tp_json(self::json($a, []));
            case 'thread': tp_json(self::json('thread', ['ticket_id'=>(int)tp_post('ticket_id'),'after_id'=>(int)tp_post('after_id')]));
            case 'status': tp_json(self::json('status', ['ticket_id'=>(int)tp_post('ticket_id'),'status'=>tp_post('status')]));
            case 'create':
                [$files, $err] = self::files(); if ($err) tp_json(['success'=>false,'message'=>$err]);
                $r = self::json('create', $me + ['subject'=>mb_substr(trim(tp_post('subject')),0,160),'category'=>tp_post('category'),'module_slug'=>tp_post('module_slug'),'channel'=>tp_post('channel'),'message'=>(string)($_POST['message'] ?? ''),'files'=>$files]);
                if (!empty($r['success'])) TipsterDB::audit('support.create', '#'.($r['id'] ?? '?')); tp_json($r);
            case 'reply':
                [$files, $err] = self::files(); if ($err) tp_json(['success'=>false,'message'=>$err]);
                tp_json(self::json('reply', $me + ['ticket_id'=>(int)tp_post('ticket_id'),'message'=>(string)($_POST['message'] ?? ''),'files'=>$files]));
        }
        tp_json(['success'=>false,'message'=>'Unknown action.'], 404);
    }

    /** Stream an attachment from the support server (admin only). */
    public static function file(): void {
        TipsterAuth::requirePerm('support');
        $id = (int)tp_get('id', 0); if (!$id || !self::available()) { http_response_code(404); exit('Not found'); }
        $r = self::curl('file', self::auth() + ['file_id'=>$id]);
        if (!$r['ok'] || $r['code'] !== 200 || stripos($r['ctype'], 'json') !== false) { http_response_code(404); exit('File not available'); }
        $ct = strtolower(trim(explode(';', $r['ctype'])[0])); if (!in_array($ct, self::MIMES, true)) $ct = 'application/octet-stream';
        header('Content-Type: '.$ct); header('X-Content-Type-Options: nosniff'); header("Content-Security-Policy: default-src 'none'; sandbox");
        header('Content-Disposition: '.(strpos($ct,'image/') === 0 ? 'inline' : 'attachment').'; filename="support-file-'.$id.'"');
        echo $r['raw']; exit;
    }
}
