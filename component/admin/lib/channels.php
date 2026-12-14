<?php
namespace LX;

require_once __DIR__.'/vault.php';
require_once __DIR__.'/providers.php';

// Only server-side configuration can select the public origin and sender used by cron.
const DELIVERY_ORIGIN='https://locationxpress.ca';
const DELIVERY_SENDER='locationxpress@locationxpress.ca';

function channelSettings(array $legacy,array $channels):array {
    if (!$channels) return $legacy;
    $legacy['delivery_site']=DELIVERY_ORIGIN;
    if (!empty($channels['invoiceProfile'])) $legacy['invoiceProfile']=$channels['invoiceProfile'];
    foreach (['email','sms'] as $key) {
        if (!isset($channels[$key])) continue;
        $c=$channels[$key];
        $legacy['customer_'.$key]=!empty($c['enabled']) && !empty($c['confirmed']);
        $legacy['reminders_'.$key]=!empty($c['reminders']);
        if ($key==='email') $legacy['mail_from']=DELIVERY_SENDER;
        else foreach (['sid','auth','from'] as $field) $legacy[$field]=$c[$field]??'';
    }
    return $legacy;
}
function channelInfo(array $channels,array $settings,int $now):array {
    $info=['revision'=>$channels['revision']??'','delegated'=>!empty($channels['delegated'])];
    foreach (['email','sms'] as $key) {
        $c=$channels[$key]??[];
        $info[$key]=[
            'mode'=>deliveryMode($settings,$key),
            'configured'=>$key==='email' || !empty($c['auth']),
            'sender'=>$key==='email'?DELIVERY_SENDER:(empty($c['from'])?'':'••• '.substr($c['from'],-4)),
            'tested'=>$c['tested']??0,'confirmed'=>$c['confirmed']??0,
            'reference'=>$c['reference']??'','confirmable'=>($c['tested']??0)>$now-86400 && !empty($c['reference']),
            'reminders'=>deliveryMode($settings,$key)==='client' && ($settings['reminders_'.$key]??true)
        ];
    }
    $info['inbox']=$channels['inbox']??['email'=>'','enabled'=>false];
    $info['invoiceProfile']=$channels['invoiceProfile']??null;
    $info['inboxTest']=$channels['inboxTest']??0;
    return $info;
}

// Staff alerts never include any public form content, personal data or session links.
function inquiryAlert(array $settings,array $channels,string $company,?int $request=null):void {
    $destination=$channels['inbox']??[];
    check(!empty($destination['enabled']) && filter_var($destination['email']??'',FILTER_VALIDATE_EMAIL),'Activez une adresse valide pour les demandes.');
    $reference=$request===null?'TEST-001':(string)$request;
    $title=($request===null?'[TEST] ':'').'LocationXpress - Nouvelle demande nº '.$reference;
    $body="Espace · ".$company."\nDemande nº ".$reference."\n";
    $body.=$request===null?'Essai fictif. Aucune demande à traiter.':'Ouvrez la rubrique Demandes dans votre espace de gestion pour la consulter.';
    unset($settings['brand']);
    transmit(['mail_from'=>DELIVERY_SENDER]+$settings,'email',$destination['email'],$title,$body);
}
function invoiceProfile(array $input,array $previous):array {
    $profile=['company'=>field($input,'company',80,true),'address'=>field($input,'address',180,true),
        'phone'=>field($input,'phone',32,true),'email'=>field($input,'email',150,true)];
    check(filter_var($profile['email'],FILTER_VALIDATE_EMAIL),'Courriel de facturation invalide.');
    $tmp=['config'=>$previous];
    if (!empty($input['remove']) || !empty($input['image'])) applyBrand($tmp,$input);
    if (!empty($tmp['config']['logo'])) $profile['logo']=$tmp['config']['logo'];
    return $profile;
}

// Called under the same workspace lock as cron. A diagnostic message never
// uses the customer queue and its destination is not retained.
function manageChannels(Vault $vault,array $channels,string $op,array $input,array $settings,array $ctx,int $now):array {
    $root=!empty($ctx['joomlaManager']);
    check(!empty($ctx['manager']) && ($root || (!empty($ctx['company']) && !empty($channels['delegated']))),'Accès aux avis refusé.');
    if ($op==='info') return channelInfo($channels,channelSettings($settings,$channels),$now);
    check(($input['revision']??null)===($channels['revision']??''),'Réglages modifiés. Rouvrez les communications.');
    $site=rtrim($ctx['site']??'','/');
    check(in_array($site,[DELIVERY_ORIGIN,'https://www.locationxpress.ca'],true),'Utilisez le site HTTPS de LocationXpress.');
    $channels['revision']=token();
    if ($op==='inbox') {
        check($root,'Destinataire réservé à Joomla.');
        $email=field($input,'email',150);
        $enabled=!empty($input['enabled']);
        check((!$enabled && $email==='') || filter_var($email,FILTER_VALIDATE_EMAIL),'Inscrivez une adresse de réception valide.');
        if (($channels['inbox']['email']??'')!==$email) unset($channels['inboxTest']);
        $channels['inbox']=compact('email','enabled');
    } elseif ($op==='inboxTest') {
        check($root && ($channels['inboxAttempt']??0)<=$now-60,'Test réservé à Joomla. Attendez une minute entre les essais.');
        $channels['inboxAttempt']=$now;
        $vault->write($channels);
        inquiryAlert($settings,$channels,$settings['brand']['company']);
        $channels['inboxTest']=$now;
    } elseif ($op==='invoiceProfile') {
        $channels['invoiceProfile']=invoiceProfile($input,$channels['invoiceProfile']??[]);
    } elseif ($op==='delegate') {
        check($root && !empty($ctx['company']),'Gestion réservée à Joomla.');
        $channels['delegated']=!empty($input['enabled']);
    } else {
        $key=field($input,'channel',5,true);
        check(in_array($key,['email','sms'],true),'Canal inconnu.');
        $email=$key==='email';
        check(empty($settings['test_'.$key]) && empty($settings['customer_'.$key]),'Retirez d’abord le réglage manuel du serveur pour ce canal.');
        $c=&$channels[$key];
        $c??=[];
        if ($op==='twilio') {
            check(!$email && empty($c['enabled']),'Suspendez les SMS avant de changer le compte.');
            $sid=field($input,'sid',34,true);
            $auth=field($input,'auth',64,true);
            $from=field($input,'from',16,true);
            check(preg_match('/^AC[a-fA-F0-9]{32}$/D',$sid) && preg_match('/^[a-fA-F0-9]{32}$/D',$auth),'Vérifiez le SID et le jeton Twilio.');
            check(preg_match('/^\+[1-9]\d{7,14}$/D',$from),'Entrez le numéro Twilio avec son préfixe international.');
            $c=compact('sid','auth','from');
        } elseif ($op==='remove') {
            check(!$email && empty($c['enabled']),'Suspendez les SMS avant de retirer le compte.');
            unset($channels[$key]);
        } elseif ($op==='test') {
            check($email || !empty($c['auth']),'Configurez Twilio avant de tester.');
            $to=field($input,'to',150,true);
            if ($email) check(filter_var($to,FILTER_VALIDATE_EMAIL),'Courriel de test invalide.');
            else $to=smsNumber($to);
            $history=array_values(array_filter($channels['attempts'][$key]??[],fn($at)=>$at>$now-3600));
            check(count($history)<5 && (!$history || end($history)<=$now-60),'Attendez une minute entre deux tests. Limite de cinq essais par heure.');
            $history[]=$now;
            $channels['attempts'][$key]=$history;
            $vault->write($channels);
            $reference=strtoupper(bin2hex(random_bytes(4)));
            $subject='LocationXpress - Test de reception '.$reference;
            $body="LocationXpress - Test $reference\nEssai des avis automatiques et des rappels de retour. Aucune location ni aucun paiement en cours pour ce test.";
            try {
                transmit(channelSettings($settings,$channels),$key,$to,$subject,$body);
            } catch (\Throwable) {
                throw new \DomainException('Transmission non confirmée. Vérifiez les réglages et la réception avant une nouvelle tentative. Rouvrez les communications.');
            }
            $c['tested']=$now;
            $c['reference']=$reference;
        } elseif ($op==='confirm') {
            check(!empty($c['reference']) && $c['tested']>$now-86400 && !empty($input['received']),'Confirmez la réception du test dans les 24 heures.');
            $c['confirmed']=$now;
            unset($c['reference']);
        } elseif ($op==='save') {
            $enabled=!empty($input['enabled']);
            check(!$enabled || !empty($c['confirmed']),'Confirmez la réception du test avant d’activer les envois.');
            $c['enabled']=$enabled;
            $c['reminders']=$enabled && !empty($input['reminders']);
        } else throw new \DomainException('Réglage inconnu.');
    }
    $vault->write($channels);
    return channelInfo($channels,channelSettings($settings,$channels),$now);
}
