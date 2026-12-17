<?php
require dirname(__DIR__).'/component/admin/lib/access.php';
require_once dirname(__DIR__).'/component/admin/lib/places.php';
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
    $fakeKey=bin2hex(random_bytes(18));
    $maps=LX\placesAction($base,false,true,'save',['key'=>$fakeKey,'target'=>$tenant,'revision'=>'','limit'=>2],'local');
    ok($maps['enabled'] && !str_contains(json_encode($maps),$fakeKey) && !str_contains(file_get_contents($path.'/places.bin'),$fakeKey),'clé de test chiffrée et absente de la réponse');
    ok(!LX\placesEnabled($base,false) && !LX\placesEnabled($base,true) && LX\placesEnabled($path,false),'clé isolée par espace');
    $transport=function($url,$headers,$payload=null)use($fakeKey) {
        ok(in_array('X-Goog-Api-Key: '.$fakeKey,$headers,true) && !str_contains($url,$fakeKey),'clé dans l’en-tête serveur');
        if ($payload!==null) {
            $body=json_decode($payload,true);
            ok($url==='https://places.googleapis.com/v1/places:autocomplete' && $body['input']==='Rue Exemple' && !str_contains($payload,'secret-name'),'seule la recherche est transmise');
            return ['suggestions'=>[['placePrediction'=>['text'=>['text'=>'Rue Exemple'],'placeId'=>'fake_place']]]];
        }
        ok(str_starts_with($url,'https://places.googleapis.com/v1/places/fake_place?') && str_contains($url,'sessionToken='),'détails de la sélection dans la même session');
        return ['addressComponents'=>array_map(fn($k,$v)=>['types'=>[$k],'longText'=>$v,'shortText'=>$k==='administrative_area_level_1'?'QC':$v],
            ['route','street_number','locality','administrative_area_level_1','postal_code','subpremise'],['rue Exemple','41','Gatineau','Québec','J8X 1A1','5'])];
    };
    $args=['query'=>'Rue Exemple','session'=>'f8512979-7422-4804-b896-f2fbdc37d576','name'=>'secret-name'];
    $suggestions=LX\placesAction($path,false,false,'suggest',$args,'local',$transport);
    $picked=$args+$suggestions[0];
    refused(fn()=>LX\placesAction($path,false,false,'details',$picked,'other',$transport),'sélection étrangère refusée');
    $found=LX\placesAction($path,false,false,'details',$picked,'local',$transport);
    ok($found===['street'=>'41 rue Exemple, app. 5','city'=>'Gatineau','province'=>'QC','postal'=>'J8X 1A1'],'répartition des résultats simulés en quatre champs');
    refused(fn()=>LX\placesAction($path,false,false,'suggest',$args,'local',$transport),'limite journalière locale');
    ok(!str_contains(file_get_contents($path.'/places-quota.json'),'Exemple'),'compteur sans recherche ni adresse');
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
    $grant=LX\demoManage($base,'issue',['revision'=>'','days'=>1],$t);
    $demoSession=LX\demoUnlock($base,$grant,$t,'127.0.0.1');
    ok(LX\demoAuthorized($base,$demoSession,$t+7199) && !LX\demoAuthorized($base,$demoSession,$t+7200),'expiration de la session de démo après deux heures d’inactivité');
    $demoSession['seen']=$t+86399;
    ok(LX\demoAuthorized($base,$demoSession,$t+86399) && !LX\demoAuthorized($base,$demoSession,$t+86400),'expiration du code même en pleine session');
    refused(fn()=>LX\demoUnlock($base,$grant,$t+86400,'127.0.0.1'),'code de la démo inutilisable à échéance');
    ok(!LX\demoAuthorized($base,['demo'=>['products'=>[]],'seen'=>$t],$t),'anciennes sessions publiques refusées');
    LX\demoManage($base,'revoke',$grant,$t+1);
    ok(!LX\demoAuthorized($base,$demoSession,$t+2),'révocation de la démo persistée en SQL');
    $renewed=staffAdmin($base,'renewInvite',$person,true,$t+36000);
    $pending=$renewed['people'][0];
    ok($pending['until']===$t+36000+86400 && !$pending['active'] && !isset($renewed['code']) &&
        $pending['company']===$tenant && $pending['square'] && $renewed['history'][array_key_last($renewed['history'])]['op']==='renewInvite',
        'renouvellement depuis la confirmation sans code divulgué ni changement de droits');
    refused(fn()=>staffAdmin($base,'renewInvite',$person,true,$t+36001),'aucun renouvellement sur une révision périmée');
    refused(fn()=>staffAdmin($base,'renewInvite',$pending,true,$pending['until']),'aucune réactivation du code expiré');
    refused(fn()=>staffAdmin($base,'renewInvite',$pending,false,$t+36001),'renouvellement réservé à Joomla');
    $secret=bin2hex(random_bytes(16));
    $active=LX\staffAuthenticate($base,'activate',['login'=>$pending['login'],'code'=>$invitation['code'],'password'=>$secret,'repeat'=>$secret],
        $t+86401,'127.0.0.1');
    ok($active['login']===$pending['login'],'code original accepté après son échéance initiale');
    $used=staffAdmin($base,'list',[],true,$t+86402)['people'][0];
    refused(fn()=>staffAdmin($base,'renewInvite',$used,true,$t+86402),'aucune prolongation après activation');
    $changed=run($path,'settings',['version'=>$sql['version'],'company'=>'Entreprise B','tax'=>'12','percent'=>3],true,$t,['company'=>$tenant]);
    ok(run($path,'read',[],true,$t)['data']['config']['company']==='Entreprise B' &&
        json_decode(file_get_contents($path.'/data.json'),true)['config']['company']==='Entreprise A','SQL seul utilisé après bascule, ancienne copie intacte');
    require_once dirname(__DIR__).'/component/admin/lib/review.php';
    // Build a synthetic count sheet in the test folder, including two identical lines.
    $line=['012','Équipement "A"','001','00072','','','-2','0','4','0','0','6','22.2','0','0','X','A','0','6'];
    $xml='<worksheet><sheetData>';
    foreach ([1=>LX\COUNT_COLUMNS,2=>$line,4=>$line,5=>[' ']] as $i=>$values) {
        $xml.='<row r="'.$i.'">';
        foreach ($values as $j=>$value) $xml.='<c t="inlineStr" r="'.chr($j+65).$i.'"><is><t>'.htmlspecialchars($value).'</t></is></c>';
        $xml.='</row>';
    }
    $zip=new ZipArchive();
    $zip->open($root.'/count.xlsx',ZipArchive::CREATE);
    $zip->addFromString('xl/worksheets/sheet1.xml',$xml.'</sheetData></worksheet>');
    $zip->close();
    $file=file_get_contents($root.'/count.xlsx');
    $ctx=['company'=>$tenant,'manager'=>true,'rights'=>LX\RIGHTS];
    $review=fn($op,$in=[])=>run($path,'review.'.$op,$in,true,$t,$ctx)['result'];
    $input=['tenant'=>$tenant,'file'=>base64_encode($file),'sourceHash'=>hash('sha256',$file)];
    $before=$db->read(generation($base),$tenant);
    $preview=$review('preview',$input);
    ok($preview['totals']['repeated']===1 && $preview['totals']['negative']===2 && !isset($preview['rows']),'aperçu privé et comptage des répétitions');
    refused(fn()=>$review('import',['tenant'=>'autre']+$input),'entreprise incorrecte refusée');
    refused(fn()=>$review('import',['sourceHash'=>'invalide']+$input),'fichier modifié refusé');
    ok($db->read(generation($base),$tenant)===$before,'aperçu et refus sans écriture');
    $saved=$review('import',$input);
    $again=$review('import',$input);
    ok($again===$review('info') && !isset($again['newVersion']) && $again['rows']===[2=>$line,4=>$line],'lignes, zéros et répétitions intacts en SQL, import idempotent');
    refused(fn()=>$review('preview',['file'=>base64_encode('différent')]+$input),'aucun remplacement du relevé');
    $change=['revision'=>1,'line'=>2,'checked'=>true,'note'=>'privé']+$input;
    $checked=$review('check',$change);
    refused(fn()=>$review('check',$change),'aucune note écrasée en cas de conflit');
    ok($review('info')['checks'][2]['note']==='privé' && $checked['rowsHash']===$preview['rowsHash'],'validation sans altérer les valeurs');
    foreach (['products','jobs','messages','customers'] as $key) ok($before[$key]===$db->read(generation($base),$tenant)[$key],$key.' intacts après validation');
    foreach ([true,false] as $admin) ok(!isset(run($path,'read',[],$admin,$t,['company'=>$tenant])['data']['stockReview']),'relevé exclu des réponses habituelles');
    $owner=['companyStaff'=>true,'actor'=>'Équipe']+$ctx;
    $rentalOnly=['manager'=>false,'rights'=>['rentals']]+$owner;
    $full=run($path,'review.info',[],true,$t,$owner)['result'];
    $desk=run($path,'review.info',[],true,$t,$rentalOnly)['result'];
    ok($desk['limited'] && !$desk['booking']['setup'] && !isset($desk['checks'],$desk['columns']) && count($desk['rows'][2])===4,
        'réservations par le personnel sans coûts ni annotations privées');
    $setup=['name'=>'Outil interne','cat'=>'Test','day'=>75,'week'=>300,'month'=>900,'half'=>50,'stock'=>1,'confirmed'=>true];
    $pick=['line'=>2,'qty'=>1,'setup'=>$setup];
    $order=['tenant'=>$tenant,'sourceHash'=>$input['sourceHash'],'version'=>$full['booking']['version'],'cid'=>1,'handoff'=>'pickup',
        'start'=>LX\local($t+86400),'end'=>LX\local($t+172800),'items'=>[$pick]];
    $reserve=fn($p,$as)=>run($path,'review.reserve',$p,true,$t,$as);
    refused(fn()=>$reserve($order,$rentalOnly),'configuration du stock refusée sans droit d’inventaire');
    $prior=$db->read(generation($base),$tenant);
    refused(fn()=>$reserve(['items'=>[$pick,['line'=>4]+$pick]]+$order,$owner),'lignes identiques du comptage traitées comme un seul stock');
    refused(fn()=>$reserve(['items'=>[['qty'=>2]+$pick]]+$order,$owner),'surallocation refusée à la première réservation');
    refused(fn()=>$reserve(['items'=>[['setup'=>['day'=>0]+$setup]+$pick]]+$order,$owner),'tarif manquant refusé');
    ok($prior===$db->read(generation($base),$tenant),'aucune écriture partielle après refus');
    $reservation=$reserve($order,$owner);
    $id=$reservation['result']['id'];
    $j=$reservation['data']['jobs'][$id];
    $pid=$j['lines'][0]['pid'];
    $item=$reservation['data']['products'][$pid];
    ok($j['state']==='booked' && $j['net']===7500 && $item['reviewLine']===2 && $j['cid']===1,'réservation au dossier du client au tarif confirmé');
    $reuse=['version'=>$reservation['data']['version'],'items'=>[['line'=>4,'qty'=>1]]]+$order;
    refused(fn()=>$reserve($reuse,$owner),'conflit entre deux lignes ayant les mêmes identifiants');
    $otherDates=['start'=>$order['end'],'end'=>LX\local($t+259200)]+$reuse;
    $next=$reserve($otherDates,$rentalOnly);
    ok($next['data']['jobs'][$next['result']['id']]['lines'][0]['pid']===$pid &&
        count($next['data']['products'])===count($prior['products'])+1,'tarifs réutilisés et second créneau réservé sans doubler le stock');
    $edit=['version'=>$next['data']['version'],'id'=>$pid,'sku'=>'PUBLIC','name'=>'Interne modifié','reviewLine'=>null]+$setup;
    $edited=run($path,'product',$edit,true,$t,$owner)['data'];
    $pub=run($path,'read',[],false,$t,['company'=>$tenant])['data'];
    ok($edited['products'][$pid]['reviewLine']===2 && $edited['products'][$pid]['sku']===$item['sku'] &&
        !isset($pub['products'][$pid]) && !str_contains(json_encode($pub),'Interne modifi'),'confidentialité conservée après modification et relecture SQL');
    $csv="Code;Nom;Catégorie;Quantité;Jour\n".$item['sku'].";Import;Cat;3;20";
    refused(fn()=>run($path,'import',['version'=>$edited['version'],'file'=>base64_encode($csv)],true,$t,$owner),'réimport sur une fiche privée refusé');
    $admin=['joomlaManager'=>true]+$owner;
    $row=['name'=>'Outil du catalogue','cat'=>'Location','details'=>"## Notice\n**Entretien**",'term'=>'ten','cents'=>2560,
        'img'=>'https://pub-cdd804bab42743428e9e8d044bc0f665.r2.dev/uploads/test.webp','url'=>'https://www.jconnellyrental.com/en/rental-products/test/'];
    $batch=['rows'=>[$row],'hideExamples'=>true];
    refused(fn()=>run($path,'catalog.preview',$batch,true,$t,$owner),'publication réservée à Joomla');
    refused(fn()=>run($path,'catalog.preview',['rows'=>[$row,$row]],true,$t,$admin),'page en double refusée');
    $preview=run($path,'catalog.preview',$batch,true,$t,$admin)['result'];
    ok($preview['added']===1 && $preview['terms']['ten']===1 && run($path,'read',[],false,$t)['data']['products']===$pub['products'],'aperçu sans mutation');
    refused(fn()=>run($path,'catalog.publish',$batch,true,$t,$admin),'aucune publication sans confirmation');
    run($path,'catalog.publish',$batch+['confirm'=>$preview['hash']],true,$t,$admin);
    $shown=run($path,'read',[],false,$t)['data']['products'];
    $fresh=end($shown);
    ok($fresh['offer']===2560 && $fresh['term']==='ten' && !$fresh['free'] && !isset($shown[$pid]),'prix, durée et confidentialité au catalogue');
    ok(run($path,'catalog.preview',$batch,true,$t,$admin)['result']['existing']===1,'synchronisation sans doublon');
    $current=run($path,'read',[],true,$t,$owner)['data'];
    $editCatalog=['id'=>$fresh['id'],'version'=>$current['version'],'sku'=>$current['products'][$fresh['id']]['sku'],'accessories'=>[$pid],'stock'=>0,'day'=>25.60]+$row;
    $withExtra=run($path,'product',$editCatalog,true,$t,$owner)['data'];
    $published=run($path,'read',[],false,$t)['data']['products'][$fresh['id']];
    ok($withExtra['products'][$fresh['id']]['accessories']===[$pid] && empty($published['accessories']) && $published['source']===$row['url'],'accessoire privé masqué et source conservée');
    $picture=imagecreatetruecolor(12,10);
    ob_start();imagepng($picture);$base64=base64_encode(ob_get_clean());
    $evidence=['id'=>$j['id'],'leg'=>'out','index'=>0,'image'=>$base64,'version'=>$withExtra['version']];
    run($path,'proof.add',$evidence,true,$t,$owner);
    $image=run($path,'proof.view',$evidence,true,$t,$owner)['result']['image'];
    ok(str_starts_with($image,'/9j/'),'photo au comptoir en SQL');
    $new=createCompany($base,'Nouvelle entreprise',$t);
    ok(!is_file(companyPath($base,$new).'/data.json') && LX\existsCompany(companyPath($base,$new)),'nouvel espace directement en SQL');
    ok(scheduledRuns($base)===3 && scheduledRuns($base)===3,'exécution planifiée sur trois espaces');
    $report=backupTask($base,'info');
    ok($report['count']===3 && str_starts_with($report['file'],'day-'),'une seule copie quotidienne');
    $rows=$pdo->query('SELECT COUNT(*) FROM test_lx_records')->fetchColumn();
    backupTask($base,'verify');
    ok($pdo->query('SELECT COUNT(*) FROM test_lx_records')->fetchColumn()===$rows,'restauration transactionnelle sans résidus');
    recoverCopy($base,$report['file'],$root.'/copy');
    $restoredPhoto=$root.'/copy/companies/'.$tenant.'/'.LX\proofFilename(hash('sha256',base64_decode($image)));
    ok(is_file($restoredPhoto) && base64_encode(file_get_contents($restoredPhoto))===$image,'photo restaurée dans le bon espace avec contenu identique');
    ok(LX\placesEnabled($root.'/copy/companies/'.$tenant,false),'restauration de la clé dans le bon espace');
    $removed=LX\placesAction($base,false,true,'clear',['target'=>$tenant,'revision'=>$maps['revision']],'local');
    ok(!$removed['enabled'] && !LX\placesEnabled($path,false),'retrait de la clé sans effet sur les autres réglages');
    ok((new LX\Vault($root.'/copy/companies/'.$tenant,'Channels'))->read()['secret']==='test-local-only','restauration isolée et déchiffrement du coffre');
    refused(fn()=>recoverCopy($base,$report['file'],$base),'aucun écrasement du site actif');
    $current=generation($base);
    $pdo->exec("DELETE FROM test_lx_records WHERE tenant='main' AND bucket='jobs' AND item='1115'");
    refused(fn()=>run($base,'read',[],true,$t),'aucun repli sur des fichiers obsolètes en cas de perte SQL');
    $snapshot=readBackup($base,$report['file']);
    ok($snapshot['states'][$tenant]['stockReview']['rows']===$saved['rows'],'relevé inclus dans la sauvegarde chiffrée');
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
