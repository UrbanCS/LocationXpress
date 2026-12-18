<?php
require dirname(__DIR__).'/component/admin/lib/store.php';
require __DIR__.'/catalog-translations.php';
use function LX\{seed,updateProduct,present,action};
$n=0;
function ok($v,$label){global $n;if(!$v)throw new RuntimeException($label);echo ++$n.' · '.$label.PHP_EOL;}
function reject($s,$fr,$label){
    try{translatedCatalog($s,$fr);}catch(DomainException){ok(true,$label);return;}
    throw new RuntimeException($label);
}
$s=seed(time());
foreach($s['products'] as &$p)$p['hidden']=true;
unset($p);
$src='https://www.jconnellyrental.com/en/rental-products/tool/';
$sku='JCR-'.strtoupper(substr(hash('sha256',$src),0,10));
$s['products'][1]=['sku'=>$sku,'hidden'=>false,'source'=>$src]+$s['products'][1];
$fr=[$sku=>['source'=>'https://www.jconnellyrental.com/produits-location/outil/',
    'cat'=>'Outillage','name'=>'Perceuse','details'=>"## Caractéristiques\nDescription"]];
$result=translatedCatalog($s,$fr);
ok(translatedCatalog($result,$fr)===$result,'seconde publication sans écriture');
$copy=$result;
unset($copy['products'][1]['fr']);$copy['version']--;
ok($copy===$s,'seules les traductions et la version changent');
$pub=present($result,false,[],[]);
ok(count($pub['products'])===1&&$pub['products'][1]['fr']==$fr[$sku],'version française limitée aux articles publics');
$edit=$s['products'][1];$edit['name']='Drill';
updateProduct($result,$edit,1);
ok($result['products'][1]['fr']==$fr[$sku],'une modification de l’original conserve le français');
reject($s,$fr+['inconnu'=>$fr[$sku]],'lot incomplet refusé');
reject($s,[$sku=>['source'=>'https://example.invalid/']+$fr[$sku]],'lien étranger refusé');
reject($s,[$sku=>['stock'=>0]+$fr[$sku]],'impossible de modifier le stock via le fichier de traduction');
reject($result,[$sku=>['name'=>'Autre']+$fr[$sku]],'pas d’écrasement d’une traduction modifiée');
$s['products'][1]['reviewLine']=1;
reject($s,$fr,'relevé privé exclu');

// The desktop form sends either just the translations or the full product.
$en=['name'=>'Compact drill','details'=>'LX-RICH-1:[{"insert":"Tool","attributes":{"bold":true}}]'];
$french=['name'=>'Perceuse compacte','details'=>"## À savoir\nAvec mandrin."];
$copy=$result;
$p=&$copy['products'][1];
$p['term']='day';
$p['offer']=$p['day'];
$p['photo']='original.jpg';
$p['accessories']=[2];
$before=$p;
action($copy,'product.translate',['id'=>1,'texts'=>['fr'=>$french],'hidden'=>true,'stock'=>0],true,[]);
ok($p===array_replace($before,['fr'=>array_replace($before['fr'],$french)]),'seul le nom et la description en français changent');
$frSaved=$p['fr'];
action($copy,'product.translate',['id'=>1,'texts'=>['en'=>$en]],true,[]);
ok($p===array_replace($before,$en,['fr'=>$frSaved]),'changement anglais sans perte de la traduction française ni de ses métadonnées');
$public=present($copy,false,[],[])['products'][1];
ok($public['name']===$en['name'] && $public['details']===$en['details'] && $public['fr']===$frSaved,'publication des deux noms et descriptions');
$saved=$copy;
foreach([
    ['de'=>$french],['fr'=>['name'=>'','details'=>'Texte']],['en'=>['details'=>[]]+$en],
    ['fr'=>['name'=>str_repeat('É',101)]+$french],['fr'=>['details'=>str_repeat('a',30001)]+$french],
    ['en'=>$en,'fr'=>$french+['source'=>'https://example.invalid/']],['en'=>$en+['offer'=>0]],[],
] as $i=>$invalid){
    try{action($copy,'product.translate',['id'=>1,'texts'=>$invalid],true,[]);throw new Exception('Données invalides acceptées');}
    catch(DomainException){ok($copy===$saved,'traduction invalide refusée sans écriture · '.($i+1));}
}
unset($p);
$p=$copy['products'][1];
foreach(['half','day','week','month','price'] as $key)$p[$key]/=100;
$p['texts']=['fr'=>['name'=>'Foreuse']+$french,'en'=>['name'=>'Drill']+$en];
$p['stock']+=2;
unset($p['name'],$p['details']);
action($copy,'product',$p,true,[]);
$updated=$copy['products'][1];
ok($updated['name']==='Drill' && $updated['fr']['name']==='Foreuse' && $updated['stock']===$p['stock'] &&
    $updated['fr']['source']===$frSaved['source'] && $updated['fr']['cat']===$frSaved['cat'],'modification combinée de la fiche importée et des traductions');
$local=['sku'=>'NEW-1','cat'=>'Outils','stock'=>1,'half'=>10,'day'=>20,'week'=>80,'month'=>240];
$id=action($copy,'product',$local+['texts'=>['fr'=>$french,'en'=>$en]],true,[])['id'];
$tool=present($copy,false,[],[])['products'][$id];
ok($tool['name']===$french['name'] && $tool['en']===$en,'création bilingue au comptoir');
action($copy,'product',$local+['id'=>$id,'name'=>'Nouveau nom'],true,[]);
ok($copy['products'][$id]['en']===$en,'un ancien formulaire ne supprime pas la traduction anglaise');
$copy['products'][$id]['reviewLine']=10;
action($copy,'product.translate',['id'=>$id,'texts'=>['fr'=>$french]],true,[]);
ok(!isset(present($copy,false,[],[])['products'][$id]),'aucune publication d’un équipement privé traduit');
