<?php
namespace LX;
require_once __DIR__.'/import.php';

// This count export has two distinct inventory columns. Keep the complete source
// rows and their Excel numbers. Never infer rental prices or quantities from them.
const COUNT_COLUMNS=['Item','Description',"Code d'Extension",'Numéro de Série','Localisation','Bin',
    'Qté inventaire','Qté louée','Qté Capturée','Qté Rés/Comm','Qté Sous-L BC','Différence',
    'Coût','Coût BTI','Total','Fichier','Matricule','Qté inventaire','Après'];

function countRows(string $bytes):array {
    check(str_starts_with($bytes,'PK') && strlen($bytes)<=5000000,'Sélectionnez un classeur XLSX de 5 Mo maximum.');
    $lines=sheet($bytes,true);
    check(array_map('trim',$lines[1]??[])===COUNT_COLUMNS,'Le format attendu est le relevé de comptage de 19 colonnes, de « Item » à « Après ».');
    unset($lines[1]);
    $rows=[];
    foreach ($lines as $n=>$cells) {
        if (!array_filter($cells,fn($v)=>trim($v)!=='')) continue;
        check(max(array_keys($cells))<count(COUNT_COLUMNS) && trim($cells[0]??'')!=='',"Ligne $n · vérifiez le code et les colonnes.");
        $row=array_replace(array_fill(0,count(COUNT_COLUMNS),''),$cells);
        foreach ([6,7,8,9,10,11,17,18] as $c) {
            check((bool)preg_match('/^-?[0-9]{1,12}$/D',trim($row[$c])),"Ligne $n · quantité invalide en colonne ".chr(65+$c).'.');
        }
        $rows[$n]=$row;
    }
    check(count($rows)>0,'Aucune ligne à importer.');
    return $rows;
}

function countSummary(array $rows):array {
    $codes=[];$pairs=[];$flags=[];
    $totals=['lines'=>count($rows),'gap'=>0,'negative'=>0,'afterNegative'=>0,'missing'=>0,'serial'=>0,'repeated'=>0];
    foreach ($rows as $n=>$v) {
        $code=mb_strtoupper(trim($v[0]));
        $codes[$code]=true;
        $extension=mb_strtoupper(trim($v[2]));
        if ($extension!=='') $pairs[$code][$extension][]=$n;
        $flags[$n]=[];
        foreach (['gap'=>(int)$v[11]!==0,'negative'=>(int)$v[6]<0 || (int)$v[17]<0,
            'afterNegative'=>(int)$v[18]<0,'missing'=>trim($v[1])===''] as $key=>$flag) {
            if ($flag) {$totals[$key]++;$flags[$n][]=$key;}
        }
        if (trim($v[3])!=='') $totals['serial']++;
    }
    foreach ($pairs as $group) foreach ($group as $numbers) {
        if (count($numbers)<2) continue;
        $totals['repeated']++;
        foreach ($numbers as $n) $flags[$n][]='repeated';
    }
    $totals['codes']=count($codes);
    return ['totals'=>$totals,'flags'=>$flags];
}

function stockReview(array &$state,string $op,array $in,string $tenant,int $now):array {
    $review=$state['stockReview']??null;
    $meta=['company'=>$state['config']['company'],'tenant'=>$tenant,'active'=>count(array_filter($state['products'],fn($p)=>empty($p['archivedAt']))),
        'catalogHash'=>hash('sha256',json_encode($state['products'],JSON_THROW_ON_ERROR))];
    if ($op==='preview' || $op==='import') {
        check(field($in,'tenant',32,true)===$tenant,'L’entreprise a changé. Rouvrez Inventaire complet.');
        $bytes=is_string($in['file']??null)?base64_decode($in['file'],true):false;
        check($bytes!==false,'Fichier illisible.');
        $hash=hash('sha256',$bytes);
        check(!$review || $review['sourceHash']===$hash,'Un autre relevé est déjà enregistré. Aucun remplacement effectué.');
        if ($op==='import') check(field($in,'sourceHash',64,true)===$hash,'Le fichier a changé. Relancez la vérification.');
        if (!$review) {
            $review=['sourceHash'=>$hash,'rows'=>countRows($bytes),'imported'=>$now,'revision'=>1,'checks'=>[]];
            if ($op==='import') $state['stockReview']=$review;
        }
    } elseif ($op==='check') {
        check($review && field($in,'tenant',32,true)===$tenant && field($in,'sourceHash',64,true)===$review['sourceHash']
            && ($in['revision']??null)===$review['revision'],'Le relevé a changé. Rouvrez-le avant de continuer.');
        $n=(int)($in['line']??0);
        check(isset($review['rows'][$n]) && is_bool($in['checked']??null),'Ligne ou statut invalide.');
        $note=field($in,'note',500);
        if ($note==='' && !$in['checked']) unset($review['checks'][$n]);
        else $review['checks'][$n]=['checked'=>$in['checked'],'note'=>$note,'at'=>$now];
        $review['revision']++;
        $state['stockReview']=$review;
    } else check($op==='info','Action inconnue.');
    if (!$review) return $meta;
    $summary=countSummary($review['rows']);
    $meta['rowsHash']=hash('sha256',json_encode($review['rows'],JSON_THROW_ON_ERROR));
    if ($op==='preview') return $meta+['sourceHash'=>$review['sourceHash'],'totals'=>$summary['totals']];
    return $meta+$review+$summary+['columns'=>COUNT_COLUMNS];
}

// Keep every source row intact. Repeated equipment identifiers share one
// capacity, even when two users start from different rows of the count.
function reviewGroups(array $rows):array {
    $first=$groups=[];
    foreach ($rows as $n=>$row) {
        $key=json_encode(array_map(fn($v)=>mb_strtoupper(trim($v)),[$row[0],$row[2],$row[3]]),JSON_THROW_ON_ERROR);
        $groups[$n]=$first[$key]??=$n;
    }
    return $groups;
}
function reviewProducts(array $s):array {
    $linked=[];
    foreach ($s['products'] as $p) if (isset($p['reviewLine'])) $linked[$p['reviewLine']]=$p;
    return $linked;
}
function reviewView(array $result,array $state,array $ctx):array {
    if (!canBookInventory($ctx)) return $result;
    $restricted=empty($ctx['manager']) && empty($ctx['reviewCompany']);
    if ($restricted) {
        // Rental staff do not inherit access to acquisition costs, private
        // notes, supplier information, raw counts or validation controls.
        $result=array_intersect_key($result,array_flip(['tenant','company','sourceHash','rows']));
        $result['limited']=true;
        if (isset($result['rows'])) {
            $result['rows']=array_map(fn($row)=>array_slice($row,0,4),$result['rows']);
        }
    }
    if (!isset($result['rows'])) return $result;
    $linked=[];
    foreach (reviewProducts($state) as $n=>$p) {
        $linked[$n]=array_intersect_key($p,array_flip(['name','stock','half','day','week','month']));
        if (!empty($p['archivedAt'])) $linked[$n]['archived']=true;
    }
    $result['booking']=['version'=>$state['version'],'groups'=>reviewGroups($result['rows']),
        'linked'=>$linked,'tax'=>$state['config']['tax'],'setup'=>in_array('inventory',$ctx['rights'],true),
        'delegated'=>!empty($ctx['reviewCompany'])];
    return $result;
}
function reviewSelection(array $s,array $in,string $tenant):array {
    $review=$s['stockReview']??null;
    check($review && field($in,'tenant',32,true)===$tenant && ($in['sourceHash']??'')===$review['sourceHash'],
        'Rouvrez l’inventaire de l’entreprise avant de réserver.');
    check(($in['version']??null)===$s['version'],'Les données ont changé. Rouvrez Inventaire complet pour vérifier les disponibilités et tarifs.');
    $items=$in['items']??null;
    check(is_array($items) && count($items)>0 && count($items)<=50,'Choisissez de 1 à 50 équipements.');
    $groups=reviewGroups($review['rows']);
    $linked=reviewProducts($s);
    $selection=[];
    foreach ($items as $item) {
        check(is_array($item) && is_int($item['line']??null) && isset($groups[$item['line']]),'Ligne inconnue.');
        $n=$groups[$item['line']];
        check(empty($linked[$n]['archivedAt']),'Équipement archivé. Rouvrez l’inventaire ou contactez le responsable.');
        check(!isset($selection[$n]),'Deux lignes désignent le même équipement. Ajustez la quantité sur une seule ligne.');
        $selection[$n]=$item;
    }
    return $selection;
}
function reviewAvailability(array $s,array $in,string $tenant):array {
    $selection=reviewSelection($s,$in,$tenant);
    $from=stamp(field($in,'start')); $to=stamp(field($in,'end')); duration($from,$to);
    $linked=reviewProducts($s); $stock=[];
    foreach ($selection as $n=>$item) {
        $stock[$n]=isset($linked[$n])?available($s,$linked[$n]['id'],$from,$to):null;
    }
    return ['stock'=>$stock];
}
// Called under the company's write lock. A failed reservation persists neither
// a product nor a customer. No caller-supplied product ID or gateway is trusted.
function reviewReserve(array &$s,array $in,array $ctx,array $settings):array {
    $items=reviewSelection($s,$in,$ctx['company']);
    $linked=reviewProducts($s); $lines=[];
    $delegated=!empty($ctx['reviewCompany']);
    foreach ($items as $n=>$item) {
        if (isset($linked[$n])) {
            check(!isset($item['setup']),'Cet équipement est déjà configuré. Rouvrez l’inventaire.');
            $pid=$linked[$n]['id'];
        } else {
            check(in_array('inventory',$ctx['rights'],true),'Demandez au responsable de confirmer le stock et les tarifs.');
            $setup=$item['setup']??null;
            check(is_array($setup) && ($setup['confirmed']??null)===true,'Confirmez la quantité et les tarifs de location.');
            $row=$s['stockReview']['rows'][$n];
            $sku='LX-INV-'.$n.'-'.mb_substr(trim($row[0]),0,20);
            $p=product(['sku'=>$sku,'stock'=>countUnits($setup['stock']??0,1)]+
                array_intersect_key($setup,array_flip(['name','cat','half','day','week','month'])));
            $pid=updateProduct($s,$p+['reviewLine'=>$n],0);
            auditChange($s,'review.product',$ctx['actor']??'Personnel',$pid);
        }
        $lines[]=compact('pid')+['qty'=>countUnits($item['qty']??0,1)];
    }
    $cid=(int)($in['cid']??0);
    check(!$delegated || !$cid,'Saisissez les coordonnées du client pour cette réservation.');
    if (!$cid) {
        check(in_array('customers',$ctx['rights'],true) && is_array($in['client']??null),'Sélectionnez un client.');
        $cid=nextId($s['customers']);
        $c=customer(['type'=>'cash','channel'=>'none','consent'=>false,'note'=>'']+$in['client']);
        $s['customers'][$cid]=$c+['id'=>$cid];
    }
    $order=['state'=>'booked','cid'=>$cid,'lines'=>$lines]+array_intersect_key($in,array_flip(
        ['start','end','jobLanguage','handoff','destination','delivery','driver','note','realOrder','paymentMode','counter']));
    check(stamp(field($order,'start'))>=$s['now']-59,'Choisissez un départ à venir.');
    field($order,'handoff',12,true);
    if ($delegated) $id=addJob($s,$order,false,['env'=>'counter']);
    else $id=action($s,'create',$order,true,$settings)['id'];
    return ['id'=>$id,'total'=>$s['jobs'][$id]['total']];
}
