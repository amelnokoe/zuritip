<?php
if (!defined('TIPSTER_ROOT')) exit;

/** Minimal ZTL deployment client. It only executes jobs assigned to this exact licensed installation. */
class TipsterDeploymentAgent {
    const POLL_INTERVAL = 300;
    private static bool $scheduled = false;
    private static function identity(): array {
        $c=TipsterLicense::current();
        return ['license_key'=>$c['key']??'','install_id'=>TipsterLicense::installId(),'domain'=>TIPSTER_HOST,'tipster_version'=>TIPSTER_VER];
    }
    private static function post(string $path,array $body,?string $file=null): array {
        if(!function_exists('curl_init'))return ['ok'=>false,'error'=>'cURL unavailable'];
        $base=TipsterLicense::api();
        // Central deployment moves signed code: never over plain http (except a local development host).
        if(stripos($base,'https://')!==0&&!(function_exists('tp_is_local')&&tp_is_local()))return ['ok'=>false,'error'=>'HTTPS required'];
        $url=$base.$path;$ch=curl_init($url);$fh=$file?@fopen($file,'wb'):null;
        if($file&&!$fh)return ['ok'=>false,'error'=>'Cannot create deployment package file'];
        $opts=[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>json_encode($body),CURLOPT_HTTPHEADER=>['Content-Type: application/json','Accept: application/json, application/zip','X-Product: tipster-pro'],CURLOPT_CONNECTTIMEOUT=>4,CURLOPT_TIMEOUT=>$file?60:8,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_FOLLOWLOCATION=>false];
        if($fh)$opts[CURLOPT_FILE]=$fh;else $opts[CURLOPT_RETURNTRANSFER]=true;
        curl_setopt_array($ch,$opts);$raw=curl_exec($ch);$err=curl_error($ch);$code=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE);$type=(string)curl_getinfo($ch,CURLINFO_CONTENT_TYPE);curl_close($ch);if($fh)fclose($fh);
        if($raw===false)return ['ok'=>false,'error'=>$err?:'Network error'];
        return ['ok'=>true,'code'=>$code,'type'=>$type,'raw'=>$fh?null:$raw];
    }
    /** Cheap per-request check. The network poll itself runs AFTER the visitor has received the page (never slows a request). */
    public static function tick(): void {
        try {
            if(self::$scheduled||PHP_SAPI==='cli'||!TipsterConfig::isInstalled()||!function_exists('curl_init'))return;
            $last=(int)TipsterDB::getSetting('ztl_deploy_last_poll','0');if(time()-$last<self::POLL_INTERVAL)return;
            self::$scheduled=true;
            register_shutdown_function(function(){ if(function_exists('fastcgi_finish_request'))@fastcgi_finish_request(); self::run(); });
        } catch(\Throwable $e) { error_log('[ztl-deployment] '.$e->getMessage()); }
    }
    public static function run(): void {
        try {
            @ignore_user_abort(true);@set_time_limit(120);
            $id=TipsterLicense::current();if(($id['state']??'')!=='active'||empty($id['key']))return;
            $last=(int)TipsterDB::getSetting('ztl_deploy_last_poll','0');if(time()-$last<self::POLL_INTERVAL)return;
            TipsterDB::setSetting('ztl_deploy_last_poll',(string)time());
            $auth=self::identity();$r=self::post('/deployments/poll',$auth);if(!$r['ok']||$r['code']!==200)return;
            $j=json_decode((string)$r['raw'],true);$job=$j['job']??null;if(empty($j['success'])||!is_array($job)||empty($job['id']))return;
            $result=self::execute($job,$auth);
            self::post('/deployments/ack',$auth+['job_id'=>(int)$job['id'],'success'=>!empty($result['success']),'message'=>(string)($result['message']??'No result'),'domain'=>TIPSTER_HOST]);
            TipsterDB::audit(!empty($result['success'])?'ztl.deployment.success':'ztl.deployment.failed',($job['slug']??'module').' #'.(int)$job['id'].' '.($result['message']??''));
        } catch(\Throwable $e) { error_log('[ztl-deployment] '.$e->getMessage()); }
    }
    private static function execute(array $job,array $auth): array {
        $slug=(string)($job['slug']??'');if(!TipsterModules::validSlug($slug))return ['success'=>false,'message'=>'Invalid module slug.'];
        $action=(string)($job['action']??'');
        if($action==='activate')return TipsterModules::setEnabled($slug,true);
        if($action==='deactivate')return TipsterModules::setEnabled($slug,false);
        if($action!=='install_activate')return ['success'=>false,'message'=>'Unsupported deployment action.'];
        $tmp=TipsterModulePackage::tmpDir().'/ztl-deploy-'.bin2hex(random_bytes(6)).'.zip';
        $r=self::post('/deployments/package',$auth+['job_id'=>(int)$job['id']],$tmp);
        if (!$r['ok'] || $r['code'] !== 200 || stripos($r['type'], 'zip') === false) {
            $body = is_file($tmp) ? json_decode((string)file_get_contents($tmp), true) : null;
            @unlink($tmp);
            $message = is_array($body) && !empty($body['message']) ? (string)$body['message'] : 'Package download failed (HTTP '.($r['code'] ?? 0).').';
            return ['success'=>false, 'message'=>$message];
        }
        $res=TipsterModulePackage::install($tmp,'central-deploy');@unlink($tmp);
        if(!empty($res['success'])){$res['message']='Central deployment installed and activated: '.($res['message']??$slug);}
        return $res;
    }
}
