<?php
declare(strict_types=1);
// Change this path only if installing on a different hosting account.
if(!defined('PAW_PRIVATE'))define('PAW_PRIVATE',(getenv('PAWPOWER_PRIVATE_DIR') ?: dirname(__DIR__).'/pawpower-private'));
ini_set('display_errors','0');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
try {
    if(!function_exists('paw_json')){require PAW_PRIVATE . '/backend.php';}
    if (($_SERVER['HTTPS'] ?? '') !== 'on' && ($_SERVER['SERVER_PORT'] ?? '') !== '443') {
        paw_json(['error'=>'HTTPS required'], 400);
    }
    $config = paw_config();
    $action = $_GET['action'] ?? '';
    $method = $_SERVER['REQUEST_METHOD'] ?? '';
    if ($action === 'health' && $method === 'GET') paw_json(['ok'=>true,'service'=>'PawPower','version'=>'0.1']);
    if ($action === 'diagnostics' && $method === 'GET') {
        paw_auth($config['admin_token']);
        $sa = paw_service_account();
        // Confirms outbound HTTPS and that Google accepts the private key; sends no notification.
        paw_lock(fn()=>paw_oauth($sa));
        paw_json(['ok'=>true,'firebase_auth'=>'passed','push_enabled'=>$config['push_enabled']]);
    }
    if ($action === 'read' && $method === 'GET') {
        paw_auth($config['app_token']);
        $now = time(); $devices = [];
        foreach ($config['device_tokens'] as $id=>$_) {
            $data = paw_read(PAW_PRIVATE . '/latest-'.$id.'.json');
            $devices[$id] = $data ? $data + ['age_seconds'=>max(0,$now-$data['received_at'])] : null;
        }
        paw_json(['server_time'=>$now,'devices'=>$devices]);
    }
    if ($action === 'upload' && $method === 'POST') {
        $id = $_GET['device'] ?? '';
        if (!is_string($id) || !isset($config['device_tokens'][$id])) paw_json(['error'=>'Unauthorized'],401);
        paw_auth($config['device_tokens'][$id]);
        $body = paw_body();
        $readings = paw_readings(is_array($body['readings'] ?? null) ? $body['readings'] : []);
        $result = paw_lock(function () use ($id, $readings): array {
            $path = PAW_PRIVATE . '/latest-'.$id.'.json';
            $old = paw_read($path);
            if (($old['received_at'] ?? 0) > time()-2) return ['limited'=>true];
            paw_write($path,['received_at'=>time(),'readings'=>$readings]);
            return ['ok'=>true,'received_at'=>time()];
        });
        if (isset($result['limited'])) paw_json(['error'=>'Upload limited to once per 2 seconds'],429);
        paw_json($result);
    }
    if ($action === 'register' && $method === 'POST') {
        paw_auth($config['app_token']); $body = paw_body();
        $id = $body['installation_id'] ?? ''; $token = $body['fcm_token'] ?? '';
        if (!is_string($id) || !preg_match('/^[a-zA-Z0-9_-]{16,100}$/D',$id) ||
            !is_string($token) || strlen($token)<20 || strlen($token)>4096 || preg_match('/[\x00-\x20]/',$token)) {
            paw_json(['error'=>'Invalid phone registration'],400);
        }
        $result = paw_lock(function () use ($id,$token): array {
            $phones = paw_read(PAW_PRIVATE.'/phones.json');
            if (!isset($phones[$id]) && count($phones)>=5) return ['error'=>'Five-phone limit reached'];
            $phones[$id] = ['token'=>$token,'updated_at'=>time()];
            paw_write(PAW_PRIVATE.'/phones.json',$phones); return ['ok'=>true];
        });
        paw_json($result,isset($result['error']) ? 409 : 200);
    }
    if ($action === 'alert' && $method === 'POST') {
        $id = $_GET['device'] ?? '';
        if (!is_string($id) || !isset($config['device_tokens'][$id])) paw_json(['error'=>'Unauthorized'],401);
        paw_auth($config['device_tokens'][$id]); $body = paw_body();
        $kind = $body['kind'] ?? ''; $message = $body['message'] ?? '';
        if (!in_array($kind,['temperature_high','temperature_critical','temperature_normal'],true) ||
            !is_string($message) || strlen($message)<1 || strlen($message)>240 ||
            preg_match('/[\x00-\x1F\x7F]/',$message)) paw_json(['error'=>'Invalid alert'],400);
        $result = paw_lock(function () use ($id,$kind,$message,$config): array {
            $states = paw_read(PAW_PRIVATE.'/alerts.json'); $key = $id.':'.$kind;
            if (($states[$key]['attempted_at'] ?? 0)>time()-$config['alert_cooldown_seconds']) {
                return ['sent'=>0,'reason'=>'cooldown'];
            }
            // Save attempt before network I/O. Failed attempts have a 60-second retry limit.
            $states[$key]=['attempted_at'=>time()-$config['alert_cooldown_seconds']+60,
                'message'=>$message,'received_at'=>time()];
            paw_write(PAW_PRIVATE.'/alerts.json',$states);
            $result = paw_push($config,'PawPower '.($id==='tracer'?'Tracer':'Battery'),$message,$id,$kind);
            if ($result['sent']>0) $states[$key]['attempted_at']=time();
            $states[$key]['result']=$result;
            paw_write(PAW_PRIVATE.'/alerts.json',$states);
            return $result;
        });
        paw_json($result);
    }
    if ($action === 'test-push' && $method === 'POST') {
        paw_auth($config['admin_token']);
        $result = paw_lock(function () use ($config): array {
            $last = paw_read(PAW_PRIVATE.'/test-push.json');
            if (($last['attempted_at'] ?? 0)>time()-60) return ['sent'=>0,'reason'=>'cooldown'];
            paw_write(PAW_PRIVATE.'/test-push.json',['attempted_at'=>time()]);
            return paw_push($config,'PawPower test','The free-range electrons have a message for you.','server','test');
        });
        paw_json($result);
    }
    paw_json(['error'=>'Not found or wrong method'],404);
} catch (Throwable $e) {if($e instanceof PawSyncResponse)throw $e;
    error_log('PawPower backend: '.get_class($e));
    http_response_code(503); header('Content-Type: application/json');
    echo '{"error":"Server setup or upstream service unavailable"}';
}
