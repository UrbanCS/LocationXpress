<?php
// CLI maintenance only. Use a reviewed file outside the web root with an
// explicit list of tenants. Never update inventory or create new products.
if(PHP_SAPI!=='cli')exit;
use function LX\{gate,locations,loadState,saveState,check,inCatalog,field};

function translatedCatalog(array $state,array $fr):array {
    $seen=[];$sources=[];$changed=0;
    check(count($fr)>0,'Empty translation set');
    foreach($state['products'] as $id=>$p){
        if(!inCatalog($p))continue;
        $sku=$p['sku'];
        check(!isset($seen[$sku]) && isset($fr[$sku]) && !empty($p['source']) &&
            $sku==='JCR-'.strtoupper(substr(hash('sha256',$p['source']),0,10)),'Unexpected product '.$sku);
        $seen[$sku]=true;
        $entry=$fr[$sku];
        $source=field($entry,'source',350);
        if($source!==''){
            check(!isset($sources[$source]) && preg_match('~^https://www\.jconnellyrental\.com/produits-location/[a-z0-9_%-]+/$~iD',$source),'Source '.$sku);
            $sources[$source]=true;
        }
        $text=['name'=>field($entry,'name',100,true),'cat'=>field($entry,'cat',60,true),
            'details'=>field($entry,'details',30000,true),'source'=>$source];
        check(count($text)===count($entry) && str_contains($text['details'],'## Caractéristiques'),'Check content '.$sku);
        foreach($text as $key=>$value)check($entry[$key]===$value,'Invalid field '.$sku);
        if(isset($p['fr'])){
            check($p['fr']===$text,'Existing translation differs '.$sku);
            continue;
        }
        $state['products'][$id]['fr']=$text;
        $changed++;
    }
    check(count($seen)===count($fr),'Product list changed');
    if($changed)$state['version']++;
    return $state;
}

function applyCatalogTranslations(string $base,array $tenants,array $fr,string $mode):void {
    check(in_array($mode,['before','publish','after'],true),'Unknown operation');
    $lock=gate($base,true);
    $written=[];
    try {
        $paths=locations($base);
        $old=$new=[];
        foreach($tenants as $tenant){
            check(isset($paths[$tenant])&&!isset($old[$tenant]),'Unknown or duplicate tenant');
            $old[$tenant]=loadState($base,$tenant,$paths[$tenant].'/data.json');
            $new[$tenant]=translatedCatalog($old[$tenant],$fr);
            if($mode==='after')check($old[$tenant]===$new[$tenant],'Incomplete publication');
        }
        if($mode==='publish'){
            foreach($tenants as $tenant){
                if($new[$tenant]===$old[$tenant])continue;
                $path=$paths[$tenant].'/data.json';
                saveState($base,$tenant,$path,$new[$tenant],$old[$tenant]);
                $written[]=$tenant;
                check(loadState($base,$tenant,$path)===$new[$tenant],'Readback failed');
            }
        }
    }catch(Throwable $e){
        foreach(array_reverse($written) as $tenant)
            saveState($base,$tenant,$paths[$tenant].'/data.json',$old[$tenant],$new[$tenant]);
        throw $e;
    }finally{fclose($lock);}
}
