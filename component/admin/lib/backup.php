<?php
namespace LX;
require_once __DIR__.'/database.php';
require_once __DIR__.'/photos.php';

// An immutable encrypted object is shared by every backup that references it.
// Keep the equipment directory alongside the .lxb files when exporting backups.
function backupPhotos(string $base,array $states,string $key,bool $write=false,?string $restore=null):void {
    $seen=[];$folder=$base.'/backups/equipment';
    foreach($states as $s)foreach($s['products']??[] as $p)foreach($p['photos']??[] as $name){
        photoFile($name);
        if(isset($seen[$name]))continue;
        $seen[$name]=true;
        $archive=$folder.'/'.$name.'.lxp';
        $aad='LX-photo-v1/'.$name;
        if($write){
            $file=$base.'/equipment/'.$name;
            check(!is_link($file) && is_file($file) && hash_file('sha256',$file)===substr($name,0,64),'Photo d’équipement manquante ou endommagée.');
            photoFolder($folder);
            if(!is_file($archive)){
                $iv=random_bytes(12);
                $bytes=openssl_encrypt(file_get_contents($file),'aes-256-gcm',$key,OPENSSL_RAW_DATA,$iv,$tag,$aad);
                check($bytes!==false,'Échec de sauvegarde de la photo.');
                privateWrite($archive,$iv.$tag.$bytes);
            }
        }
        check(is_file($archive) && !is_link($archive) && filesize($archive)>28,'Archive de photo introuvable.');
        $raw=file_get_contents($archive);
        $plain=openssl_decrypt(substr($raw,28),'aes-256-gcm',$key,OPENSSL_RAW_DATA,substr($raw,0,12),substr($raw,12,16),$aad);
        check($plain!==false && hash('sha256',$plain)===substr($name,0,64),'Archive de photo invalide.');
        if($restore!==null)storePhoto($restore,$plain,pathinfo($name,PATHINFO_EXTENSION));
    }
}

function locations(string $base):array {
    $paths=['main'=>$base];
    foreach (glob($base.'/companies/*',GLOB_ONLYDIR)?:[] as $path) {
        $id=basename($path);
        if (preg_match('/^[a-f0-9]{32}$/D',$id) && existsCompany($path)) $paths[$id]=$path;
    }
    return $paths;
}
function snapshot(string $base):array {
    $states=['staff'=>loadState($base,'staff',$base.'/access.json')??['people'=>[],'limits'=>[]]];
    $files=[];
    foreach (locations($base) as $tenant=>$dir) {
        $s=loadState($base,$tenant,$dir.'/data.json');
        check(isset($s['config'],$s['products'],$s['jobs'],$s['customers'],$s['version']),'Espace incomplet, sauvegarde interrompue.');
        $states[$tenant]=$s;
        foreach ($s['jobs'] as $job) foreach ($job['proofs']??[] as $items) foreach ($items as $proof) {
            $file=proofFilename($proof['hash']);
            $source=$dir.'/'.$file;
            check(is_file($source) && !is_link($source) && hash_file('sha256',$source)===$proof['hash'],'Photo absente ou endommagée.');
            $files[$tenant][$file]=base64_encode(file_get_contents($source));
        }
        foreach (['Square','Channels','Places','DemoPlaces'] as $vault) (new Vault($dir,$vault))->read();
        foreach (['square.key','square.bin','channels.key','channels.bin','places.key','places.bin','demoplaces.key','demoplaces.bin','settings.php','demo-letterhead.json'] as $name)
            if (is_file($dir.'/'.$name)) $files[$tenant][$name]=base64_encode(file_get_contents($dir.'/'.$name));
    }
    foreach ($states['staff']['people'] as $p)
        check(empty($p['company']) || isset($states[$p['company']]),'Espace de travail manquant.');
    return ['format'=>1,'at'=>time(),'states'=>$states,'files'=>$files];
}
function readBackup(string $base,string $name):array {
    check((bool)preg_match('/^(before-sql-[a-f0-9]{12}|day-\d{4}-\d{2}-\d{2}|manual-[a-f0-9]{12})\.lxb$/D',$name),'Sauvegarde inconnue.');
    $path=$base.'/backups/'.$name;
    check(is_file($path) && !is_link($path) && is_file($base.'/recovery.key'),'Archive ou clé absente.');
    $raw=file_get_contents($path);$key=file_get_contents($base.'/recovery.key');
    check(strlen($raw)>28 && strlen($key)===32,'Archive ou clé incomplète.');
    $plain=openssl_decrypt(substr($raw,28),'aes-256-gcm',$key,OPENSSL_RAW_DATA,substr($raw,0,12),substr($raw,12,16),'LX-backup-v1');
    check($plain!==false,'Authentification de l’archive impossible.');
    $backup=json_decode(gzdecode($plain),true,512,JSON_THROW_ON_ERROR);
    check($backup['format']===1 && isset($backup['states']['main'],$backup['states']['staff']),'Format de sauvegarde inconnu.');
    backupPhotos($base,$backup['states'],$key);
    return $backup;
}
function writeBackup(string $base,string $name):array {
    $dir=$base.'/backups';
    if (!is_dir($dir) && !mkdir($dir,0700)) throw new \RuntimeException('Dossier privé inaccessible.');
    if (!is_file($base.'/recovery.key')) {
        check(!glob($dir.'/*.lxb'),'Clé de récupération manquante.');
        privateWrite($base.'/recovery.key',random_bytes(32));
    }
    $key=file_get_contents($base.'/recovery.key');
    check(strlen($key)===32,'Clé de récupération non valide.');
    $data=snapshot($base);
    backupPhotos($base,$data['states'],$key,true);
    $iv=random_bytes(12);
    $body=gzencode(json_encode($data,JSON_THROW_ON_ERROR|JSON_PRESERVE_ZERO_FRACTION),6);
    $cipher=openssl_encrypt($body,'aes-256-gcm',$key,OPENSSL_RAW_DATA,$iv,$tag,'LX-backup-v1');
    check($cipher!==false,'Chiffrement impossible.');
    privateWrite($dir.'/'.$name,$iv.$tag.$cipher);
    $copy=readBackup($base,$name);
    check($data===$copy,'Archive non conforme.');
    return $copy;
}
function backupDue(string $base):bool {
    $stamp=$base.'/cron-backup.ok';
    return !is_file($stamp) || date('Y-m-d',filemtime($stamp))!==date('Y-m-d') ||
        !is_file($base.'/backups/day-'.date('Y-m-d').'.lxb');
}
function backupReport(string $base):array {
    $list=glob($base.'/backups/*.lxb')?:[];
    $report=is_file($base.'/recovery.status')?json_decode(file_get_contents($base.'/recovery.status'),true,12,JSON_THROW_ON_ERROR):[];
    return ['sql'=>generation($base)!=='','count'=>count($list),'spaces'=>count(locations($base)),
        'daily'=>is_file($base.'/cron-backup.ok')?filemtime($base.'/cron-backup.ok'):0,
        'available'=>extension_loaded('pdo_mysql') && extension_loaded('zlib') && extension_loaded('openssl')]+$report;
}
function backupTask(string $base,string $op,?Records $db=null):array {
    $lock=gate($base,true);
    try {
        if ($op==='info') return backupReport($base);
        $active=generation($base)!=='';
        check(in_array($op,['daily','manual','migrate','verify'],true),'Tâche inconnue.');
        $day='day-'.date('Y-m-d').'.lxb';
        if ($op==='daily' && (!$active || !backupDue($base))) return [];
        if ($op==='migrate') check(!$active,'MySQL est déjà actif.');
        if ($op==='verify') {
            $name=backupReport($base)['file']??'';
            $copy=readBackup($base,$name);
        } else {
            $name=$op==='daily'?$day:($op==='migrate'?'before-sql-':'manual-').bin2hex(random_bytes(6)).'.lxb';
            $copy=writeBackup($base,$name);
        }
        if ($active || $op==='migrate' || $op==='verify') {
            $db??=Records::connect($base);
            if (!$active) $db->install();
            $db->import($copy['states'],true);
            if ($op==='migrate') {
                $new=$db->import($copy['states'],false);
                foreach ($copy['states'] as $tenant=>$s) check($db->read($new,$tenant)===$s,'Lecture SQL incohérente.');
                privateWrite($base.'/mysql.enabled',$new);
            }
        }
        $report=['file'=>$name,'saved'=>$copy['at'],'verified'=>($active || in_array($op,['migrate','verify']))?time():0,
            'records'=>array_sum(array_map(fn($s)=>count($s['jobs']??[]),$copy['states']))];
        privateWrite($base.'/recovery.status',json_encode($report,JSON_THROW_ON_ERROR));
        // Keep the last 30 daily copies. Pre-migration and manual copies stay intact.
        if ($op==='daily') {
            $daily=glob($base.'/backups/day-????-??-??.lxb')?:[];
            rsort($daily,SORT_STRING);
            foreach (array_slice($daily,30) as $old)
                if (!is_link($old) && preg_match('/^day-\d{4}-\d{2}-\d{2}\.lxb$/D',basename($old))) unlink($old);
            if (!touch($base.'/cron-backup.ok')) throw new \RuntimeException('Horodatage impossible.');
        }
        return backupReport($base);
    } finally {fclose($lock);}
}
// Recovery never replaces a live site. The destination must be new and private.
function recoverCopy(string $base,string $name,string $dest):void {
    $copy=readBackup($base,$name);
    check(!file_exists($dest) && !is_link($dest) && mkdir($dest,0700),'Un nouveau dossier est requis.');
    backupPhotos($base,$copy['states'],file_get_contents($base.'/recovery.key'),false,$dest);
    foreach ($copy['states'] as $tenant=>$s) {
        if ($tenant==='staff') {persist($dest,$dest.'/access.json',$s);continue;}
        $dir=$tenant==='main'?$dest:companyPath($dest,$tenant);
        if ($dir!==$dest && !mkdir($dir,0700,true)) throw new \RuntimeException('Restauration interrompue.');
        persist($dir,$dir.'/data.json',$s);
        foreach ($copy['files'][$tenant]??[] as $file=>$bytes) {
            if (preg_match('/^proof-([a-f0-9]{64})\.jpg$/D',$file,$match)) {
                $raw=base64_decode($bytes,true);
                check($raw && hash('sha256',$raw)===$match[1],'Photo de contrat invalide.');
                privateWrite($dir.'/'.$file,$raw);continue;
            }
            check(in_array($file,['square.key','square.bin','channels.key','channels.bin','places.key','places.bin','demoplaces.key','demoplaces.bin','settings.php','demo-letterhead.json'],true),'Fichier inattendu.');
            privateWrite($dir.'/'.$file,base64_decode($bytes,true));
        }
    }
    $restored=snapshot($dest);
    check($restored['states']===$copy['states'] && $restored['files']===$copy['files'],'Vérification de restauration impossible.');
}
