<?php
namespace LX;

// Each company stays under its own write lock. A site lock lets migration and
// recovery take a consistent snapshot across the staff registry and all vaults.
function baseDir(string $path):string {
    return basename(dirname($path))==='companies'?dirname($path,2):$path;
}
function gate(string $base,bool $exclusive=false) {
    $lock=fopen($base.'/storage.lock','c');
    if (!$lock || !flock($lock,$exclusive?LOCK_EX:LOCK_SH)) throw new \RuntimeException('Maintenance indisponible.');
    clearstatcache();
    return $lock;
}
function generation(string $base):string {
    $name=$base.'/mysql.enabled';
    if (!is_file($name)) return '';
    $id=trim(file_get_contents($name));
    if (!preg_match('/^[a-f0-9]{16}$/D',$id)) throw new \RuntimeException('Stockage SQL non identifié.');
    return $id;
}
function privateWrite(string $path,string $value):void {
    $file=tempnam(dirname($path),'lx-');
    if (!$file || !chmod($file,0600) || file_put_contents($file,$value)!==strlen($value) || !rename($file,$path))
        throw new \RuntimeException('Écriture privée impossible.');
}

final class Records {
    private static array $connections=[];
    public function __construct(private \PDO $pdo,private string $table) {
        if (!preg_match('/^[A-Za-z0-9_]{1,64}$/D',$table)) throw new \RuntimeException('Préfixe invalide.');
        $this->pdo->setAttribute(\PDO::ATTR_ERRMODE,\PDO::ERRMODE_EXCEPTION);
    }
    public static function connect(string $base):self {
        if (isset(self::$connections[$base])) return self::$connections[$base];
        $file=dirname($base).'/public_html/configuration.php';
        if (!class_exists('JConfig',false)) {
            if (!is_file($file)) throw new \RuntimeException('Configuration Joomla absente.');
            if (!defined('_JEXEC')) define('_JEXEC',1);
            require_once $file;
        }
        $c=new \JConfig();
        if (!in_array($c->dbtype,['mysql','mysqli','pdomysql'],true) || !empty($c->dbencryption))
            throw new \RuntimeException('Connexion MySQL locale requise.');
        $host=$c->host;
        if (!preg_match('/^(localhost|127\.0\.0\.1)(?::([0-9]+))?$/D',$host,$m))
            throw new \RuntimeException('Hôte MySQL distant non configuré.');
        $dsn='mysql:host='.$m[1].';port='.($m[2]??3306).';dbname='.$c->db.';charset=utf8mb4';
        $pdo=new \PDO($dsn,$c->user,$c->password,[\PDO::ATTR_EMULATE_PREPARES=>false,\PDO::ATTR_TIMEOUT=>5]);
        return self::$connections[$base]=new self($pdo,$c->dbprefix.'lx_records');
    }
    public function install():void {
        $mysql=$this->pdo->getAttribute(\PDO::ATTR_DRIVER_NAME)==='mysql';
        $this->pdo->exec("CREATE TABLE IF NOT EXISTS $this->table (
          generation CHAR(16) NOT NULL, tenant VARCHAR(40) NOT NULL, bucket VARCHAR(24) NOT NULL,
          item VARCHAR(96) NOT NULL, payload MEDIUMBLOB NOT NULL,
          PRIMARY KEY(generation,tenant,bucket,item))".($mysql?' ENGINE=InnoDB DEFAULT CHARSET=ascii COLLATE=ascii_bin':''));
        if ($mysql) {
            $stmt=$this->pdo->prepare('SELECT ENGINE FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name=?');
            $stmt->execute([$this->table]);
            check($stmt->fetchColumn()==='InnoDB','La table de gestion doit être transactionnelle.');
        }
    }
    // Preserve associative keys and insertion order, one row per job, person,
    // customer, message, audit event or product, one header for scalar fields.
    private static function rows(array $state):array {
        $rows=[];$header=[];
        foreach ($state as $key=>$value) {
            if (is_array($value) && $key!=='config') {
                $header[$key]=['keys'=>array_keys($value)];
                foreach ($value as $k=>$record) $rows[$key][(string)$k]=json_encode($record,JSON_THROW_ON_ERROR|JSON_PRESERVE_ZERO_FRACTION);
            } else $header[$key]=['value'=>$value];
        }
        $rows['_']['root']=json_encode($header,JSON_THROW_ON_ERROR|JSON_PRESERVE_ZERO_FRACTION);
        return $rows;
    }
    public function read(string $id,string $tenant):array {
        $q=$this->pdo->prepare("SELECT bucket,item,payload FROM $this->table WHERE generation=? AND tenant=?");
        $q->execute([$id,$tenant]);$rows=[];
        while ($r=$q->fetch(\PDO::FETCH_NUM)) $rows[$r[0]][$r[1]]=json_decode($r[2],true,512,JSON_THROW_ON_ERROR);
        if (!isset($rows['_']['root'])) throw new \RuntimeException('Registre SQL absent.');
        $state=[];
        foreach ($rows['_']['root'] as $k=>$layout) {
            if (array_key_exists('value',$layout)) {$state[$k]=$layout['value'];continue;}
            $state[$k]=[];
            foreach ($layout['keys'] as $key) {
                if (!array_key_exists($key,$rows[$k]??[])) throw new \RuntimeException('Registre SQL incomplet.');
                $state[$k][$key]=$rows[$k][$key];
            }
        }
        return $state;
    }
    private function sync(string $id,string $tenant,array $state,?array $before):void {
        $old=$before===null?[]:self::rows($before);
        $new=self::rows($state);
        $delete=$this->pdo->prepare("DELETE FROM $this->table WHERE generation=? AND tenant=? AND bucket=? AND item=?");
        $insert=$this->pdo->prepare("INSERT INTO $this->table (generation,tenant,bucket,item,payload) VALUES (?,?,?,?,?)");
        foreach ($old as $k=>$items) foreach ($items as $key=>$bytes)
            if (($new[$k][$key]??null)!==$bytes) $delete->execute([$id,$tenant,$k,$key]);
        foreach ($new as $k=>$items) foreach ($items as $key=>$bytes)
            if (($old[$k][$key]??null)!==$bytes) $insert->execute([$id,$tenant,$k,$key,$bytes]);
    }
    public function save(string $id,string $tenant,array $state,?array $before):void {
        $this->pdo->beginTransaction();
        try {
            $this->sync($id,$tenant,$state,$before);
            $this->pdo->commit();
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $e;
        }
    }
    // A restore rehearsal uses a different generation and rolls back all inserts.
    public function import(array $states,bool $rehearse):string {
        $id=bin2hex(random_bytes(8));
        $this->pdo->beginTransaction();
        try {
            foreach ($states as $tenant=>$s) {
                $this->sync($id,$tenant,$s,null);
                check($this->read($id,$tenant)===$s,'La copie SQL diffère des données de départ.');
            }
            if ($rehearse) $this->pdo->rollBack(); else $this->pdo->commit();
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $e;
        }
        return $id;
    }
}

function tenantKey(string $dir):string {
    return $dir===baseDir($dir)?'main':basename($dir);
}
function existsCompany(string $dir):bool {
    return !is_link($dir) && is_dir($dir) && (is_file($dir.'/data.json') || is_file($dir.'/company.ready'));
}
function loadState(string $base,string $key,string $path):?array {
    $id=generation($base);
    if ($id!=='') return Records::connect($base)->read($id,$key);
    return is_file($path)?json_decode(file_get_contents($path),true,512,JSON_THROW_ON_ERROR):null;
}
function saveState(string $base,string $key,string $path,array $s,?array $before):void {
    $id=generation($base);
    $old=$before['products']??[];$new=$s['products']??[];
    // Withdraw before hiding. Publish only after the data transaction succeeds.
    if($old!==$new)syncPhotoCache($base,$key,$old,$new,false);
    if ($id==='')persist(dirname($path),$path,$s);
    else Records::connect($base)->save($id,$key,$s,$before);
    if($old!==$new)syncPhotoCache($base,$key,$old,$new,true);
}
