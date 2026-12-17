<?php
namespace LX;

function driverDirectory(string $base,string $company):array {
    return accessRegistry($base,function(&$db)use($company){
        $drivers=[];
        foreach($db['people'] as $person) {
            if (!empty($person['driver']) && !empty($person['employee']) && ($person['company']??'')===$company &&
                (!empty($person['password']) || ($person['until']??0)>time()))$drivers[$person['login']]=$person['name'];
        }
        return [$drivers];
    })[0];
}
function routeWhen(array $j,string $leg):int {
    return $j['route'][$leg]['at']??($leg==='out'?$j['start']:$j['end']);
}
function routeAddress(array $s,array $j):string {
    return $j['delivery']?:($s['customers'][$j['cid']]['address']??'');
}
function roadJob(array $j):bool {
    return !$j['sale'] && (!empty($j['delivery']) || ($j['response']??'')==='Ramassage demandé');
}
function routeDay(array $s,string $actor,string $date):array {
    $visits=[];
    foreach ($s['jobs'] as $j) {
        if (!in_array($j['state'],['booked','active'],true) || !roadJob($j))continue;
        foreach(['out','back'] as $leg){
            $at=routeWhen($j,$leg);
            if (($j['route'][$leg]['login']??'')!==$actor || date('Y-m-d',$at)!==$date || ($leg==='out' && !$j['delivery']))continue;
            $c=$s['customers'][$j['cid']];
            $visits[]=['id'=>$j['id'],'leg'=>$leg,'at'=>$at,'name'=>$c['name'],'phone'=>$c['phone'],'address'=>routeAddress($s,$j),
                'items'=>array_map(fn($l)=>$l['qty'].' × '.$l['name'],$j['lines']),
                'photos'=>array_values(array_map(fn($i)=>$i['at'],$j['proofs'][$leg]??[]))];
        }
    }
    usort($visits,fn($a,$b)=>$a['at']<=>$b['at']);
    return ['driver'=>true,'visits'=>$visits,'date'=>$date,'now'=>$s['now'],'version'=>$s['version'],'rights'=>[]];
}
function proofFilename(string $hash):string {
    check(preg_match('/^[a-f0-9]{64}$/D',$hash),'Photo inconnue.');
    return 'proof-'.$hash.'.jpg';
}
function captureProof(string $raw):string {
    check(strlen($raw)<4100000,'Photo trop volumineuse.');
    $bytes=base64_decode($raw,true);$info=$bytes?@getimagesizefromstring($bytes):false;
    check($info && in_array($info[2],[IMAGETYPE_JPEG,IMAGETYPE_PNG,IMAGETYPE_WEBP],true) &&
        max($info[0],$info[1])<=4096 && $info[0]*$info[1]<=6000000,'Photo illisible ou trop grande.');
    $image=@imagecreatefromstring($bytes);
    check($image,'Impossible de lire la photo.');
    if (max($info[0],$info[1])>1500)$image=imagescale($image,(int)round(1500*$info[0]/max($info[0],$info[1])));
    ob_start();
    try{check(imagejpeg($image,null,82),'Conversion impossible.');return ob_get_contents();}
    finally{ob_end_clean();}
}
function routeOperation(array &$s,string $op,array $in,array $ctx,string $dir):array {
    $id=(int)($in['id']??0); $j=$s['jobs'][$id]??null;
    check($j && !$j['sale'] && in_array($j['state'],['booked','active','done'],true),'Contrat non disponible.');
    if ($op==='route.assign'){
        check(roadJob($j) && $j['state']!=='done','Choisissez un contrat avec livraison ou cueillette.');
        $plan=[];
        foreach (['out','back'] as $leg) {
            $login=field($in,$leg,40);$time=field($in,$leg.'At',16);
            check($login==='' || isset($ctx['drivers'][$login]),'Livreur non disponible dans cette entreprise.');
            check(!$login || ($leg==='back' || $j['delivery']),'Aucune livraison prévue.');
            if ($login)check(routeAddress($s,$j)!=='','Complétez l’adresse du client.');
            $plan[$leg]=['login'=>$login];
            if($time!=='')$plan[$leg]['at']=stamp($time);
        }
        check(($plan['out']['at']??$j['start'])<=($plan['back']['at']??$j['end']),'La cueillette doit suivre la livraison.');
        $s['jobs'][$id]['route']=$plan;
        return compact('id');
    }
    $leg=field($in,'leg',4);
    check(in_array($leg,['out','back'],true),'Étape inconnue.');
    if (!empty($ctx['driver'])) {
        check(roadJob($j) && ($j['route'][$leg]['login']??'')===$ctx['actor'] && $j['state']!=='done'
            && date('Y-m-d',routeWhen($j,$leg))===date('Y-m-d',$s['now']) && ($leg==='back'||$j['delivery']),'Arrêt non attribué pour cette journée.');
    }
    $proofs=$j['proofs'][$leg]??[];
    if ($op==='proof.view'){
        $entry=$proofs[(int)($in['index']??-1)]??null;
        check($entry,'Photo non disponible.');
        if ($dir==='')return ['image'=>$s['demoProofs'][$entry['hash']],'at'=>$entry['at'],'author'=>'Démo'];
        $file=$dir.'/'.proofFilename($entry['hash']);
        check(is_file($file) && !is_link($file) && hash_file('sha256',$file)===$entry['hash'],'Photo indisponible.');
        return ['image'=>base64_encode(file_get_contents($file)),'at'=>$entry['at'],'author'=>$entry['author']];
    }
    check($op==='proof.add' && count($proofs)<12,'Maximum de 12 photos par étape.');
    $jpg=captureProof(field($in,'image',4100000,true));$hash=hash('sha256',$jpg);
    check(!in_array($hash,array_column($proofs,'hash'),true),'Cette photo est déjà enregistrée.');
    $file=$dir.'/'.proofFilename($hash);
    if ($dir==='')$s['demoProofs'][$hash]=base64_encode($jpg);
    elseif (!is_file($file)) privateWrite($file,$jpg);
    $s['jobs'][$id]['proofs'][$leg][]=['at'=>$s['now'],'author'=>$ctx['actor'],'hash'=>$hash];
    return compact('id');
}
