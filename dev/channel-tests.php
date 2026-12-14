<?php
require dirname(__DIR__).'/component/admin/lib/store.php';
use function LX\{run,local,stamp};
$n=0;
function ok(bool $ok,string $name):void {
    global $n;
    if (!$ok) throw new Exception('Échec · '.$name);
    echo ++$n.' · '.$name."\n";
}
function blocked(callable $work,string $name):void {
    try {$work();} catch (DomainException) {ok(true,$name);return;}
    throw new Exception('Refus manquant · '.$name);
}
$t=stamp('2026-12-14T10:00');
$base=sys_get_temp_dir().'/lx-channel-test-'.bin2hex(random_bytes(6));
$company=LX\createCompany($base,'Test',$t);
$path=LX\companyPath($base,$company);
$ctx=['company'=>$company,'manager'=>true,'joomlaManager'=>true,'site'=>LX\DELIVERY_ORIGIN];
$owner=['joomlaManager'=>false]+$ctx;
$out=[];$fail=false;$rev='';
function localMail($to,$subject,$body,$headers):bool {
    global $out,$fail;
    $out[]=['email',$to,quoted_printable_decode($body),$headers,$subject];
    return !$fail;
}
function localSms($url,$headers,$payload):array {
    global $out,$fail;
    parse_str($payload,$args);
    $out[]=['sms',$args['To'],$args['Body'],$args['From'],$url,$headers];
    return ['sid'=>'SM-example','status'=>$fail?'failed':'queued'];
}
file_put_contents($path.'/settings.php',"<?php return ['mailer'=>'localMail','smsRequest'=>'localSms'];");
function configure(string $op,string $channel='email',array $in=[],?array $actor=null):array {
    global $rev,$path,$t,$ctx;
    $res=run($path,'channels.'.$op,$in+['channel'=>$channel,'revision'=>$rev],true,$t,$actor??$ctx)['result'];
    $rev=$res['revision'];
    return $res;
}
function work(string $a='read',array $input=[]):array {
    global $path,$t,$owner;
    $version=run($path,'read',[],true,$t,$owner)['data']['version'];
    return run($path,$a,$input+compact('version'),true,$t,$owner);
}
try {
    $info=configure('info');
    ok(!$info['sms']['configured'] && !$info['email']['confirmed'] && !$info['delegated'],'aucun envoi par défaut');
    blocked(fn()=>configure('info','email',[],$owner),'autorisation de communication indépendante');
    configure('delegate','email',['enabled'=>true]);
    ok(work()['data']['canManageChannels'],'réglages accessibles dans le bon espace');
    blocked(fn()=>configure('delegate','email',[],$owner),'délégation réservée au super utilisateur');
    blocked(fn()=>configure('save','email',['enabled'=>true]),'activation sans réception interdite');
    blocked(fn()=>configure('test','email',['to'=>"test@example.invalid\r\nBcc: autre@example.invalid"]),'rejet des en-têtes injectés');
    blocked(fn()=>configure('test','sms',['to'=>'6135550100']),'test impossible sans compte Twilio');
    $to='test@example.invalid';
    $info=configure('test','email',compact('to'),$owner);
    ok(count($out)===1 && $out[0][1]===$to && str_contains($out[0][2],$info['email']['reference']) && !str_contains($out[0][2],'#dossier') && !str_contains(json_encode($info),$to),'test isolé, sans lien privé ni destination persistée');
    blocked(fn()=>configure('test','email',compact('to')),'limite entre deux essais');
    blocked(fn()=>configure('confirm','email',['received'=>true,'revision'=>'ancienne']),'protection contre une validation périmée');
    configure('confirm','email',['received'=>true]);
    $info=configure('save','email',['enabled'=>true,'reminders'=>true]);
    ok($info['email']['reminders'] && $info['sms']['mode']==='simulation','activation indépendante des rappels courriel');
    $sid='AC'.bin2hex(random_bytes(16));$auth=bin2hex(random_bytes(16));$from='+16135550101';
    $info=configure('twilio','sms',compact('sid','auth','from'),$owner);
    ok(!str_contains(json_encode($info).file_get_contents($path.'/channels.bin').file_get_contents($path.'/data.json'),$auth),'secret Twilio chiffré et absent des réponses');
    $info=configure('test','sms',['to'=>'613-555-0102']);
    ok($out[1][1]==='+16135550102' && $out[1][3]===$from && str_contains($out[1][4],'/'.$sid.'/Messages.json') && $out[1][5][0]==='Authorization: Basic '.base64_encode($sid.':'.$auth),'transport Twilio simulé, numéro et compte du client');
    $before=$t;$t+=86400;
    blocked(fn()=>configure('confirm','sms',['received'=>true]),'validation expirée refusée');
    $t=$before;
    configure('confirm','sms',['received'=>true]);
    configure('save','sms',['enabled'=>true]);
    blocked(fn()=>configure('remove','sms'),'retrait du compte actif refusé');
    $job=['cid'=>1,'state'=>'active','start'=>local($t),'end'=>local($t+86400),'lines'=>[['pid'=>3,'qty'=>1]]];
    blocked(fn()=>work('create',$job+['counter'=>true]),'dossier au comptoir sans consentement refusé');
    $client=['id'=>1,'name'=>'Client de test','type'=>'cash','channel'=>'both','email'=>$to,'phone'=>'6135550102','consent'=>true];
    work('customer',$client);
    work('create',$job);
    ok(count($out)===2,'aucune notification réelle en simulation');
    $r=work('create',$job+['counter'=>true]);
    $id=$r['result']['id'];$j=$r['data']['jobs'][$id];
    $link=['id'=>$id,'token'=>$j['token']];
    ok(count($out)===4 && str_contains($out[2][2],LX\linkFor($ctx,$j)) && str_contains($out[3][2],LX\linkFor($ctx,$j)),'confirmation par les deux canaux avec un lien propre à l’entreprise');
    $view=run($path,'read',$link,false,$t,$ctx)['data'];
    ok($view['disabled'] && empty($view['options']) && !isset($view['canManageChannels']),'dossier consultable sans paiement fictif ni accès au paramétrage');
    blocked(fn()=>run($path,'checkout',$link+['amount'=>$j['total'],'end'=>$j['end'],'kind'=>'balance','simulate'=>true],false,$t,$ctx),'paiement simulé refusé au comptoir');
    $t+=19*3600;
    run($path,'tick',[],false,$t,$ctx);run($path,'tick',[],false,$t,$ctx);
    ok(count($out)===5 && $out[4][0]==='email' && str_contains($out[4][2],'Rappel de retour'),'rappel à 5 h par courriel uniquement et sans doublon');
    run($path,'confirm',$link,false,$t,$ctx);
    $t+=4*3600;
    run($path,'tick',[],false,$t,$ctx);
    ok(count($out)===5,'second rappel annulé après réponse');
    $t+=2*3600;
    $short=work('create',['start'=>local($t),'end'=>local($t+4*3600),'counter'=>true]+$job);
    ok(count($out)===7,'demi-journée sans rappel au départ');
    $t+=3*3600;
    run($path,'tick',[],false,$t,$ctx);
    ok(count($out)===8 && $out[7][0]==='email','rappel une heure avant le retour de demi-journée');
    $fail=true;
    $r=work('send',['id'=>$short['result']['id']]);
    $messages=array_slice($r['data']['messages'],-2);
    ok(count(array_filter($messages,fn($m)=>$m['status']==='Échec de transmission'))===2,'échecs du courriel et du SMS consignés');
    $fail=false;
    configure('save','sms');configure('remove','sms');
    ok(!configure('info')['sms']['configured'] && work()['data']['deliveryModes']['email']==='client','retrait de Twilio indépendant des courriels');
    blocked(fn()=>configure('inbox','email',['email'=>'noreply@example.invalid','enabled'=>true],$owner),'pas de réacheminement des demandes par le personnel');
    blocked(fn()=>configure('inbox','email',['email'=>'invalide','enabled'=>true]),'adresse des demandes validée');
    $inbox='catalogue@example.invalid';
    $before=count($out);
    configure('inbox','email',['email'=>$inbox,'enabled'=>true]);
    ok(count($out)===$before,'aucun courriel à la configuration');
    configure('inboxTest');
    ok(count($out)===$before+1 && $out[$before][1]===$inbox && str_contains($out[$before][2],'TEST-001'),'un avis fictif, sans inscription au registre');
    blocked(fn()=>configure('inboxTest'),'double essai refusé');
    $form=['name'=>'Client anonyme','email'=>'internaute@example.invalid','pids'=>[1],'body'=>'Demande sensible','consent'=>true,
        'pickupDate'=>date('Y-m-d',$t+172800),'pickupTime'=>'12:00','period'=>'day','handoff'=>'pickup','street'=>'123 rue Privée','city'=>'Ottawa','province'=>'ON','postal'=>'K1A 0B1'];
    $res=run($path,'inquiry',$form,false,$t);
    ok(!str_contains(json_encode($res),$inbox) && !isset($res['result']['requestId']),'destinataire et numéro exclus de la réponse publique');
    $msg=end($out);
    ok(count($out)===$before+2 && $msg[1]===$inbox && str_contains($msg[2],'Test') && str_contains($msg[2],'nº 1') &&
        !str_contains($msg[2],'sensible') && !str_contains($msg[2],'Privée') && !str_contains($msg[2],'internaute'),'avis unique sans contenu ni coordonnées de la demande');
    $fail=true;
    run($path,'inquiry',$form,false,$t);
    $fail=false;
    ok(work()['data']['requests'][2]['notice']==='Échec de transmission','demande conservée si le courriel échoue');
    $header=['company'=>'Essai','address'=>'Ottawa','phone'=>'613-555-0100','email'=>'test@example.invalid'];
    configure('invoiceProfile','email',$header);
    ok(work()['data']['invoiceProfile']===$header && work()['data']['config']['company']==='Test','en-tête personnalisé sans toucher à l’identité de l’espace');
    configure('delegate');
    blocked(fn()=>configure('info','sms',[],$owner),'retrait immédiat du droit de gestion des avis');
    ok(!is_file($base.'/channels.bin') && !str_contains(json_encode(work()),$auth),'aucune propagation au site principal ou aux dossiers');
} finally {
    foreach (['data.json','write.lock','channels.key','channels.bin','settings.php'] as $f) if (is_file($path.'/'.$f)) unlink($path.'/'.$f);
    unlink($base.'/storage.lock');rmdir($path);rmdir($base.'/companies');rmdir($base);
}
