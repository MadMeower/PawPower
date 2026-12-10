<?php
declare(strict_types=1);
if(!defined('PAW_PRIVATE'))define('PAW_PRIVATE',(getenv('PAWPOWER_PRIVATE_DIR') ?: dirname(__DIR__).'/pawpower-private'));
ini_set('display_errors','0');
header('Cache-Control: no-store');header('X-Content-Type-Options: nosniff');
try {
    if(!function_exists('paw_json')){require PAW_PRIVATE.'/backend.php';}
    if(!function_exists('paw_tracer_validate')){require PAW_PRIVATE.'/tracer-control.php';}
    if (($_SERVER['HTTPS']??'')!=='on' && ($_SERVER['SERVER_PORT']??'')!=='443') paw_json(['error'=>'HTTPS required'],400);
    $method=$_SERVER['REQUEST_METHOD']??'';
    $device=isset($_GET['device']);
    if ($device && $_GET['device']!=='tracer') paw_json(['error'=>'Unauthorized'],401);
    if (!in_array($method,['GET','POST'],true) || ($device && $method!=='POST')) paw_json(['error'=>'Method not allowed'],405);
    $config=paw_config();paw_auth($device?$config['device_tokens']['tracer']:$config['app_token']);
    $body=null;
    if ($method==='POST') {
        $raw=($GLOBALS['paw_sync_context']['body'] ?? file_get_contents('php://input',false,null,0,4097));
        if ($raw===false || strlen($raw)>4096) paw_json(['error'=>'Request too large'],413);
        $body=json_decode($raw,true,16,JSON_THROW_ON_ERROR);
        if (!is_array($body)) throw new InvalidArgumentException();
    }
    $response=paw_lock(function()use($body,$device):array{
        $path=PAW_PRIVATE.'/tracer-control-state.json';
        [$code,$saved,$view]=paw_tracer_step(paw_read($path),$body,$device,time());
        paw_write($path,$saved);
        if($device)$view['shunt_soc']=paw_tracer_soc(paw_read(PAW_PRIVATE.'/history-pawpower-latest.json'),time());
        return [$code,$view];
    });
    paw_json($response[1],$response[0]);
} catch (JsonException|InvalidArgumentException $e) {paw_json(['error'=>'Invalid Tracer control; check ranges and stop/resume order'],400);}
catch(Throwable $e){if($e instanceof PawSyncResponse)throw $e;error_log('PawPower Tracer control: '.get_class($e));http_response_code(503);header('Content-Type: application/json');echo '{"error":"Tracer control unavailable"}';}
