<?php
namespace LX;

function request(string $url,array $headers,?string $payload=null):array {
    $h=curl_init($url);
    curl_setopt_array($h,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_HTTPHEADER=>$headers,
        CURLOPT_CONNECTTIMEOUT=>4,CURLOPT_TIMEOUT=>10,CURLOPT_FOLLOWLOCATION=>false]);
    if ($payload!==null) curl_setopt($h,CURLOPT_POSTFIELDS,$payload);
    $result=curl_exec($h); $code=curl_getinfo($h,CURLINFO_RESPONSE_CODE);
    check($code>=200 && $code<300 && $result,'Service externe indisponible. Vérifiez les paramètres.');
    return json_decode($result,true,512,JSON_THROW_ON_ERROR);
}
function catalogPath(string $company=''):string {
    return '/index.php?option=com_locationxpress'.($company!==''?'&company='.rawurlencode($company):'');
}
function linkFor(array $cfg,array $j):string {
    return rtrim($cfg['site']??'','/').catalogPath($cfg['company']??'').'#dossier/'.$j['id'].'/'.$j['token'];
}
function deliveryMode(array $cfg,string $channel):string {
    if (!empty($cfg['test_'.$channel])) return 'test';
    if (($cfg['customer_'.$channel]??false)!==true || !str_starts_with($cfg['delivery_site']??'','https://')) return 'simulation';
    if ($channel==='sms' && (empty($cfg['sid']) || empty($cfg['auth']) || empty($cfg['from']))) return 'simulation';
    return 'client';
}
function smsNumber(string $to):string {
    $number=preg_replace('/[\s().-]/','',$to);
    check((bool)preg_match('/^\+?1?(\d{10})$/D',$number,$match),'Numéro SMS invalide.');
    return '+1'.$match[1];
}
function transmit(array $cfg,string $channel,string $to,string $subject,string $body,string $language='fr'):void {
    if ($channel==='email') {
        $headers=['MIME-Version'=>'1.0','Content-Type'=>'text/plain; charset=UTF-8','Content-Transfer-Encoding'=>'quoted-printable'];
        if (!empty($cfg['mail_from'])) {
            check(filter_var($cfg['mail_from'],FILTER_VALIDATE_EMAIL),'Expéditeur invalide.');
            $headers['From']='LocationXpress <'.$cfg['mail_from'].'>';
        }
        $mailer=$cfg['mailer']??'mail';
        if (!empty($cfg['brand']['logo']) || !empty($cfg['activation'])) {
            [$headers['Content-Type'],$message]=brandedMessage($body,$cfg['brand']['company'],$cfg['brand']['logo']??'',$language,!empty($cfg['activation']));
            unset($headers['Content-Transfer-Encoding']);
        } else $message=quoted_printable_encode(str_replace("\n","\r\n",str_replace("\r",'',$body)));
        check($mailer($to,mb_encode_mimeheader($subject,'UTF-8','B'),$message,$headers),'Courriel non transmis.');
        return;
    }
    check(!empty($cfg['sid']) && !empty($cfg['auth']) && !empty($cfg['from']),'Configuration SMS incomplète.');
    $http=$cfg['smsRequest']??__NAMESPACE__.'\\request';
    $answer=$http('https://api.twilio.com/2010-04-01/Accounts/'.rawurlencode($cfg['sid']).'/Messages.json',
        ['Authorization: Basic '.base64_encode($cfg['sid'].':'.$cfg['auth'])],
        http_build_query(['To'=>$to,'From'=>$cfg['from'],'Body'=>$body]));
    check(!empty($answer['sid']) && in_array($answer['status']??'',['accepted','queued','sending','sent','delivered'],true),'SMS non accepté.');
}
// A real contract (Square or counter) and a verified customer are required.
// Test destinations take precedence. Neither personal details nor credentials go to logs.
function envelope(array $s,array $cfg,array $m):?array {
    $channel=$m['channel']; $mode=deliveryMode($cfg,$channel);
    if ($mode==='simulation') return null;
    $job=$s['jobs'][$m['id']]??null;
    $test=$mode==='test';
    if (!$test && (!in_array($job['gateway']['env']??'',['production','counter'],true) ||
        empty($s['customers'][$job['cid']]['consent']) || (!empty($m['reminder']) && !($cfg['reminders_'.$channel]??true)))) return null;
    $to=$test?$cfg['test_'.$channel]:$m['to'];
    if ($channel==='email') {
        check(filter_var($to,FILTER_VALIDATE_EMAIL),'Adresse courriel invalide.');
    } else $to=smsNumber($to);
    $body=$m['body'];
    $site=$test?($cfg['site']??''):$cfg['delivery_site'];
    if ($job && $job['state']!=='cancel' && $site) {
        $sale=!empty($job['sale']) && $job['total']>paid($job);
        $label=($m['language']??'fr')==='en'?($sale?'View and pay for your order':'View your file'):
            ($sale?'Consulter et payer la vente':'Consulter le dossier');
        $body.="\n".$label."\n".linkFor(['site'=>$site]+$cfg,$job);
    }
    return compact('to','body','test','channel');
}
function deliver(array &$s,array $cfg,array $keys):void {
    $cfg['brand']=$s['config'];
    foreach($keys as $key) {
        $m=&$s['messages'][$key];
        try {
            $mail=envelope($s,$cfg,$m);
            if (!$mail) {$m['status']='Simulé';continue;}
            $language=$m['language']??'fr';
            $prefix=$mail['test']?($language==='en'?'[Demo] ':'[Démo] '):'';
            transmit($cfg,$mail['channel'],$mail['to'],$prefix.$m['subject'],$prefix.$mail['body'],$language);
            $m['status']=$mail['test']?'Test transmis':'Transmis au service';
        } catch (\Throwable) {$m['status']='Échec de transmission';}
    }
}
