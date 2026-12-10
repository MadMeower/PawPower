<?php
declare(strict_types=1);
// Credentials stay in private/database.php. Missing configuration retains JSON
// storage; a configured database failure NEVER silently falls back to JSON.
function paw_mysql_connect(array $config): PDO {
    $host=$config['host']??'localhost';$port=$config['port']??3306;$name=$config['database']??'';
    if(!is_string($host)||!preg_match('/^[A-Za-z0-9_.:-]+$/D',$host)||!is_int($port)||$port<1||$port>65535||
       !is_string($name)||!preg_match('/^[A-Za-z0-9_]+$/D',$name)||!is_string($config['user']??null)||!is_string($config['password']??null))
        throw new RuntimeException('Invalid database configuration');
    return new PDO("mysql:host=$host;port=$port;dbname=$name;charset=utf8mb4",$config['user'],$config['password'],[
        PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false,PDO::ATTR_TIMEOUT=>5]);
}
function paw_storage_db(): ?PDO {
    static $checked=false,$connection=null;
    if(!$checked){$path=PAW_PRIVATE.'/database.php';if(is_file($path))$connection=paw_mysql_connect(require $path);$checked=true;}
    return $connection;
}
function paw_storage_key(string $path): ?string {
    // The service-account signing key remains a private file, never a DB record.
    if($path===PAW_PRIVATE.'/firebase-service-account.json')return null;
    if(dirname($path)!==PAW_PRIVATE || !preg_match('/^[A-Za-z0-9_.-]+\.json$/D',basename($path)) || strlen(basename($path))>191)
        throw new InvalidArgumentException('Invalid storage path');
    return basename($path);
}
function paw_storage_read(PDO $db,string $key,array $fallback): array {
    $query=$db->prepare('SELECT value_json FROM paw_state WHERE state_key = ?');$query->execute([$key]);$value=$query->fetchColumn();
    if($value===false)return $fallback;
    $decoded=json_decode($value,true,32,JSON_THROW_ON_ERROR);if(!is_array($decoded))throw new RuntimeException('Invalid stored data');return $decoded;
}
function paw_storage_write(PDO $db,string $key,array $value): void {
    $query=$db->prepare('INSERT INTO paw_state (state_key, value_json) VALUES (?, ?) ON DUPLICATE KEY UPDATE value_json = VALUES(value_json)');
    $query->execute([$key,json_encode($value,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES|JSON_PRESERVE_ZERO_FRACTION)]);
}
function paw_storage_lock(PDO $db,callable $fn): mixed {
    // Preserve the existing global read/modify/write semantics across web workers.
    if($db->inTransaction())throw new RuntimeException('Nested storage transaction');
    $db->beginTransaction();
    try{
        if($db->query('SELECT id FROM paw_mutex WHERE id = 1 FOR UPDATE')->fetchColumn()===false)throw new RuntimeException('Database schema missing');
        $result=$fn();$db->commit();return $result;
    }catch(Throwable $error){if($db->inTransaction())$db->rollBack();throw $error;}
}
function paw_storage_glob(string $pattern): array {
    $db=paw_storage_db();if(!$db)return glob($pattern)?:[];
    if(dirname($pattern)!==PAW_PRIVATE || !preg_match('/^[A-Za-z0-9_.?*-]+\.json$/D',basename($pattern)))throw new InvalidArgumentException('Invalid storage pattern');
    $like='';foreach(str_split(basename($pattern))as$character)$like.=match($character){'*'=>'%','?'=>'_','%','_','!'=>'!'.$character,default=>$character};
    $query=$db->prepare("SELECT state_key FROM paw_state WHERE state_key LIKE ? ESCAPE '!' ORDER BY state_key");$query->execute([$like]);
    return array_map(static fn($key)=>PAW_PRIVATE.'/'.$key,$query->fetchAll(PDO::FETCH_COLUMN));
}
function paw_storage_delete(string $path): void {
    $db=paw_storage_db();if(!$db){if(is_file($path)&&!unlink($path))throw new RuntimeException('Storage delete failed');return;}
    $key=paw_storage_key($path);if($key===null)throw new InvalidArgumentException('Protected storage file');
    $query=$db->prepare('DELETE FROM paw_state WHERE state_key = ?');$query->execute([$key]);
}
