<?php
require dirname(__DIR__).'/component/admin/lib/demo.php';
use function LX\{catalogName,seed,local,after,action,addJob,paymentRequest,rate,tick,available,saveProduct,syncCatalog,product};
$count=0;
function verify($ok,$label){
    global $count;
    if(!$ok)throw new Exception($label);
    echo ++$count.' · '.$label.PHP_EOL;
}
function rejected($fn,$contains,$label){
    try{$fn();}catch(DomainException $e){
        if(!str_contains($e->getMessage(),$contains))throw $e;
        verify(true,$label);return;
    }
    throw new Exception($label);
}
foreach(['Rent a Lift'=>'Lift','Rent an Excavator'=>'Excavator','Rent the Jack'=>'Jack',
  'Rent Scaffold'=>'Scaffold','Rent aTopcon RL'=>'Topcon RL','Rental Tool'=>'Rental Tool',
  'Lift Rent a Kit'=>'Lift Rent a Kit','Rent Atlas'=>'Atlas','Rent an ASV'=>'ASV'] as $src=>$name){
    verify(catalogName($src)===$name && catalogName($name)===$name,'préfixe · '.$name);
}
$t=strtotime('2026-12-17 10:30');
$s=seed($t);$items=[];
foreach(['day'=>36000,'week'=>40000,'ten'=>35] as $term=>$cents){
    $items[]=['url'=>"https://www.jconnellyrental.com/en/rental-products/$term/",'name'=>'Rent a Test '.$term,
        'img'=>'https://pub-cdd804bab42743428e9e8d044bc0f665.r2.dev/uploads/catalogue.webp',
        'term'=>$term,'cents'=>$cents,'cat'=>'Test','details'=>'Rent a Tool'];
}
syncCatalog($s,['rows'=>$items],false);
$ids=[];
foreach($s['products'] as $p)if(isset($p['source'])){
    $term=$p['term'];$id=$ids[$term]=$p['id'];
    verify($p['name']==='Test '.$term && $p['details']==='Rent a Tool' && !$p['stock'],'titre nettoyé sans modification de la description ni du stock par défaut');
    $input=['name'=>$p['name'],'cat'=>'Test','sku'=>$p['sku'],'stock'=>1,'details'=>$p['details'],
        $term==='week'?'week':'day'=>$p['offer']/100];
    saveProduct($s,$input,$id);
    $stored=$s['products'][$id];
    verify($stored['offer']===$p['offer'] && $stored['stock']===1 && !$stored['half'] && !$stored['month'],'aucun tarif inventé · '.$term);
}
rejected(fn()=>product(['sku'=>'ZZ','name'=>'Fiche','cat'=>'Vide','stock'=>1,'day'=>45,'source'=>'fake']),'quatre tarifs','validation des fiches ordinaires inchangée');
$before=$s;
verify(syncCatalog($s,['rows'=>$items],false)['existing']===3 && $s===$before,'réimport sans doublon ni écrasement du stock');
$job=fn($term,$hours,$state='booked')=>['cid'=>1,'start'=>local($t),'end'=>local($t+$hours*3600),
    'state'=>$state,'lines'=>[['pid'=>$ids[$term],'qty'=>1]]];
foreach([['day',4],['day',6],['day',25],['week',24],['week',167],['week',169],['week',192],['ten',216],['ten',241]] as [$term,$h]){
    rejected(fn()=>addJob($s,$job($term,$h)),$term==='ten'&&$h<240?'Minimum':'sans tarif','période non tarifée refusée · '.$term.' '.$h.' h');
}
foreach([['day',24,36000],['day',48,72000],['day',168,252000],['week',168,40000],['week',336,80000],['ten',240,350],['ten',264,385]] as [$term,$h,$price]){
    $test=$s;$id=addJob($test,$job($term,$h));
    verify($test['jobs'][$id]['net']===$price && !available($test,$ids[$term],$t,$t+1),'prix exact et disponibilité · '.$term.' '.$h.' h');
    rejected(fn()=>addJob($test,$job($term,$h)),'0 disponible','double réservation refusée');
    verify(available($test,$ids[$term],$t+3600*$h,$t+3600*$h+1)===1,'unité libre à la fin');
}
$test=$s;$d=$job('day',24,'active');$w=$job('week',168,'active');
$w['lines'][]=$d['lines'][0];
$id=addJob($test,$w);$mixed=$test['jobs'][$id];
verify($mixed['net']===292000,'total mixte');
foreach(['half','day'] as $k)rejected(fn()=>paymentRequest($test,$mixed,$k),'Tarif de prolongation','aucune prolongation partiellement gratuite · '.$k);
foreach(['day'=>1008000,'week'=>160000,'ten'=>980] as $term=>$subtotal){
    $test=$s;$id=addJob($test,$job($term,35*24,'active'));
    $test['now']=after($t,28);
    tick($test);
    $j=$test['jobs'][$id];
    verify(count($j['bills'])===1 && $j['bills'][0]['amount']===LX\gross($j,$subtotal),'cycle de 28 jours · '.$term);
}
$test=$s;$d['start']='2027-03-13T11:00';$d['end']='2027-03-14T11:00';$d['state']='booked';
$id=addJob($test,$d);
verify($test['jobs'][$id]['net']===36000,'journée civile à Toronto au changement d’heure');
