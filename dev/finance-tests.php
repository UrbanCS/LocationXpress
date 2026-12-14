<?php
require dirname(__DIR__).'/component/admin/lib/store.php';
use function LX\{run,local,held,paid};
$n=0;
function ok(bool $v,string $title):void {global $n;if(!$v) throw new Exception($title);echo ++$n." · ".$title."\n";}
function blocked(callable $work,string $title):void {
    try {$work();}catch(DomainException $e){ok(true,$title);return;}
    throw new Exception('Refus manquant · '.$title);
}
$dir=sys_get_temp_dir().'/lx-cash-'.bin2hex(random_bytes(8));
$t=time();$ctx=['actor'=>'test','rights'=>LX\RIGHTS,'manager'=>true];
function callStore(string $a,array $input=[]):array {
    global $dir,$t,$ctx;
    $version=run($dir,'read',[],true,$t,$ctx)['data']['version'];
    return run($dir,$a,$input+compact('version'),true,$t,$ctx);
}
try {
    $job=['cid'=>2,'state'=>'booked','start'=>local($t+86400),'end'=>local($t+172800),'lines'=>[['pid'=>3,'qty'=>1]]];
    $r=callStore('create',$job);
    $id=$r['result']['id'];$j=$r['data']['jobs'][$id];$link=['id'=>$id,'token'=>$j['token']];
    $move=['id'=>$id,'method'=>'Comptant','value'=>'75,50','operation'=>'receive','reason'=>'Motif privé','confirmed'=>true];
    blocked(fn()=>callStore('deposit',['value'=>'0.005']+$move),'sous-cent refusé');
    blocked(fn()=>callStore('deposit',['confirmed'=>false]+$move),'confirmation de dépôt obligatoire');
    $entry=callStore('deposit',$move);
    $charge=$entry['data']['jobs'][$id];
    ok(held($charge)===7550 && paid($charge)===0 && $charge['total']===$j['total'],'dépôt sans impact sur les paiements ni le loyer');
    blocked(fn()=>callStore('move',['id'=>$id,'dest'=>'cancel']),'rendre le dépôt avant annulation');
    blocked(fn()=>callStore('deposit',['operation'=>'release','value'=>76]+$move),'remise excédentaire refusée');
    callStore('deposit',['operation'=>'retain','value'=>25]+$move);
    $d=callStore('deposit',['operation'=>'release','value'=>'50.5']+$move)['data']['jobs'][$id];
    ok(held($d)===0 && count($d['deposits'])===3,'retenue et retour partiel de garantie');
    $charge=callStore('payment',$move)['data']['jobs'][$id];
    $refund=$move+['ref'=>$charge['payments'][0]['ref']];
    $r=callStore('refund',['value'=>44]+$refund);
    $credit=$r['data']['jobs'][$id]['refunds'][0];
    ok($credit['amount']===4400 && $credit['status']==='complete' && $credit['credit'],'avoir comptoir pour un remboursement partiel');
    blocked(fn()=>callStore('refund',$refund),'remboursement excédentaire impossible');
    blocked(fn()=>callStore('refund',['value'=>1,'version'=>$r['data']['version']-1]+$refund),'rejeu d’une opération périmée refusé');
    $view=run($dir,'read',$link,false,$t,$ctx)['data'];
    ok(!str_contains(json_encode($view),'Motif privé') && !isset($view['events']),'motifs internes et journal non divulgués');
    ok($view['options'][0]['amount']===$j['total']-7550,'solde inchangé après émission de l’avoir');
    blocked(fn()=>callStore('branding',['image'=>base64_encode('<svg/>')]),'fichier non autorisé refusé');
    $im=imagecreatetruecolor(1200,300);ob_start();imagepng($im);$png=ob_get_clean();
    $r=callStore('branding',['image'=>base64_encode($png.'private-data')]);
    $config=$r['data']['config'];$jpg=base64_decode($config['logo']);
    ok(getimagesizefromstring($jpg)[0]===640 && !str_contains($jpg,'private-data'),'logo reconverti et redimensionné');
    $cfg=callStore('settings',['company'=>'Atelier','tax'=>13,'percent'=>4])['data']['config'];
    ok($cfg['logo']===$config['logo'],'logo conservé après modification des tarifs');
    [$type,$body]=LX\brandedMessage("Essai\nhttps://example.invalid/#dossier/1/test",'A & B',$cfg['logo']);
    ok(str_contains($type,'multipart/related') && str_contains($body,'Content-ID: <logo@locationxpress.ca>') && str_contains($body,'text/html') && str_contains($body,'text/plain'),'courriel avec version texte et logo intégré');
    ok(!isset(callStore('branding',['remove'=>true])['data']['config']['logo']),'retrait du logo');
} finally {
    foreach (['storage.lock','data.json','write.lock'] as $file) if (is_file($dir.'/'.$file)) unlink($dir.'/'.$file);
    if(is_dir($dir))rmdir($dir);
}
