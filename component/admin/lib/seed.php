<?php
namespace LX;
function seed(int $t):array {
    $s=['now'=>$t,'version'=>1,'config'=>['company'=>'LocationXpress','address'=>'Ottawa · Ontario','tax'=>13,'percent'=>5],
        'serial'=>2100,'products'=>[],'customers'=>[],'jobs'=>[],'requests'=>[],'messages'=>[],'limits'=>[]];
    $tools=[
        ['EX-17','Mini-pelle 1,7 t','Excavation',345,7,'Chenilles en caoutchouc, largeur variable. Idéale pour les espaces restreints.'],
        ['EL-26','Nacelle ciseaux 26 pi','Élévation',210,6,'Plateforme électrique avec rallonge pour les travaux en hauteur.'],
        ['GE-08','Génératrice 8 kW','Énergie',95,10,'Génératrice portative à essence avec prises de chantier.'],
        ['SC-14','Scie à béton 14 po','Coupe',89,7,'Découpeuse portative avec raccord pour arrosage.'],
        ['CO-90','Plaque vibrante 90 kg','Compactage',79,6,'Plaque de compactage pour gravier et pavés.'],
        ['PE-32','Marteau perforateur','Perçage',45,8,'Perforateur électrique avec poignée auxiliaire.']
    ];
    foreach($tools as $pic=>[$sku,$name,$cat,$day,$stock,$details]){
        $service=in_array($pic,[0,2,4])?1:0;
        updateProduct($s,product(compact('sku','name','cat','day','stock','details','pic','service')+
            ['half'=>round($day*.75),'week'=>$day*4,'month'=>$day*12,'saleStock'=>$pic>=2?3:0,
                'price'=>$pic>=2?$day*18:0,'serviceNote'=>$service?'Inspection périodique à terminer':'']),0);
    }
    foreach(['Construction des Pins','Paysagement Lac-Bleu','Électricité du Parc','Rénovation du Canal','Les Jardins du Nord','Atelier Laurentien','Bâtisseurs du Lac','Groupe du Moulin','Projet Tremble','Services de la Vallée'] as $i=>$name) {
        $id=$i+1;
        $s['customers'][$id]=customer(['name'=>$name,'email'=>"demo$id@example.invalid",'phone'=>'613-555-01'.str_pad($id,2,'0',STR_PAD_LEFT),
            'type'=>['account','cash','account','deposit','cash','other','account','cash','account','hold'][$i],
            'channel'=>$i%2?'email':'both'])+compact('id');
    }
    $base=stamp(date('Y-m-d',$t).'T08:00');
    for($i=0;$i<30;$i++) {
        for($k=0;$k<($i*7%5)+1;$k++) {
            $from=after($base,-32+$i);
            $id=addJob($s,['state'=>'active','start'=>local($from),'end'=>local(after($from,1)),'cid'=>1+($i+$k)%9,
                'lines'=>[['pid'=>1+($i+$k)%6,'qty'=>1]]],true);
            $j=&$s['jobs'][$id]; $j['state']='done'; $j['returned']=$j['end']; $j['created']=$from;
            $j['bills'][]=['number'=>'F-'.(++$s['serial']),'at'=>$j['end'],'title'=>'Facture de retour','amount'=>$j['total']];
            $j['payments'][]=['at'=>$from,'amount'=>$j['total'],'method'=>'Simulation','ref'=>'D-'.$id,'kind'=>'balance'];
            unset($j);
        }
    }
    foreach([1,2,3,4,5,6,2,4,6] as $i=>$pid) {
        $from=after($base,$i+2);
        addJob($s,['state'=>'booked','start'=>local($from),'end'=>local(after($from,1)),'cid'=>$i+1,
            'lines'=>[['pid'=>$pid,'qty'=>1]],'driver'=>$i%2?'Camion 02 · Alex':'','delivery'=>$i%2?'Secteur Vanier, Ottawa':''],true);
    }
    foreach([4,5,6,1,3,2,4,5,3,1,2,6,4,3,2,1] as $i=>$pid) {
        $from=after($base,-2-$i%4);
        $to=match($i) {0=>$t-4300,1=>$t+12600,2,4,7=>after($base,1),default=>after($base,2+$i%4)};
        if ($i===5) $from=after($base,-29);
        $id=addJob($s,['state'=>'active','start'=>local($from),'end'=>local($to),'cid'=>1+(15-$i)%9,
            'lines'=>[['pid'=>$pid,'qty'=>1]]],true);
        $s['jobs'][$id]['created']=$from;
    }
    foreach(['quote','order','sale'] as $i=>$state) {
        addJob($s,['state'=>$state,'start'=>local(after($base,3)),'end'=>local(after($base,4)),'cid'=>$i+1,
            'lines'=>[['pid'=>3+$i,'qty'=>1]]],true);
    }
    tick($s);
    foreach ($s['messages'] as &$m) $m['status']='Simulé';
    return $s;
}
