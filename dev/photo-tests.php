<?php
require dirname(__DIR__).'/component/admin/lib/demo.php';
require __DIR__.'/catalog-photos.php';
use function LX\{run,loadState,saveState,companyPath,createCompany,backupTask,recoverCopy,readBackup};
$checks=0;
function verifyPhoto($test,string $label):void {
    global $checks;
    if(!$test)throw new Exception($label);
    echo ++$checks." · $label\n";
}
function rejectPhoto(callable $fn,string $label):void {
    try{$fn();}catch(DomainException){verifyPhoto(true,$label);return;}
    throw new Exception($label);
}
function samplePhoto(int $colour):string {
    $im=imagecreatetruecolor(120,80);imagefill($im,0,0,$colour);
    ob_start();imagepng($im);return ob_get_clean();
}
$root=sys_get_temp_dir().'/lx-pictures-'.bin2hex(random_bytes(8));
$base=$root.'/lx-data';$public=$root.'/public_html';mkdir($public,0700,true);
$t=time();
$pool=new ReflectionProperty(LX\Records::class,'connections');
$pool->setValue(null,[$base=>new LX\Records(new PDO('sqlite::memory:'),'test_pictures')]);
$load=fn()=>loadState($base,'main',$base.'/data.json');
$write=fn($a,$in)=>run($base,$a,$in+['version'=>$load()['version']],true,$t,['rights'=>['inventory']]);
$photos=fn($gallery)=>$write('product.photos',['id'=>1,'gallery'=>$gallery]);
$red=['image'=>base64_encode(samplePhoto(0xdd0000))];
$blue=['image'=>base64_encode(samplePhoto(0x0000dd))];
try{
    run($base,'read',[],true,$t);
    backupTask($base,'migrate');
    $other=createCompany($base,'Other',$t);
    $folder=companyPath($base,$other);
    $src='https://pub-cdd804bab42743428e9e8d044bc0f665.r2.dev/uploads/tool.png';
    file_put_contents($root.'/'.hash('sha256',$src).'.bin',samplePhoto(0x00aa00));
    $zip=$root.'/photos.zip';
    $manifest=makePhotoBundle([['photo'=>$src],['photo'=>$src]],$root,$zip);
    verifyPhoto(count($manifest)===1,'même source réutilisée');
    foreach(['main'=>$base,$other=>$folder] as $tenant=>$dir){
        $s=$old=loadState($base,$tenant,$dir.'/data.json');
        foreach($s['products'] as $id=>$p)if($id!==1)$s['products'][$id]['hidden']=true;
        $s['products'][1]+=['source'=>'https://example.invalid/catalogue','photo'=>$src,'term'=>'day','offer'=>$s['products'][1]['day']];
        saveState($base,$tenant,$dir.'/data.json',$s,$old);
    }
    $hash=hash_file('sha256',$zip);
    rejectPhoto(fn()=>migratePhotoBundle($base,['main',$other],$zip,'bad',1),'archive inattendue refusée');
    rejectPhoto(fn()=>migratePhotoBundle($base,['main',$other],$zip,$hash,2),'nombre de fiches contrôlé');
    verifyPhoto($load()['products'][1]['photo']===$src,'anciennes références conservées après refus');
    migratePhotoBundle($base,['main',$other],$zip,$hash,1);
    $list=fn()=>run($base,'read',[],false,$t)['data']['products']??[];
    $first=$list()[1]['photo'];
    $second=run($folder,'read',[],false,$t,['company'=>$other])['data']['products'][1]['photo'];
    verifyPhoto($first!==$second && is_file($public.$first) && is_file($public.$second) &&
        file_get_contents($public.$first)===file_get_contents($public.$second),'copies publiques distinctes et contenu identique');
    $original=$load();
    $input=['id'=>1,'gallery'=>[],'version'=>$original['version']];
    rejectPhoto(fn()=>run($base,'product.photos',$input,false,$t),'visiteur refusé');
    rejectPhoto(fn()=>run($base,'product.photos',$input,true,$t,['rights'=>['customers']]),'droit inventaire exigé');
    foreach([[1],[-1],[$src],[['image'=>'invalid']],[$red,$red],[0,0],array_fill(0,7,0),[['image'=>base64_encode('<svg/>')]]] as $n=>$bad)
        rejectPhoto(fn()=>$photos($bad),'sélection ou image invalide refusée · '.($n+1));
    verifyPhoto($load()===$original,'aucune écriture partielle');
    $added=$photos([0,$red,$blue])['data']['products'][1];
    verifyPhoto(count($added['photos'])===3 && $added['photo']===$first && count($list()[1]['photos'])===3,'galerie exposée sans perte de la couverture');
    rejectPhoto(fn()=>run($base,'product.photos',$input,true,$t),'conflit entre deux modifications');
    $changed=$photos([2,0])['data']['products'][1];
    verifyPhoto($changed['photo']===$added['photos'][2] && !is_file($public.$added['photos'][1]),'couverture et suppression ciblées');
    $backup=backupTask($base,'manual');
    $before=$load();
    $photos([$red]);
    verifyPhoto(!is_file($public.$first) && is_file($public.$second),'remplacement isolé par entreprise');
    $photos([]);
    verifyPhoto(empty($list()[1]['photo']) && !$list()[1]['photos'],'retrait de la dernière photo');
    verifyPhoto($before['jobs']===$load()['jobs'] && $before['messages']===$load()['messages'],'aucune incidence sur les contrats et avis');
    recoverCopy($base,$backup['file'],$root.'/recovery');
    foreach($before['products'][1]['photos'] as $name)
        verifyPhoto(hash_file('sha256',$root.'/recovery/equipment/'.$name)===substr($name,0,64),'restauration des photos chiffrées');
    $archive=$base.'/backups/equipment/'.$name.'.lxp';
    $safe=file_get_contents($archive);file_put_contents($archive,'invalid');
    rejectPhoto(fn()=>readBackup($base,$backup['file']),'archive incomplète détectée');
    file_put_contents($archive,$safe);
    $name=$photos([$blue])['data']['products'][1]['photo'];
    $write('product.archive',['id'=>1]);
    verifyPhoto(!is_file($public.$name) && !isset($list()[1]),'archivage retire les photos publiques');
    rejectPhoto(fn()=>$photos([]),'modification d’archive refusée');
    $write('product.restore',['id'=>1]);
    verifyPhoto(is_file($public.$name),'restauration republie la photo');
    $tool=['sku'=>'QA-PHOTO','name'=>'Essai','cat'=>'Outils','stock'=>1,'half'=>1,'day'=>2,'week'=>3,'month'=>4,'gallery'=>[$blue]];
    $created=$write('product',$tool+['hidden'=>true]);
    $id=$created['result']['id'];
    verifyPhoto(!isset($list()[$id]) && str_contains($created['data']['products'][$id]['photo'],'/administrator/'),'photo interne protégée');
    $published=$write('product',['id'=>$id]+$tool)['data']['products'][$id]['photo'];
    verifyPhoto(is_file($public.$published) && $list()[$id]['photo']===$published,'publication explicite');
    $write('product',['id'=>$id,'hidden'=>true]+$tool);
    verifyPhoto(!is_file($public.$published) && !isset($list()[$id]),'retrait du catalogue');
    $session=[];
    $demo=LX\runDemo($session,'read',[],true,$t);
    $photo=LX\runDemo($session,'product.photos',['version'=>$demo['data']['version'],'id'=>1,'gallery'=>[$red]],true,$t);
    verifyPhoto(str_starts_with($photo['data']['products'][1]['photo'],'data:image/jpeg;base64,'),'démo limitée à la session');
}finally{
    foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST) as $file){
        if($file->isDir())rmdir($file->getPathname());else unlink($file->getPathname());
    }
    rmdir($root);
}
