import fs from 'node:fs';
import assert from 'node:assert/strict';
import {createRequire} from 'node:module';
const require=createRequire(process.env.PAW_TEST_TOOLS_ANCHOR||import.meta.url);
const {PHP}=require('./test-tools/node_modules/@php-wasm/universal');
const {loadNodeRuntime}=require('./test-tools/node_modules/@php-wasm/node');
const php=new PHP(await loadNodeRuntime('8.4',{emscriptenOptions:{processId:17}}));
try{
 php.mkdir('/account');php.mkdir('/sites');php.mkdir('/account/pawpower-private');php.mkdir('/sites/pawpower.example');
 for(const part of ['public','private'])for(const name of fs.readdirSync(new URL('./'+part+'/',import.meta.url)))if(name.endsWith('.php')){
  let content=fs.readFileSync(new URL('./'+part+'/'+name,import.meta.url),'utf8');
  // Stub only outbound transport inside the fixture; no real Google requests.
  if(part==='private'&&name==='backend.php')content=content.replace('function paw_http(', 'function paw_http_real_unused(')+"\nfunction paw_http(string $url,array $headers,string $body):array{return [200,['name'=>'fixture-message']];}\n";
  php.writeFile((part==='private'?'/account/pawpower-private/':'/sites/pawpower.example/')+name,content);
 }
 const token='a'.repeat(40),tracer='b'.repeat(40),app='c'.repeat(40);
 php.writeFile('/account/pawpower-private/config.php',`<?php return ${"['device_tokens'=>['pawpower'=>'"+token+"','tracer'=>'"+tracer+"'],'app_token'=>'"+app+"','admin_token'=>'"+'d'.repeat(40)+"','push_enabled'=>false,'alert_cooldown_seconds'=>900]"};`);
 async function request({method='POST',device='pawpower',auth=token,body={},https=true,route='device-sync.php',action}={}){
  const data=JSON.stringify(body);
  const response=await php.run({code:`<?php define('PAW_PRIVATE','/account/pawpower-private'); $_GET=json_decode('${JSON.stringify({...(device?{device}:{}),...(action?{action}:{})})}',true); $_SERVER['HTTPS']='${https?'on':'off'}'; $_SERVER['SERVER_PORT']='${https?'443':'80'}'; $_SERVER['REQUEST_METHOD']='${method}'; $_SERVER['CONTENT_TYPE']='application/json'; $_SERVER['CONTENT_LENGTH']=${data.length}; $_SERVER['HTTP_AUTHORIZATION']='Bearer ${auth}'; require '/sites/pawpower.example/${route}';`,body:new TextEncoder().encode(data)});
  if(response.errors)throw Error(response.errors);
  return {status:response.httpStatusCode,data:JSON.parse(response.text)};
 }
 assert.equal((await request({method:'GET',auth:app})).status,401);
 assert.equal((await request({method:'GET',device:'tracer'})).status,401);
 assert.equal((await request({method:'GET',https:false})).status,400);
 assert.equal((await request({method:'PUT'})).status,405);
 assert.deepEqual((await request({method:'GET'})).data,{version:1,sync:true});
 assert.equal((await request({body:{version:1,operations:{'../api':{method:'POST',body:{}}}}})).status,400);
 assert.equal((await request({device:'tracer',auth:tracer,body:{version:1,operations:{preferences:{method:'GET',body:{}}}}})).status,400);
 const readings={battery_voltage:52,battery_current:2,battery_soc:75,battery_temperature_c:25};
 const response=await request({body:{version:1,operations:{
  upload:{method:'POST',body:{readings}},monitor:{method:'POST',body:{readings,equipment:{}}},
  history:{method:'POST',body:{readings,days:[]}},preferences:{method:'GET',body:{}},equipment:{method:'GET',body:{}},test:{method:'POST',body:{test:true}}
 }}});
 assert.equal(response.status,200);assert.equal(response.data.version,1);
 for(const key of ['upload','monitor','history','preferences','equipment','test'])assert.equal(response.data.results[key].status,200,key+': '+JSON.stringify(response.data.results[key]));
 assert.equal(response.data.results.test.data.reason,'push_disabled');
 assert.equal(response.data.results.history.data.logs_supported,true);
 const appRead=await request({route:'api.php',method:'GET',auth:app,action:'read'});assert.equal(appRead.data.devices.pawpower.readings.battery_soc,75);
 const partial=await request({body:{version:1,operations:{upload:{method:'POST',body:{readings:{battery_voltage:'bad'}}},equipment:{method:'GET',body:{}}}}});
 assert.equal(partial.data.results.upload.status,400);assert.equal(partial.data.results.equipment.status,200);
 const tracerReply=await request({device:'tracer',auth:tracer,body:{version:1,operations:{upload:{method:'POST',body:{readings:{solar_watts:500}}},equipment:{method:'GET',body:{}}}}});assert.equal(tracerReply.data.results.upload.status,200);assert.equal(tracerReply.data.results.equipment.status,200);
 const v=[1120,95,93,56.8,54,125,140,48,50.8,49,1,2,5,1,45,40,20,25];
 const report={boot:'0123456789abcdef',revision:1,saved:true,values:v,soc_limits:true,soc_limits_revision:0};
 let control=await request({body:{version:1,operations:{battery:{method:'POST',body:report}}}});assert.equal(control.data.results.battery.status,200);assert.equal(control.data.results.battery.data.command,null);
 const updated=[...v];updated[1]=96;
 const queued=await request({route:'battery-settings.php',device:null,auth:app,body:{boot:report.boot,revision:1,values:updated,soc_limits:true}});assert.equal(queued.status,200);
 control=await request({body:{version:1,operations:{battery:{method:'POST',body:report}}}});const command=control.data.results.battery.data.command;assert.match(command.id,/^[a-f0-9]{32}$/);
 control=await request({body:{version:1,operations:{battery:{method:'POST',body:{...report,revision:2,values:updated,ack:{id:command.id,applied:true}}}}}});assert.equal(control.data.results.battery.data.command,null);
 assert.equal((await request({route:'battery-settings.php',device:null,method:'GET',auth:app})).data.result,'Saved on shunt');
 const invalid=await request({body:{version:1,operations:{battery:{method:'POST',body:{...report,values:[1]}}}}});assert.equal(invalid.data.results.battery.status,400);
 await php.run({code:"<?php $cfg=require '/account/pawpower-private/config.php';$cfg['push_enabled']=true;file_put_contents('/account/pawpower-private/config.php','<?php return '.var_export($cfg,true).';');"});
 php.writeFile('/account/pawpower-private/phones.json',JSON.stringify({fixture:{token:'fixture_phone_token'}}));
 php.writeFile('/account/pawpower-private/firebase-service-account.json',JSON.stringify({type:'service_account',project_id:'paw-fixture',client_email:'fixture@example.invalid',private_key:'unused fixture'}));
 php.writeFile('/account/pawpower-private/oauth-cache.json',JSON.stringify({project_id:'paw-fixture',access_token:'fixture_oauth_token',expires_at:Math.floor(Date.now()/1000)+3600}));
 const delivered=await request({body:{version:1,operations:{test:{method:'POST',body:{test:true}}}}});assert.equal(delivered.data.results.test.status,200);assert.equal(delivered.data.results.test.data.sent,1);assert.equal(delivered.data.results.test.data.failed,0);
 const cooldown=await request({body:{version:1,operations:{test:{method:'POST',body:{test:true}}}}});assert.equal(cooldown.data.results.test.data.reason,'cooldown');
 const maintenance='/account/pawpower-private/storage-maintenance.flag';php.writeFile(maintenance,'');
 assert.equal((await request({method:'GET'})).status,503);assert.equal((await request({route:'api.php',method:'GET',auth:app,action:'read'})).status,503);
 await php.run({code:"<?php unlink('/account/pawpower-private/storage-maintenance.flag');"});assert.equal((await request({method:'GET'})).status,200);
 const keyChecks=await php.run({code:`<?php define('PAW_PRIVATE','/account/pawpower-private');require '/account/pawpower-private/mysql-storage.php';if(paw_storage_key('/account/pawpower-private/firebase-service-account.json')!==null)throw new Exception('Signing key must remain a file');foreach(['/tmp/latest.json','/account/pawpower-private/../latest.json','/account/pawpower-private/config.php'] as $bad){try{paw_storage_key($bad);throw new LogicException('Expected invalid path');}catch(InvalidArgumentException $ok){}}echo 'Storage boundaries passed';`});assert.match(keyChecks.text,/Storage boundaries passed/);
 console.log('Sync endpoint tests passed: authentication, isolation, batch writes, app reads, partial failure, mocked notification delivery/cooldown, non-sibling directories and Tracer.');
}finally{php.exit();}
