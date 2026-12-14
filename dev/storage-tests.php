<?php
require dirname(__DIR__).'/component/admin/lib/access.php';
use function LX\{run,backupTask,scheduledRuns,staffAdmin,createCompany,companyPath,readBackup,recoverCopy,saveState,loadState,generation};
use LX\Records;
$n=0;
function ok($pass,$title){global $n;if(!$pass)throw new Exception($title);echo ++$n." · $title\n";}
function refused($fn,$title){try{$fn();}catch(Throwable){ok(true,$title);return;}throw new Exception($title);}
$root=sys_get_temp_dir().'/lx-recovery-'.bin2hex(random_bytes(8));
$base=$root.'/lx-data';$t=time();
$pdo=new PDO('sqlite::memory:');
$db=new Records($pdo,'test_lx_records');
$pool=new ReflectionProperty(Records::class,'connections');
$pool->setValue(null,[$base=>$db]);
try {
    $main=run($base,'read',[],true,$t)['data'];
    $invitation=staffAdmin($base,'invite',['name'=>'Entreprise A','login'=>'test-1'],true,$t);
    $person=staffAdmin($base,'grantSquare',$invitation['people'][0],true,$t)['people'][0];
    $tenant=$person['company'];$path=companyPath($base,$tenant);
    $private=new LX\Vault($path,'Channels');
    $private->write(['delegated'=>true,'secret'=>'test-local-only']);
    $original=run($path,'read',[],true,$t,['company'=>$tenant])['data'];
    $check=backupTask($base,'manual');
    ok($check['count']===1 && !$check['sql'],'sauvegarde privée sans modification de la source');
    $archive=$base.'/backups/'.$check['file'];
    $bytes=file_get_contents($archive);
    ok(!str_contains($bytes,'Entreprise A') && !str_contains($bytes,'test-local-only'),'données et secrets chiffrés');
    $bytes[40]=chr(ord($bytes[40])^1);
    file_put_contents($archive,$bytes);
    refused(fn()=>readBackup($base,$check['file']),'archive modifiée refusée');
    $status=backupTask($base,'migrate');
    ok($status['sql'] && $status['spaces']===2 && $status['verified']>0,'migration et lecture de contrôle');
    refused(fn()=>backupTask($base,'migrate'),'seconde migration interdite');
    $sql=run($path,'read',[],true,$t,['company'=>$tenant])['data'];
    ok($sql===$original && run($base,'read',[],true,$t)['data']===$main,'données, numéros et liens intacts dans les deux espaces');
    ok(staffAdmin($base,'list',[],true,$t)['people'][0]===$person,'accès et invitation conservés');
    $changed=run($path,'settings',['version'=>$sql['version'],'company'=>'Entreprise B','tax'=>'12','percent'=>3],true,$t,['company'=>$tenant]);
    ok(run($path,'read',[],true,$t)['data']['config']['company']==='Entreprise B' &&
        json_decode(file_get_contents($path.'/data.json'),true)['config']['company']==='Entreprise A','SQL seul utilisé après bascule, ancienne copie intacte');
    $new=createCompany($base,'Nouvelle entreprise',$t);
    ok(!is_file(companyPath($base,$new).'/data.json') && LX\existsCompany(companyPath($base,$new)),'nouvel espace directement en SQL');
    ok(scheduledRuns($base)===3 && scheduledRuns($base)===3,'exécution planifiée sur trois espaces');
    $report=backupTask($base,'info');
    ok($report['count']===3 && str_starts_with($report['file'],'day-'),'une seule copie quotidienne');
    $rows=$pdo->query('SELECT COUNT(*) FROM test_lx_records')->fetchColumn();
    backupTask($base,'verify');
    ok($pdo->query('SELECT COUNT(*) FROM test_lx_records')->fetchColumn()===$rows,'restauration transactionnelle sans résidus');
    recoverCopy($base,$report['file'],$root.'/copy');
    ok((new LX\Vault($root.'/copy/companies/'.$tenant,'Channels'))->read()['secret']==='test-local-only','restauration isolée et déchiffrement du coffre');
    refused(fn()=>recoverCopy($base,$report['file'],$base),'aucun écrasement du site actif');
    $current=generation($base);
    $pdo->exec("DELETE FROM test_lx_records WHERE tenant='main' AND bucket='jobs' AND item='1115'");
    refused(fn()=>run($base,'read',[],true,$t),'aucun repli sur des fichiers obsolètes en cas de perte SQL');
    $snapshot=readBackup($base,$report['file']);
    $recovered=$db->import($snapshot['states'],false);
    ok($current!==$recovered && $db->read($recovered,'main')['jobs'][1115]===$main['jobs'][1115],'reconstruction complète dans une nouvelle génération');
} finally {
    if (is_dir($root)) {
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST) as $f) {
            if ($f->isDir()) rmdir($f->getPathname()); else unlink($f->getPathname());
        }
        rmdir($root);
    }
}
