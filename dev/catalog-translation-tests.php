<?php
require dirname(__DIR__).'/component/admin/lib/store.php';
require __DIR__.'/catalog-translations.php';
use function LX\{seed,updateProduct,present};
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
