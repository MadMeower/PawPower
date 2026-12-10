<?php
function check(bool $ok,string $why):void{if(!$ok)throw new RuntimeException($why);}
$v=[0,56.8,54,100,95,1];
$report=['boot'=>'0123456789abcdef','revision'=>0,'saved'=>false,'values'=>$v,
 'status'=>['message'=>'Control disabled; relay left unchanged','state'=>0,'connected'=>null,'soc'=>null,'soc_age'=>null,'exception'=>0]];
[$code,$s,$view]=paw_tracer_step([],$report,true,1000);
check($code===200&&$view['command']===null,'First device report cannot enable control');
$update=['boot'=>$report['boot'],'revision'=>0,'values'=>$v];$update['values'][0]=4;
[$code,$s]=paw_tracer_step($s,$update,false,1001);$id=$s['pending']['id'];
check($code===200&&$id!==null,'App queues SOC config');
[$code]=paw_tracer_step($s,$update,false,1002);check($code===409,'Concurrent settings rejected');
[$code,$s,$view]=paw_tracer_step($s,$report,true,1030);
check($view['command']['id']===$id,'Same command stays queued until device ack');
$report['values']=$update['values'];$report['revision']=1;$report['saved']=true;$report['ack']=['id'=>$id,'applied'=>true];
[$code,$s]=paw_tracer_step($s,$report,true,1060);
check($s['pending']===null&&$s['result']==='Saved on Tracer','Durable device ack required');
$update['revision']=1;$update['values'][1]=57;
[$code,$s]=paw_tracer_step($s,$update,false,1061);
$report['boot']='fedcba9876543210';
[$code,$s]=paw_tracer_step($s,$report,true,1090);check($s['pending']===null,'Reboot invalidates old command');
$update['boot']=$report['boot'];[$code,$s]=paw_tracer_step($s,$update,false,1091);
[$code,$s]=paw_tracer_step($s,null,false,1211);check($s['pending']===null,'Command expires');
[$code]=paw_tracer_step($s,$update,false,1300);check($code===409,'Offline device cannot accept remote changes');
foreach([[3,54.4,54,100,95,1],[3,56.8,54,95,95,1],[1.5,56.8,54,100,95,1],[3,56.8,54,100,95,0.5]] as $bad){
 try{paw_tracer_validate($bad);throw new RuntimeException('Expected rejection');}catch(InvalidArgumentException $e){}
}
check(paw_tracer_soc(['time'=>1000,'values'=>['battery_soc'=>98]],1030)===['value'=>98,'age'=>30],'Fresh Wonvon SOC offered to Tracer');
foreach([['time'=>900,'values'=>['battery_soc'=>98]],['time'=>1100,'values'=>['battery_soc'=>98]],['time'=>1000,'values'=>['battery_soc'=>null]],['time'=>1000,'values'=>['battery_soc'=>101]]]as $bad)
 check(paw_tracer_soc($bad,1030)===['value'=>null,'age'=>null],'Stale, future, missing, invalid SOC never used');
echo "Tracer control state-machine tests passed\n";
