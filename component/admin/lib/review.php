<?php
namespace LX;
require_once __DIR__.'/import.php';

// This count export has two distinct inventory columns. Keep the complete source
// rows and their Excel numbers. Never translate costs or counts into live products.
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
    $meta=['company'=>$state['config']['company'],'tenant'=>$tenant,'active'=>count($state['products']),
        'catalogHash'=>hash('sha256',json_encode($state['products'],JSON_THROW_ON_ERROR))];
    if ($op==='preview' || $op==='import') {
        check(field($in,'tenant',32,true)===$tenant,'L’entreprise a changé. Rouvrez son inventaire privé.');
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
