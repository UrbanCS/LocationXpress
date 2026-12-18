<?php
namespace LX;

function moneyInput(array $in):int {
    $raw=str_replace(',','.',field($in,'value',14,true));
    check(preg_match('/^\d{1,8}(?:\.\d{1,2})?$/D',$raw),'Entrez un montant positif, avec deux décimales au maximum.');
    $amount=(int)round((float)$raw*100);
    check($amount>0,'Montant positif requis.');
    return $amount;
}
function held(array $j):int {
    $held=0;
    foreach ($j['deposits']??[] as $d) $held+=$d['op']==='receive'?$d['amount']:-$d['amount'];
    return $held;
}
function deposit(array &$s,array &$j,array $in):void {
    $op=field($in,'operation',12,true);
    $amount=moneyInput($in);
    check(!$j['sale'] && in_array($j['state'],['booked','active','done'],true),'Dossier non admissible au dépôt.');
    check(in_array($op,['receive','release','retain'],true) && !empty($in['confirmed']),'Confirmez le mouvement du dépôt au comptoir.');
    check($op==='receive'?$j['state']!=='done':$amount<=held($j),'Montant supérieur au dépôt disponible ou dossier terminé.');
    $method=field($in,'method',25,true);
    check(in_array($method,['Comptant','Virement','Terminal externe'],true),'Mode inconnu.');
    $reason=field($in,'reason',150,true);
    $j['deposits'][]=compact('op','amount','method','reason')+['at'=>$s['now'],'ref'=>'G-'.(++$s['serial'])];
}
function pendingRefund(array $j):bool {
    foreach ($j['refunds']??[] as $r) if ($r['status']==='pending') return true;
    return false;
}
function finishRefund(array &$s,array &$j,int $index):void {
    $r=&$j['refunds'][$index];
    check($r['status']==='pending','Remboursement déjà traité.');
    $r['status']='complete';
    $r['at']=$s['now'];
    $r['credit']='A-'.(++$s['serial']);
    // An equal credit cancels the refunded part of the receivable. Do not
    // reopen the original charge or free rental inventory automatically.
    notify($s,$j['id'],'Remboursement de '.cad($r['amount']).' · '.$r['credit'],
        'Refund of '.englishCad($r['amount']).' · '.$r['credit']);
}
function prepareRefund(array &$s,array &$j,array $in):void {
    check(!pendingRefund($j) && !$j['pending'],'Vérifiez la transaction en attente.');
    $ref=field($in,'ref',192,true);
    $p=null;
    foreach ($j['payments'] as $payment) if ($payment['ref']===$ref) $p=$payment;
    check($p,'Paiement introuvable.');
    $amount=moneyInput($in);
    $remaining=$p['amount'];
    foreach ($j['refunds']??[] as $r) if ($r['ref']===$ref && $r['status']==='complete') $remaining-=$r['amount'];
    check($amount<=$remaining,'Montant supérieur au solde remboursable.');
    $reason=field($in,'reason',120,true);
    $square=in_array($p['method'],['Square','Square Sandbox'],true);
    check(!empty($in['confirmed']) && (!$square || ($in['confirmation']??'')==='REMBOURSER'),'Confirmez le remboursement.');
    if ($square) check(($j['gateway']['env']??'')===($p['method']==='Square'?'production':'sandbox'),'Environnement de paiement incorrect.');
    $j['refunds'][]=compact('ref','amount','reason','square')+['method'=>$p['method'],'at'=>$s['now'],'status'=>'pending',
        'key'=>bin2hex(random_bytes(16)),'provider'=>''];
    if (!$square) finishRefund($s,$j,array_key_last($j['refunds']));
}
function checkRefund(array &$s,array &$j,SquareGateway $gateway,bool $submit):string {
    $index=array_key_last($j['refunds']??[]);
    check($index!==null && $j['refunds'][$index]['status']==='pending','Aucun remboursement à vérifier.');
    $r=&$j['refunds'][$index];
    if (!$submit && !$r['provider']) return 'À vérifier dans Square. Une reprise explicite est nécessaire.';
    try {$reply=$gateway->refund($j['gateway'],$r);}
    catch (\Throwable) {return 'Réponse incertaine. Vérifiez dans Square avant de reprendre.';}
    $r['provider']=$reply['id'];
    if ($reply['status']==='COMPLETED') {
        finishRefund($s,$j,$index);
        return 'Remboursement confirmé par Square.';
    }
    if (in_array($reply['status'],['FAILED','REJECTED'],true)) {
        $r['status']='failed';
        return 'Remboursement refusé par Square.';
    }
    return 'Vérification Square en attente.';
}
function publicFinance(array &$j,bool $admin):void {
    if (isset($j['refunds'])) foreach ($j['refunds'] as &$r) {
        unset($r['key']);
        if (!$admin) unset($r['reason'],$r['provider'],$r['ref']);
    }
    if (!$admin && isset($j['deposits'])) foreach ($j['deposits'] as &$d) unset($d['reason']);
}
