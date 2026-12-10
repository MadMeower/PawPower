<?php
declare(strict_types=1);
if(!defined('PAW_PRIVATE'))define('PAW_PRIVATE',(getenv('PAWPOWER_PRIVATE_DIR') ?: dirname(__DIR__).'/pawpower-private'));
ini_set('display_errors','0');header('Cache-Control: no-store');header('X-Content-Type-Options: nosniff');
try{
    require_once PAW_PRIVATE.'/backend.php';require_once PAW_PRIVATE.'/device-sync.php';
    if(($_SERVER['HTTPS']??'')!=='on'&&($_SERVER['SERVER_PORT']??'')!=='443')paw_json(['error'=>'HTTPS required'],400);
    $method=$_SERVER['REQUEST_METHOD']??'';
    if(!in_array($method,['GET','POST'],true)){header('Allow: GET, POST');paw_json(['error'=>'Method not allowed'],405);}
    $device=$_GET['device']??'';$config=paw_config();
    if(!is_string($device)||!in_array($device,['pawpower','tracer'],true)||!isset($config['device_tokens'][$device]))paw_json(['error'=>'Unauthorized'],401);
    paw_auth($config['device_tokens'][$device]);
    if($method==='GET')paw_json(['version'=>1,'sync'=>true]);
    if(strtolower(trim(explode(';',$_SERVER['CONTENT_TYPE']??'')[0]))!=='application/json')paw_json(['error'=>'Use application/json'],415);
    if((int)($_SERVER['CONTENT_LENGTH']??0)>24576)paw_json(['error'=>'Request too large'],413);
    $raw=file_get_contents('php://input',false,null,0,24577);
    if($raw===false||strlen($raw)>24576)paw_json(['error'=>'Request too large'],413);
    $body=json_decode($raw,true,32,JSON_THROW_ON_ERROR);
    if(!is_array($body))throw new InvalidArgumentException();
    $operations=paw_sync_validate($body,$device);$results=[];
    // A failed section never rolls back acknowledgements or suppresses later sections.
    foreach($operations as$name=>$operation){
        try{$results[$name]=paw_sync_dispatch($name,$device,$operation,__DIR__);}
        catch(Throwable $error){error_log('PawPower sync operation: '.get_class($error));$results[$name]=['status'=>503,'data'=>['error'=>'Operation unavailable']];}
    }
    paw_json(['version'=>1,'results'=>$results]);
}catch(JsonException|InvalidArgumentException $error){paw_json(['error'=>'Invalid sync request'],400);}
catch(Throwable $error){error_log('PawPower sync: '.get_class($error));paw_json(['error'=>'Sync unavailable'],503);}
