<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
define('PAW_PRIVATE',__DIR__);require __DIR__.'/mysql-storage.php';
$mode=$argv[1]??'--check';
if(!in_array($mode,['--check','--import','--verify','--pause','--resume','--export'],true)){fwrite(STDERR,"Use --check, --pause, --import, --verify, --export or --resume\n");exit(1);}
try{
    $flag=__DIR__.'/storage-maintenance.flag';
    if($mode==='--pause'){$handle=fopen($flag,'c');if(!$handle)throw new RuntimeException('Cannot pause');chmod($flag,0600);fclose($handle);echo "Server storage paused. Device retries remain safe.\n";exit;}
    if($mode==='--resume'){if(is_file($flag)&&!unlink($flag))throw new RuntimeException('Cannot resume');echo "Server storage resumed.\n";exit;}
    if(in_array($mode,['--import','--verify','--export'],true)&&!is_file($flag))throw new RuntimeException('Pause storage before migration');
    // Preparing credentials does not enable MySQL for the web application.
    $config=$mode==='--export'&&is_file(__DIR__.'/database.php')?__DIR__.'/database.php':__DIR__.'/database.pending.php';if(!is_file($config))throw new RuntimeException('Create private/database.pending.php from the example first');
    if($mode==='--import'&&is_file(__DIR__.'/database.php'))throw new RuntimeException('MySQL is already active; refusing to import stale JSON');
    $db=paw_mysql_connect(require $config);
    if($mode==='--check'){
        echo 'MySQL connection ready. Source JSON files: '.count(array_filter(glob(__DIR__.'/*.json')?:[],static fn($p)=>basename($p)!=='firebase-service-account.json'))."\n";exit;
    }
    if($mode==='--export'){
        $destination=__DIR__.'/mysql-export-'.gmdate('Ymd-His').'-'.bin2hex(random_bytes(4));
        if(!mkdir($destination,0700))throw new RuntimeException('Cannot create export');
        $count=paw_storage_lock($db,static function()use($db,$destination):int{
            $rows=$db->query('SELECT state_key, value_json FROM paw_state ORDER BY state_key');$count=0;
            while($row=$rows->fetch(PDO::FETCH_ASSOC)){
                $key=paw_storage_key(PAW_PRIVATE.'/'.$row['state_key']);if($key===null)throw new RuntimeException('Protected export key');
                $value=json_decode($row['value_json'],true,32,JSON_THROW_ON_ERROR);if(!is_array($value))throw new RuntimeException('Invalid database record');
                $handle=fopen($destination.'/'.$key,'x');if(!$handle)throw new RuntimeException('Cannot write export');chmod($destination.'/'.$key,0600);
                try{$bytes=json_encode($value,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES|JSON_PRESERVE_ZERO_FRACTION);if(fwrite($handle,$bytes)!==strlen($bytes))throw new RuntimeException('Export write failed');}finally{fclose($handle);}$count++;
            }return $count;
        });echo 'Exported '.$count.' records into '.basename($destination).". Keep private.\n";exit;
    }
    // Pause device uploads and put the site in maintenance mode before import.
    $lock=fopen(__DIR__.'/state.lock','c');if(!$lock||!flock($lock,LOCK_EX))throw new RuntimeException('Cannot lock source storage');
    try{
        if($mode==='--import')foreach(explode(';',(string)file_get_contents(__DIR__.'/mysql-schema.sql'))as$sql)if(trim($sql)!=='')$db->exec($sql);
        $db->beginTransaction();$db->query('SELECT id FROM paw_mutex WHERE id = 1 FOR UPDATE')->fetchColumn();
        if($mode==='--import' && (int)$db->query('SELECT COUNT(*) FROM paw_state')->fetchColumn()!==0)throw new RuntimeException('Destination is not empty; refusing to overwrite it');
        $count=0;
        foreach(glob(__DIR__.'/*.json')?:[]as$file){
            $key=paw_storage_key($file);if($key===null)continue;
            $value=json_decode((string)file_get_contents($file),true,32,JSON_THROW_ON_ERROR);if(!is_array($value))throw new RuntimeException('Invalid source JSON');
            if($mode==='--import')paw_storage_write($db,$key,$value);
            if(paw_storage_read($db,$key,[])!==$value)throw new RuntimeException('Migration comparison failed');$count++;
        }
        if($mode==='--verify' && (int)$db->query('SELECT COUNT(*) FROM paw_state')->fetchColumn()!==$count)throw new RuntimeException('Migration record count differs');
        $db->commit();echo ($mode==='--import'?'Imported and verified ':'Verified ').$count." state records. Source files preserved.\n";
        echo "Activate only while traffic is stopped: rename database.pending.php to database.php.\n";
    }finally{if($db->inTransaction())$db->rollBack();flock($lock,LOCK_UN);fclose($lock);}
}catch(Throwable $error){
    // Do not print driver messages: they can include account/host information.
    fwrite(STDERR,'Migration stopped: '.get_class($error).". Check prerequisites and private server logs; original JSON files were not deleted.\n");exit(1);
}
