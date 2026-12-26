<?php
if (!defined('TIPSTER_ROOT')) exit;

/** Client for the KSN Studio Module Marketplace (served by the Control Panel). */
class TipsterMarket {
    const CACHE_TTL = 600;

    private static function lic(): array { $c = TipsterLicense::current(); return ['license_key'=>$c['key'] ?? '', 'install_id'=>TipsterLicense::installId(), 'domain'=>TIPSTER_HOST, 'tipster_version'=>TIPSTER_VER]; }

    private static function http(string $path, array $body, ?string $saveTo = null): array {
        if (!function_exists('curl_init')) return ['ok'=>false,'error'=>'The PHP cURL extension is required.'];
        $url = TipsterLicense::api().$path;
        $ch = curl_init($url);
        $fh = $saveTo ? @fopen($saveTo, 'wb') : null;
        if ($saveTo && !$fh) return ['ok'=>false,'error'=>'storage/tmp is not writable.'];
        $opts = [CURLOPT_POST=>true, CURLOPT_POSTFIELDS=>json_encode($body), CURLOPT_HTTPHEADER=>['Content-Type: application/json','Accept: application/json, application/zip','X-Product: tipster-pro'],
                 CURLOPT_TIMEOUT=>$saveTo ? 60 : 12, CURLOPT_CONNECTTIMEOUT=>6, CURLOPT_SSL_VERIFYPEER=>strpos($url,'https://localhost')!==0 && strpos($url,'https://127.')!==0, CURLOPT_FOLLOWLOCATION=>false];
        if ($fh) $opts[CURLOPT_FILE] = $fh; else $opts[CURLOPT_RETURNTRANSFER] = true;
        curl_setopt_array($ch, $opts);
        $raw = curl_exec($ch); $err = curl_error($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); $ctype = (string)curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
        curl_close($ch); if ($fh) fclose($fh);
        if ($raw === false) return ['ok'=>false,'error'=>'Could not reach the KSN Studio marketplace ('.($err ?: 'unknown error').').'];
        return ['ok'=>true,'code'=>$code,'ctype'=>$ctype,'raw'=>$fh ? null : $raw];
    }

    public static function catalog(bool $force = false): array {
        $cache = TipsterModulePackage::tmpDir().'/market-catalog.json';
        if (!$force && is_file($cache) && time() - filemtime($cache) < self::CACHE_TTL) { $j = json_decode((string)file_get_contents($cache), true); if (is_array($j)) return $j + ['cached'=>true]; }
        $r = self::http('/modules/catalog', self::lic());
        if (!$r['ok']) return ['success'=>false,'message'=>$r['error']];
        $j = json_decode((string)$r['raw'], true);
        if (!is_array($j) || empty($j['success'])) return ['success'=>false,'message'=>$j['message'] ?? 'The marketplace sent an unreadable response.'];
        @file_put_contents($cache, json_encode($j));
        return $j;
    }
    /** Start a purchase. The panel creates the order and (for card/mobile-money gateways) returns a hosted checkout URL. */
    public static function buy(string $slug, string $email): array {
        if (!TipsterModules::validSlug($slug)) return ['success'=>false,'message'=>'Invalid module.'];
        $r = self::http('/orders/create', self::lic() + ['slug'=>$slug,'email'=>$email,'return_url'=>tp_url('admin/modules')]);
        if (!$r['ok']) return ['success'=>false,'message'=>$r['error']];
        $j = json_decode((string)$r['raw'], true); if (!is_array($j)) return ['success'=>false,'message'=>'The marketplace sent an unreadable response.'];
        if (!empty($j['checkout_url']) && !preg_match('#^https?://[^\s"<>]+$#i', (string)$j['checkout_url'])) return ['success'=>false,'message'=>'The marketplace returned an invalid checkout link.'];
        return $j;
    }
    /** Ask the panel whether an order is paid; if so, refresh the catalog cache and install the module. */
    public static function orderStatus(string $ref, string $slug): array {
        if (!preg_match('/^ZYO-[A-Z0-9]{6,20}$/', $ref)) return ['success'=>false,'message'=>'Invalid order reference.'];
        $r = self::http('/orders/status', self::lic() + ['reference'=>$ref]);
        if (!$r['ok']) return ['success'=>false,'message'=>$r['error']];
        $j = json_decode((string)$r['raw'], true); if (!is_array($j) || empty($j['success'])) return ['success'=>false,'message'=>$j['message'] ?? 'Could not check the order.'];
        if (($j['status'] ?? '') !== 'paid') return ['success'=>true,'status'=>$j['status'] ?? 'pending','message'=>'Payment not confirmed yet.'];
        self::clearCache(); TipsterDB::audit('module.purchased', $ref.' '.($j['module'] ?? ''));
        $inst = TipsterModules::validSlug($slug) && $slug === ($j['module'] ?? '') ? self::installFromMarket($slug) : ['success'=>true,'message'=>'Paid.'];
        return ['success'=>true,'status'=>'paid','message'=>'Payment confirmed. '.($inst['message'] ?? '')];
    }
    public static function clearCache(): void { @unlink(TipsterModulePackage::tmpDir().'/market-catalog.json'); }

    /** Download a package from the marketplace and install it. */
    public static function installFromMarket(string $slug): array {
        if (!TipsterModules::validSlug($slug)) return ['success'=>false,'message'=>'Invalid module.'];
        $tmp = TipsterModulePackage::tmpDir().'/dl-'.bin2hex(random_bytes(6)).'.zip';
        $r = self::http('/modules/download', self::lic() + ['slug'=>$slug], $tmp);
        if (!$r['ok']) { @unlink($tmp); return ['success'=>false,'message'=>$r['error']]; }
        if ($r['code'] !== 200 || stripos($r['ctype'], 'zip') === false) {
            $j = is_file($tmp) ? json_decode((string)file_get_contents($tmp), true) : null; @unlink($tmp);
            return ['success'=>false,'message'=>$j['message'] ?? 'Download refused (HTTP '.$r['code'].').'];
        }
        $res = TipsterModulePackage::install($tmp, 'market');
        @unlink($tmp); self::clearCache();
        return $res;
    }
}
