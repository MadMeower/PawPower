<?php
declare(strict_types=1);
// Internal dispatch shares the existing authenticated route implementations.
// No request may choose a filename, host, URL, authorization header or device token.
final class PawSyncResponse extends RuntimeException {
    public function __construct(public array $body, public int $status) { parent::__construct('Internal response'); }
}
function paw_sync_dispatch(string $name,string $device,array $operation,?string $publicDirectory=null): array {
    if($publicDirectory===null){
        $entry=$_SERVER['SCRIPT_FILENAME']??'';
        if(!is_string($entry)||basename($entry)!=='device-sync.php')throw new RuntimeException('Website directory unavailable');
        $publicDirectory=dirname($entry);
    }
    $routes=['upload'=>'api.php','monitor'=>'device-monitor.php','history'=>'history.php','battery'=>$device==='pawpower'?'battery-settings.php':'tracer-control.php',
        'preferences'=>'notification-preferences.php','equipment'=>'equipment-preferences.php','test'=>'device-test.php'];
    if(!isset($routes[$name]) || ($name==='preferences'&&$device!=='pawpower'))
        return ['status'=>400,'data'=>['error'=>'Unsupported operation']];
    $oldGet=$_GET;$oldServer=$_SERVER;$prior=$GLOBALS['paw_sync_context']??null;
    $GLOBALS['paw_sync_context']=['body'=>json_encode($operation['body'],JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES)];
    $_GET=['device'=>$device];if($name==='upload')$_GET['action']='upload';$_SERVER['REQUEST_METHOD']=$operation['method'];
    $_SERVER['CONTENT_TYPE']='application/json';$_SERVER['CONTENT_LENGTH']=strlen($GLOBALS['paw_sync_context']['body']);
    $level=ob_get_level();ob_start();
    try {
        require $publicDirectory.'/'.$routes[$name];
        return ['status'=>503,'data'=>['error'=>'Operation unavailable']];
    } catch(PawSyncResponse $response) {
        // Existing device-local interfaces have a 2 KiB result limit.
        $encoded=json_encode($response->body,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES);
        if(strlen($encoded)>1980)return ['status'=>502,'data'=>['error'=>'Response too large']];
        return ['status'=>$response->status,'data'=>$response->body];
    } finally {while(ob_get_level()>$level)ob_end_clean();$_GET=$oldGet;$_SERVER=$oldServer;if($prior===null)unset($GLOBALS['paw_sync_context']);else $GLOBALS['paw_sync_context']=$prior;}
}
function paw_sync_validate(array $body,string $device): array {
    if(($body['version']??null)!==1 || !isset($body['operations']) || !is_array($body['operations']) ||
       !$body['operations'] || array_is_list($body['operations']) || count($body['operations'])>7)
        throw new InvalidArgumentException('Invalid sync envelope');
    foreach($body['operations'] as$name=>$operation){
        if(!in_array($name,['upload','monitor','history','battery','preferences','equipment','test'],true) ||
           ($name==='preferences'&&$device!=='pawpower') || !is_array($operation) ||
           !in_array($operation['method']??null,['GET','POST'],true) || !is_array($operation['body']??null) ||
           ($operation['method']==='GET'&&!in_array($name,['preferences','equipment'],true)))
            throw new InvalidArgumentException('Invalid operation');
        $limit=match($name){'history'=>12288,'monitor'=>8192,'upload'=>8192,default=>4096};
        if(strlen(json_encode($operation['body'],JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES))>$limit)
            throw new InvalidArgumentException('Operation too large');
    }
    return $body['operations'];
}
