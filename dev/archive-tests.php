<?php
// Private SQLite fixture. No delivery or real accounts.
require dirname(__DIR__).'/component/admin/lib/demo.php';
require_once dirname(__DIR__).'/component/admin/lib/review.php';
use function LX\{run,loadState,saveState,action,local,after,createCompany,companyPath,updateProduct,reviewView,reviewSelection,product};
$n=0;
function ok($test,$label){global $n;if(!$test)throw new Exception($label);echo ++$n." · $label\n";}
function denied($fn,$label,$match=''){
    try{$fn();}catch(DomainException $e){
        if(!str_contains($e->getMessage(),$match))throw $e;
        ok(true,$label);return;
    }
    throw new Exception($label);
}
$base=sys_get_temp_dir().'/lx-archive-'.bin2hex(random_bytes(8));
$t=strtotime('2026-12-17 09:30:00');
$pool=new ReflectionProperty(LX\Records::class,'connections');
$pool->setValue(null,[$base=>new LX\Records(new PDO('sqlite::memory:'),'test_lx_records')]);
$ctx=['rights'=>LX\RIGHTS,'actor'=>'Test'];
$read=fn()=>loadState($base,'main',$base.'/data.json');
$call=fn($op,$in=[])=>run($base,$op,$in+['version'=>$read()['version']],true,$t,$ctx);
$public=fn()=>run($base,'read',[],false,$t)['data'];
try{
    run($base,'read',[],true,$t,$ctx);
    $s=$old=$read();
    $s['products'][2]['accessories']=[3];
    $s['products'][1]['hidden']=true;
    $s['requests'][1]=['watch'=>true,'handled'=>false,'ready'=>false,'cid'=>1,'pids'=>[3]];
    saveState($base,'main',$base.'/data.json',$s,$old);
    $data=['id'=>3,'version'=>$s['version']];
    $text=['en'=>['name'=>'Test generator','details'=>'Electrical equipment']];
    denied(fn()=>run($base,'product.translate',$data+['texts'=>$text],true,$t,['rights'=>['rentals']]),'traduction réservée au droit inventaire');
    $call('product.translate',['id'=>3,'texts'=>$text]);
    $translated=$read();
    ok($translated['products'][3]===$s['products'][3]+$text && $translated['jobs']===$s['jobs'] &&
        $translated['messages']===$s['messages'] && $translated['requests']===$s['requests'],'traduction SQL isolée des réservations, avis et factures');
    $event=end($translated['events']);
    ok($event['op']==='product.translate' && $event['fields']===['en'],'journal de traduction sans contenu');
    $data['version']=$translated['version'];
    foreach([['rentals'],['customers'],[]] as $rights)
        denied(fn()=>run($base,'product.archive',$data,true,$t,['rights'=>$rights]),'droit inventaire obligatoire');
    denied(fn()=>run($base,'product.archive',$data,false,$t),'accès public refusé');
    denied(fn()=>$call('product.archive',['id'=>4321]),'fiche inconnue refusée');
    $call('product.archive',$data);
    $after=$read();
    ok($after['products'][3]['archivedAt']===$t && $after['jobs']===$s['jobs'] && $after['messages']===$s['messages'],'horodatage, contrats, factures et communications intacts');
    $event=end($after['events']);
    ok($event['op']==='product.archive' && $event['fields']===['archivedAt'],'historique de la fiche');
    denied(fn()=>$call('product.restore',$data),'version périmée refusée');
    denied(fn()=>$call('product.archive',['id'=>3]),'double archivage refusé');
    denied(fn()=>$call('product.translate',['id'=>3,'texts'=>$text]),'traduction d’une archive refusée');
    $catalog=$public();
    ok(!isset($catalog['products'][3]) && $catalog['products'][2]['accessories']===[],'retrait du catalogue et des accessoires publics');
    denied(fn()=>run($base,'inquiry',['pids'=>[3],'consent'=>true],false,$t),'ancienne sélection publique refusée','Produit inconnu');
    $order=['start'=>local($t),'end'=>local(after($t,1)),'cid'=>1,'lines'=>[['pid'=>3,'qty'=>1]]];
    ok($call('availability',$order)['stock'][3]===0,'indisponible même avec stock');
    foreach(['active','booked','sale','order','quote'] as $state)
        denied(fn()=>$call('create',['state'=>$state]+$order),'nouveau dossier refusé · '.$state,'archivé');
    $csv="Code;Nom;Catégorie;Quantité;Jour\nGE-08;Test;Outils;20;100\n";
    denied(fn()=>$call('import',['file'=>base64_encode($csv)]),'aucune réactivation par import','archivé');
    $edit=['id'=>3,'sku'=>'GE-08','name'=>'Test','cat'=>'Outils','day'=>100,'stock'=>20,'half'=>60,'week'=>400,'month'=>1200];
    denied(fn()=>$call('product',$edit),'modification directe refusée','archivé');
    foreach($s['jobs'] as $j)if($j['lines'][0]['pid']===3)$ids[$j['state']]=$j['id'];
    denied(fn()=>$call('move',['id'=>$ids['quote'],'dest'=>'booked']),'ancienne soumission bloquée','archivé');
    $call('product',['id'=>2,'sku'=>'EL-26','accessories'=>[]]+$edit);
    ok($read()['products'][2]['accessories']===[3]&&!$read()['requests'][1]['ready'],'lien conservé lors d’une modification et aucun avis de disponibilité');
    $live=$ids['active'];
    $state=$read();$j=$state['jobs'][$live];
    ok(LX\paymentRequest($state,$j,'day')['amount']>0,'prolongation d’une location existante possible');
    $call('return',['id'=>$live]);
    ok($read()['jobs'][$live]['state']==='done' && $read()['jobs'][$live]['bills'],'retour avec facturation');
    $state=$read();$book=$ids['booked'];$state['now']=$state['jobs'][$book]['start'];
    action($state,'move',['id'=>$book,'dest'=>'active'],true,[]);
    ok($state['jobs'][$book]['state']==='active','réservation antérieure honorée');
    $call('product.restore',['id'=>3]);
    $restored=$public();
    ok(isset($restored['products'][3]) && $restored['products'][2]['accessories']===[3],'rétablissement du catalogue et des liens accessoires');
    $call('product.archive',['id'=>1]);$call('product.restore',['id'=>1]);
    ok(!isset($public()['products'][1]) && $read()['products'][1]['stock']===$s['products'][1]['stock'],'une fiche interne restaurée reste privée avec son stock initial');
    $tenant=createCompany($base,'Espace privé',$t);
    $path=companyPath($base,$tenant);$scope=['company'=>$tenant,'companyStaff'=>true,'manager'=>true]+$ctx;
    $company=fn()=>loadState($base,$tenant,$path.'/data.json');
    run($path,'read',[],true,$t,$scope);
    $prev=$temp=$company();
    $row=['A','Outil','123','série']+array_fill(4,15,'');
    $temp['stockReview']=['rows'=>[2=>$row,3=>$row],'sourceHash'=>'abc','revision'=>1,'checks'=>[],'imported'=>$t];
    $key=updateProduct($temp,product(['sku'=>'LX-INV-2-A','name'=>'Interne','cat'=>'Privé','stock'=>4]+$edit)+['reviewLine'=>2],0);
    saveState($base,$tenant,$path.'/data.json',$temp,$prev);
    $private=fn($op,$in)=>run($path,$op,$in+['version'=>$company()['version']],true,$t,$scope);
    $private('product.archive',['id'=>$key]);
    $view=$private('review.info',[])['result'];
    ok($view['booking']['linked'][2]['archived'] && $company()['stockReview']===$temp['stockReview'],'relevé privé intact et statut archivé');
    $request=['tenant'=>$tenant,'sourceHash'=>'abc','items'=>[['line'=>3,'qty'=>1]],'handoff'=>'pickup']+$order;
    foreach(['review.availability','review.reserve'] as $op)
        denied(fn()=>$private($op,$request),'aucun contournement par ligne en double · '.$op,'archivé');
    ok(!isset($read()['products'][$key]),'isolation des espaces');
    $private('product.restore',['id'=>$key]);
    $r=$private('review.reserve',$request);
    ok(!empty($r['result']['id']) && !LX\inCatalog($company()['products'][$key]),'réservation privée rétablie, aucune publication');
    $session=[];
    $demo=LX\runDemo($session,'read',[],true,$t)['data'];
    LX\runDemo($session,'product.archive',['id'=>2,'version'=>$demo['version']],true,$t);
    ok(!isset(LX\runDemo($session,'read',[],false,$t)['data']['products'][2]) && isset($public()['products'][2]),'démo isolée');
}finally{
    if(is_dir($base)){
        foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST) as $f){
            if($f->isDir())rmdir($f->getPathname());else unlink($f->getPathname());
        }
        rmdir($base);
    }
}
