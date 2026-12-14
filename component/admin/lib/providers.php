<?php
namespace LX;

function squareReady(array $cfg):bool {
    return !empty($cfg['square_sandbox_token']) && !empty($cfg['location_id']) && !empty($cfg['site']);
}
function request(string $url,array $headers,?string $payload=null):array {
    $h=curl_init($url);
    curl_setopt_array($h,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_HTTPHEADER=>$headers,
        CURLOPT_CONNECTTIMEOUT=>4,CURLOPT_TIMEOUT=>10,CURLOPT_FOLLOWLOCATION=>false]);
    if ($payload!==null) curl_setopt($h,CURLOPT_POSTFIELDS,$payload);
    $result=curl_exec($h); $code=curl_getinfo($h,CURLINFO_RESPONSE_CODE);
    check($code>=200 && $code<300 && $result,'Service externe indisponible. Vérifiez les paramètres.');
    return json_decode($result,true,512,JSON_THROW_ON_ERROR);
}
function square(array $cfg,string $path,?array $data=null):array {
    check(squareReady($cfg),'Square Sandbox indisponible.');
    return request('https://connect.squareupsandbox.com/v2/'.$path,['Content-Type: application/json',
        'Square-Version: 2026-11-18','Authorization: Bearer '.$cfg['square_sandbox_token']],$data?json_encode($data):null);
}
function linkFor(array $cfg,array $j):string {
    return rtrim($cfg['site']??'','/').'/index.php?option=com_locationxpress#dossier/'.$j['id'].'/'.$j['token'];
}
function startSquare(array $cfg,array $j,array $p):array {
    $result=square($cfg,'online-checkout/payment-links',[
        'idempotency_key'=>hash('sha256',$j['token'].json_encode($p).count($j['payments'])),
        'quick_pay'=>['name'=>'LocationXpress · L-'.$j['id'].' · '.$p['kind'],
            'price_money'=>['amount'=>$p['amount'],'currency'=>'CAD'],'location_id'=>$cfg['location_id']],
        'checkout_options'=>['redirect_url'=>linkFor($cfg,$j),'allow_tipping'=>false]]);
    $l=$result['payment_link']??[];
    check(!empty($l['order_id']) && str_starts_with($l['url']??'','https://'),'Lien Square manquant.');
    return ['order'=>$l['order_id'],'url'=>$l['url']];
}
function checkSquare(array $cfg,array $p):string {
    $o=square($cfg,'orders/'.rawurlencode($p['order']))['order']??[];
    check(($o['state']??'')==='COMPLETED' && $o['location_id']===$cfg['location_id'] &&
        $o['total_money']['currency']==='CAD' && $o['total_money']['amount']===$p['amount'],'Paiement Square non confirmé.');
    $id=$o['tenders'][0]['payment_id']??'';
    check($id,'Vérification du paiement en attente.');
    $r=square($cfg,'payments/'.rawurlencode($id))['payment']??[];
    check(($r['status']??'')==='COMPLETED' && $r['order_id']===$p['order'] &&
        $r['amount_money']['currency']==='CAD' && $r['amount_money']['amount']===$p['amount'],'Montant ou paiement non confirmé.');
    return $id;
}
// The demo can deliver only to dedicated test recipients specified outside the web root.
function deliver(array &$s,array $cfg):void {
    foreach($s['messages'] as &$m) {
        if ($m['status']!=='En attente') continue;
        $m['status']='Simulé';
        $body=$m['body'];
        if ($m['id'] && !empty($cfg['site'])) $body.="\n".linkFor($cfg,$s['jobs'][$m['id']]);
        try {
            if ($m['channel']==='email' && !empty($cfg['test_email']) && filter_var($cfg['test_email'],FILTER_VALIDATE_EMAIL)) {
                $sent=mail($cfg['test_email'],'=?UTF-8?B?'.base64_encode('[Démo] '.$m['subject']).'?=',$body,
                    ['Content-Type'=>'text/plain; charset=UTF-8']);
                $m['status']=$sent?'Test transmis':'Échec du test';
            } elseif ($m['channel']==='sms' && !empty($cfg['test_sms'])) {
                check(!empty($cfg['sid']) && !empty($cfg['auth']) && !empty($cfg['from']),'Configuration SMS incomplète.');
                request('https://api.twilio.com/2010-04-01/Accounts/'.rawurlencode($cfg['sid']).'/Messages.json',
                    ['Authorization: Basic '.base64_encode($cfg['sid'].':'.$cfg['auth'])],
                    http_build_query(['To'=>$cfg['test_sms'],'From'=>$cfg['from'],'Body'=>'[Démo] '.$body]));
                $m['status']='Test transmis';
            }
        } catch (\Throwable) {$m['status']='Échec du test';}
    }
}
