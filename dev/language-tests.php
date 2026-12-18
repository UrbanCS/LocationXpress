<?php
// In-memory data only. Neither the mailer nor Twilio can reach a real destination.
require dirname(__DIR__).'/component/admin/lib/store.php';
use function LX\{seed,stamp,local,after,product,updateProduct,addJob,action,present,deliver,tick,mailingDraft,stageMailing,sendMailBatch};
$count=0;
function ok($condition,$message){
    global $count;
    if(!$condition)throw new Exception($message);
    echo ++$count.' · '.$message.PHP_EOL;
}
function refused($fn,$message){
    try{$fn();}catch(DomainException){ok(true,$message);return;}
    throw new Exception($message);
}
$now=stamp('2026-12-13T10:00');
$s=seed($now);
$s['messages']=$s['jobs']=$s['requests']=[];
$s['config']['logo']='';
$pid=updateProduct($s,product(['name'=>'Test','sku'=>'LX-TEST','cat'=>'Test','half'=>75,'day'=>100,'week'=>400,'month'=>1200,'stock'=>8]),0);
$c=['name'=>'Alex','type'=>'cash','kind'=>'person','channel'=>'both','email'=>'alex@example.invalid','phone'=>'6135550101','consent'=>true];
$cid=action($s,'customer',['language'=>'en']+$c,true,[])['id'];
action($s,'customer',['id'=>$cid]+$c,true,[]);
ok($s['customers'][$cid]['language']==='en','édition sans langue conserve la préférence');
refused(fn()=>action($s,'customer',['language'=>['fr']]+$c,true,[]),'langue non scalaire refusée');
$order=['state'=>'active','cid'=>$cid,'start'=>local($now),'end'=>local(after($now,1)),'lines'=>[['qty'=>1,'pid'=>$pid]]];
refused(fn()=>addJob($s,['jobLanguage'=>'es']+$order),'langue du contrat contrôlée');
$id=addJob($s,$order,false,['env'=>'counter']);
$j=&$s['jobs'][$id];
$link=['id'=>$id,'token'=>$j['token']];
$public=present($s,false,$link,[]);
ok($public['job']['language']==='en' && $public['labels']['active']==='Rental' && !isset($public['job']['cid']),'dossier privé en anglais sans données client supplémentaires');
$email=[];$sms=[];
$cfg=['customer_email'=>true,'customer_sms'=>true,'delivery_site'=>'https://example.invalid','sid'=>'mock','auth'=>'mock','from'=>'+16135550101',
    'mailer'=>function($to,$subject,$body)use(&$email){$email[$to]=[mb_decode_mimeheader($subject),quoted_printable_decode($body)];return true;},
    'smsRequest'=>function($url,$headers,$payload)use(&$sms){parse_str($payload,$sms);return ['sid'=>'mock','status'=>'queued'];}];
deliver($s,$cfg,array_keys($s['messages']));
[$subject,$body]=$email[$c['email']];
ok($subject==='Rental confirmation' && str_contains($body,'Balance $113.00 CAD') && str_contains($body,'View your file'),'courriel et lien anglais');
ok($sms['Body']===str_replace("\r",'',$body) && str_contains($body,'#dossier/'.$id.'/'),'SMS simulé en anglais');
[, $mime]=LX\brandedMessage($sms['Body'],'Company','YWJj','en');
preg_match_all('/base64\r\n\r\n([A-Za-z0-9+=\/\s]+)/',$mime,$parts);
$html=base64_decode($parts[1][1]);
ok(str_contains($html,'lang="en-CA"') && str_contains($html,'Open my file'),'courriel HTML et lien anglais');
action($s,'invoice',['id'=>$id],true,[]);
ok($j['bills'][0]['language']==='en' && $j['bills'][0]['title']==='Invoice' && end($s['messages'])['subject']==='Invoice','facture et avis anglais');
$other=addJob($s,['jobLanguage'=>'fr','state'=>'booked']+$order);
ok(end($s['messages'])['language']==='fr' && $s['customers'][$cid]['language']==='en','exception française sans changer la fiche');
$s['now']=$j['end']-3600;
tick($s);
ok(str_starts_with(end($s['messages'])['subject'],'Return reminder') && end($s['messages'])['reminder'],'rappel anglais');
action($s,'customer',['id'=>$cid,'language'=>'fr']+$c,true,[]);
action($s,'send',['id'=>$id],true,[]);
ok(end($s['messages'])['language']==='fr' && $j['bills'][0]['language']==='en','nouvel avis en français et ancienne facture intacte');
unset($s['customers'][$cid]['language']);
ok(LX\jobLanguage($s,$j)==='fr','ancienne fiche en français');
$eng=['jobLanguage'=>'en','start'=>local($s['now']),'end'=>local(after($s['now'],30))]+$order;
$long=addJob($s,$eng);
action($s,'payment',['id'=>$long,'value'=>40,'method'=>'Comptant'],true,[]);
ok(end($s['messages'])['subject']==='Payment receipt','reçu anglais avec exception sur une fiche française');
$quote=addJob($s,['state'=>'quote']+$eng);
action($s,'send',['id'=>$quote],true,[]);
ok(end($s['messages'])['subject']==='Quote L-'.$quote,'soumission en anglais');
action($s,'move',['id'=>$quote,'dest'=>'cancel'],true,[]);
ok(end($s['messages'])['subject']==='Cancellation','annulation en anglais');
$s['now']=after($s['now'],28);
tick($s);
ok($s['jobs'][$long]['bills'][0]['title']==='Rental invoice · 28-day cycle 1','facturation périodique en anglais');
$s['now']=after($s['now'],2);
action($s,'return',['id'=>$long],true,[]);
ok(end($s['messages'])['subject']==='Final rental invoice','avis de facture de retour en anglais');
$s['customers'][1]=['email'=>'fr@example.invalid','mailOptIn'=>true];
$s['customers'][2]=['email'=>'en@example.invalid','mailOptIn'=>true,'language'=>'en'];
$s['groups']=[1=>['members'=>[1,2],'name'=>'Test','mailing'=>true]];
$mail=['real'=>true,'groups'=>[1],'subject'=>'Nouvelles','body'=>'Bonjour'];
refused(fn()=>mailingDraft($s,$mail,$cfg),'version anglaise manquante refusée');
$mail+=['subjectEn'=>'News','bodyEn'=>'Hello'];
$preview=mailingDraft($s,$mail,$cfg);
$mail+=['confirm'=>$preview['confirm'],'confirmed'=>true];
refused(fn()=>stageMailing($s,['bodyEn'=>'Changed']+$mail,$cfg,'test'),'texte anglais modifié après aperçu refusé');
$mid=stageMailing($s,$mail,$cfg,'test');
sendMailBatch($s,$cfg,static function(){},$mid);
ok($email['en@example.invalid'][0]==='News' && str_contains($email['en@example.invalid'][1],'Unsubscribe') &&
    $email['fr@example.invalid'][0]==='Nouvelles' && !str_contains($email['fr@example.invalid'][1],'Hello'),'les deux versions sont acheminées séparément');
$mail['confirm']=mailingDraft($s,$mail,$cfg)['confirm'];
$mid=stageMailing($s,$mail,$cfg,'test');
$s['customers'][2]['language']='fr';
sendMailBatch($s,$cfg,static function(){},$mid);
ok($s['mailings'][$mid]['targets']['en@example.invalid']==='skipped','préférence modifiée après mise en file respectée');
