<?php
declare(strict_types=1);
function paw_tracer_validate(mixed $v): array {
 if(!is_array($v)||!array_is_list($v)||count($v)!==6)throw new InvalidArgumentException('Six values required');
 $lo=[0,40,40,1,0,0];$hi=[4,60,60,100,99,1];
 foreach($v as $i=>$n)if((!is_int($n)&&!is_float($n))||!is_finite((float)$n)||$n<$lo[$i]||$n>$hi[$i]||
  abs($n*10-round($n*10))>0.001)throw new InvalidArgumentException('Invalid relay setting');
 if(floor($v[0])!=$v[0]||floor($v[5])!=$v[5]||$v[1]<$v[2]+0.5||$v[3]<$v[4]+1)
  throw new InvalidArgumentException('Check modes and stop/resume separation');
 return $v;
}
function paw_tracer_step(array $saved, ?array $body, bool $device, int $now): array {
    $pending=$saved['pending']??null;
    if ($pending && $pending['expires_at']<=$now) {$pending=null;$saved['result']='Expired without device confirmation';}
    if ($device) {
        if (!is_array($body) || !is_string($body['boot']??null) || !preg_match('/^[a-f0-9]{16}$/D',$body['boot']) ||
            !is_int($body['revision']??null) || $body['revision']<0 || $body['revision']>4294967295 ||
            !is_bool($body['saved']??null)) throw new InvalidArgumentException('Invalid device state');
        $values=paw_tracer_validate($body['values']??null);
        $old=$saved['device']??null;
        if ($pending) {
            $ack=$body['ack']??null;
            if (is_array($ack) && ($ack['id']??'')===$pending['id']) {
                $matches=true;foreach($values as $i=>$n)if(abs($n-$pending['values'][$i])>0.0006)$matches=false;
                $saved['result']=($ack['applied']??false)===true && $body['saved'] && $matches &&
                    $body['boot']===$pending['boot'] && $body['revision']===$pending['revision']+1
                    ?'Saved on Tracer':'Device rejected change; reload settings';
                $pending=null;
            } elseif ($body['boot']!==$pending['boot'] || $body['revision']!==$pending['revision']) {
                $pending=null;$saved['result']='Device restarted or settings changed; request cancelled';
            }
        }
        $saved['device']=['boot'=>$body['boot'],'revision'=>$body['revision'],'saved'=>$body['saved'],
            'values'=>$values,'status'=>paw_tracer_status($body['status']??null),'received_at'=>$now];
    } elseif ($body!==null) {
        $current=$saved['device']??null;
        if (!$current || $current['received_at']<$now-90) return [409,$saved,['error'=>'Tracer is offline; reload when connected']];
        if ($pending || ($body['boot']??null)!==$current['boot'] || ($body['revision']??null)!==$current['revision'])
            return [409,$saved,['error'=>'Settings changed or a request is pending. Reload first']];
        $values=paw_tracer_validate($body['values']??null);
        if ($current['saved'] && $values==$current['values']) {$saved['pending']=null;$saved['result']='Already saved on Tracer';$saved['server_time']=$now;return [200,$saved,$saved];}
        if ($current['revision']>=4294967295) throw new InvalidArgumentException('Revision exhausted');
        $pending=['id'=>bin2hex(random_bytes(16)),'boot'=>$current['boot'],'revision'=>$current['revision'],
            'values'=>$values,'expires_at'=>$now+120];
        $saved['result']='Queued; waiting for Tracer confirmation';
    }
    $saved['pending']=$pending;
    $view=$saved;$view['server_time']=$now;
    if ($device) $view=['command'=>$pending,'server_time'=>$now];
    return [200,$saved,$view];
}

function paw_tracer_status(mixed $s): array {
 if(!is_array($s)||!is_string($s['message']??null)||strlen($s['message'])>200||
  !is_int($s['state']??null)||$s['state']<0||$s['state']>8||
  (!is_null($s['connected']??null)&&!is_bool($s['connected']))||
  !is_int($s['exception']??null)||$s['exception']<0||$s['exception']>255)throw new InvalidArgumentException('Invalid control status');
 foreach(['soc','soc_age'] as $key){
  $v=$s[$key]??null;
  if($v!==null&&((!is_int($v)&&!is_float($v))||!is_finite((float)$v)||$v<0||$v>($key==='soc'?100:90)))
   throw new InvalidArgumentException('Invalid SOC status');
 }
 return array_intersect_key($s,array_flip(['message','state','connected','soc','soc_age','exception']));
}
function paw_tracer_soc(array $latest,int $now): array {
 $v=$latest['values']['battery_soc']??null;$at=$latest['time']??null;
 if((!is_int($v)&&!is_float($v))||!is_finite((float)$v)||$v<0||$v>100||
  !is_int($at)||$at>$now||$now-$at>90)return ['value'=>null,'age'=>null];
 return ['value'=>$v,'age'=>$now-$at];
}
