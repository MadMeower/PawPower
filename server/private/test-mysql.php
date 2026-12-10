<?php
declare(strict_types=1);
// Run after migration, before activation. Uses temporary rows and rolls them back.
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
define('PAW_PRIVATE',__DIR__);require __DIR__.'/mysql-storage.php';
try{
    $config=__DIR__.'/database.pending.php';if(!is_file($config))$config=__DIR__.'/database.php';
    if(!is_file($config))throw new RuntimeException('Database configuration missing');
    $db=paw_mysql_connect(require $config);$key='storage-test-'.bin2hex(random_bytes(12)).'.json';
    $fixture=['name'=>'Donut 🐾','float'=>1.0,'missing'=>null,'enabled'=>false,'days'=>[['in'=>1.25,'out'=>0.0]]];
    $rolledBack=false;
    try{
        paw_storage_lock($db,static function()use($db,$key,$fixture):void{
            paw_storage_write($db,$key,$fixture);
            if(paw_storage_read($db,$key,[])!==$fixture)throw new RuntimeException('Round-trip mismatch');
            $fixture['float']=2.0;paw_storage_write($db,$key,$fixture);
            if(paw_storage_read($db,$key,[])!==$fixture)throw new RuntimeException('Update mismatch');
            throw new LogicException('Expected rollback');
        });
    }catch(LogicException $expected){$rolledBack=true;}
    if(!$rolledBack||paw_storage_read($db,$key,[])!==[])throw new RuntimeException('Rollback failed');
    echo "MySQL checks passed: prepared writes, updates, Unicode, numeric types, missing values and transaction rollback. No test rows retained.\n";
}catch(Throwable $error){fwrite(STDERR,'MySQL checks failed: '.get_class($error).". No credentials printed.\n");exit(1);}
