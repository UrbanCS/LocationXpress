<?php
namespace LX;

function catalogName(string $name):string {
    // A source title also contains "Rent aTopcon" without a space.
    $clean=trim(preg_replace('~^Rent\s+(?:(?:an?|the)\s+|a(?=Topcon\b))?~iu','',trim($name)));
    check($clean!=='','Nom de fiche manquant.');
    return $clean;
}

// Import only reviewed rental pages. Source prices are offers, not physical stock.
function syncCatalog(array &$s,array $in,bool $commit):array {
    $rows=$in['rows']??[];
    check(is_array($rows) && count($rows)>0 && count($rows)<=600,'Fichier catalogue invalide.');
    $known=$seen=$terms=[];$add=0;$hidden=[];
    foreach ($s['products'] as $id=>$p) {
        if (isset($p['source'])) $known[$p['source']]=$id;
        if (!empty($in['hideExamples']) && empty($p['archivedAt']) && empty($p['hidden']) && $id<=6 &&
            $p['sku']===['EX-17','EL-26','GE-08','SC-14','CO-90','PE-32'][$id-1]) {
            $hidden[]=$p['name'];$s['products'][$id]['hidden']=true;
        }
    }
    foreach ($rows as $r) {
        $url=field($r,'url',350,true);
        $img=field($r,'img',500,true);
        check(preg_match('~^https://www\.jconnellyrental\.com/en/rental-products/[a-z0-9_-]+/$~iD',$url) &&
            preg_match('~^https://pub-cdd804bab42743428e9e8d044bc0f665\.r2\.dev/uploads/[^?#]+?\.(?:jpg|jpeg|png|webp|avif)$~iD',$img),'Vérifiez la source des fiches et des photos.');
        check(!isset($seen[$url]),'Fiche répétée dans le fichier.');
        $seen[$url]=true;
        $term=field($r,'term',8,true);
        check(in_array($term,['day','week','ten'],true) && is_int($r['cents']) && $r['cents']>0 && $r['cents']<=100000000,'Durée ou tarif incorrect.');
        $terms[$term]=1+($terms[$term]??0);
        if (isset($known[$url]))continue;
        $p=product(['sku'=>'JCR-'.strtoupper(substr(hash('sha256',$url),0,10)),'name'=>catalogName(field($r,'name',100,true)),
            'cat'=>field($r,'cat',60,true),'details'=>field($r,'details',30000,true),$term==='week'?'week':'day'=>$r['cents']/100]);
        updateProduct($s,$p+['source'=>$url,'photo'=>$img,'term'=>$term,'offer'=>$r['cents']],0);
        $add++;
    }
    $hash=hash('sha256',json_encode([$s['version'],$s['config']['company'],$rows,$hidden],JSON_THROW_ON_ERROR));
    if ($commit) check(($in['confirm']??'')===$hash,'Le catalogue a changé. Vérifiez le fichier de nouveau.');
    return ['company'=>$s['config']['company'],'added'=>$add,'existing'=>count($rows)-$add,'hidden'=>$hidden,'terms'=>$terms,'hash'=>$hash];
}
// The record, SKU, original visibility and historical contract lines stay intact.
function archiveProduct(array &$s,int $id,bool $archive):array {
    check(isset($s['products'][$id]),'Équipement introuvable.');
    $p=&$s['products'][$id];
    check(empty($p['archivedAt'])===$archive,'Le statut de cet équipement a changé. Actualisez l’inventaire.');
    $p['archivedAt']=$archive?$s['now']:0;
    $notice=$archive?'Équipement archivé.':(inCatalog($p)?'Équipement rétabli dans l’inventaire et le catalogue public.':'Équipement rétabli hors catalogue public.');
    return compact('id','notice');
}
function saveProduct(array &$s,array $in,int $id):int {
    $old=$s['products'][$id]??[];
    $p=product($in,isset($old['source']));
    if (isset($old['source'])) {
        $term=field($in,'term',8)?:$old['term'];
        check(in_array($term,['day','ten','week'],true),'Période de location invalide.');
        $price=$p[$term==='week'?'week':'day'];
        check($price>0,'Renseignez le tarif publié.');
        $p+=['term'=>$term,'offer'=>$price];
    }
    $p['hidden']=!empty($in['hidden']) || isset($old['reviewLine']);
    $links=$in['accessories']??$old['accessories']??[];
    check(is_array($links) && count($links)<=40,'Sélectionnez au plus 40 accessoires.');
    // Existing archived links are dormant. A normal edit must not lose them.
    $dormant=array_filter($old['accessories']??[],fn($k)=>!empty($s['products'][$k]['archivedAt']));
    foreach($links as $other)check(is_int($other) && $other!==$id && isset($s['products'][$other]) &&
        (empty($s['products'][$other]['archivedAt']) || in_array($other,$dormant,true)),'Accessoire non valide.');
    $links=array_unique(array_merge($links,$dormant));
    check(count($links)<=40,'Maximum de 40 accessoires, y compris les accessoires archivés.');
    $p['accessories']=array_values($links);
    return updateProduct($s,$p,$id);
}
