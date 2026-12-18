<?php
// No real mail transport is used. Each recipient belongs to a disposable tenant.
require dirname(__DIR__).'/component/admin/lib/demo.php';
use function LX\{run,createCompany,companyPath,loadState,saveState};
$n=0;$sent=[];$t=time();
function ok($value,$title){global $n;if(!$value)throw new Exception($title);echo ++$n.' · '.$title.PHP_EOL;}
function refuse($fn,$title){try{$fn();}catch(DomainException){ok(true,$title);return;}throw new Exception($title);}
function recordMail($to,$subject,$body,$headers){
    global $sent,$base,$tenant,$path;
    $snap=loadState($base,$tenant,$path.'/data.json');
    $current=end($snap['mailings']);
    if(!str_ends_with($to,'@example.invalid') || $current['targets'][$to]!=='uncertain')throw new Exception('Invalid transport');
    $sent[]=[$to,quoted_printable_decode($body),$headers];
    return $to!=='2@example.invalid';
}
$base=sys_get_temp_dir().'/lx-mail-'.bin2hex(random_bytes(6));
$pdo=new PDO('sqlite::memory:');
$db=new LX\Records($pdo,'test_lx_records');
$pool=new ReflectionProperty(LX\Records::class,'connections');$pool->setValue(null,[$base=>$db]);
try{
    run($base,'read',[],true,$t);
    $tenant=createCompany($base,'Démo privé',$t);
    $path=companyPath($base,$tenant);
    $ctx=['actor'=>'Opérateur','company'=>$tenant,'rights'=>['customers','links']];
    $s=loadState($base,$tenant,$path.'/data.json');$before=$s;
    for($i=1;$i<=23;$i++)$s['customers'][$i]=['id'=>$i,'name'=>'Client '.$i,'email'=>$i.'@example.invalid','mailOptIn'=>true,'consent'=>true]+$s['customers'][1];
    $s['customers'][24]=['id'=>24,'email'=>'1@EXAMPLE.invalid']+$s['customers'][1];
    $s['customers'][25]=['id'=>25,'email'=>'no@example.invalid','mailOptIn'=>false]+$s['customers'][1];
    $s['customers'][26]=['id'=>26,'email'=>'']+$s['customers'][1];
    $s['groups']=[1=>['name'=>'A','mailing'=>true,'members'=>[1,24,25,26]],2=>['name'=>'B','mailing'=>true,'members'=>range(1,23)],
        3=>['name'=>'CRM','mailing'=>false,'members'=>[1]]];
    saveState($base,$tenant,$path.'/data.json',$s,$before);
    LX\backupTask($base,'migrate',$db);
    $read=fn()=>run($path,'read',[],true,$t,$ctx)['data'];
    $call=fn($a,$in)=>run($path,$a,$in+['version'=>$read()['version']],true,$t,$ctx);
    $mail=['groups'=>[1,2],'real'=>true,'subject'=>'Nouvelles','body'=>'Bonjour !'];
    refuse(fn()=>$call('mail.preview',$mail),'aucun envoi réel sans canal');
    file_put_contents($path.'/settings.php',"<?php return ['mailer'=>'recordMail','customer_email'=>true,'delivery_site'=>'https://example.invalid'];");
    $v=$read()['version'];
    refuse(fn()=>run($path,'mail.send',$mail,false,$t),'aucun envoi public');
    refuse(fn()=>run($path,'mail.preview',$mail,true,$t,['rights'=>['links']]+$ctx),'droit clients obligatoire');
    refuse(fn()=>run($path,'mail.preview',$mail,true,$t,['rights'=>['customers']]+$ctx),'droit communications obligatoire');
    refuse(fn()=>run($path,'mail.preview',$mail,true,$t,['driver'=>true]+$ctx),'aucun accès depuis une tournée');
    refuse(fn()=>$call('mail.preview',['groups'=>[3]]+$mail),'groupe non destiné aux envois');
    refuse(fn()=>$call('mail.preview',['groups'=>[12345]]+$mail),'groupe étranger');
    refuse(fn()=>$call('mail.preview',['subject'=>"Titre\r\nBcc: tiers@example.invalid"]+$mail),'objet sur une seule ligne');
    $p=$call('mail.preview',$mail)['result'];
    ok(count($p['addresses'])===23 && !in_array('no@example.invalid',$p['addresses']) && !$sent,'adresses uniques autorisées et aperçu sans envoi');
    refuse(fn()=>$call('mail.send',$mail+['confirm'=>$p['confirm']]),'confirmation obligatoire');
    $confirmed=$mail+['confirm'=>$p['confirm'],'confirmed'=>true,'version'=>$v];
    refuse(fn()=>$call('mail.send',['body'=>'autre']+$confirmed),'aucun changement après vérification');
    $log=$call('mail.send',$confirmed)['data'];
    ok(count($sent)===20 && $log['mailings'][1]['counts']===['transmitted'=>19,'failed'=>1,'queued'=>3],'lot initial, erreur isolée et file durable');
    ok(!isset($log['mailOptOut']) && !str_contains(json_encode($log['mailings']),'#desabonner/'),'aucun lien de retrait dans la gestion');
    refuse(fn()=>$call('mail.send',$confirmed),'confirmation rejouée refusée');
    $first=array_search('1@example.invalid',array_column($sent,0),true);
    ok(!str_contains($sent[$first][1],'#dossier/') && !isset($sent[$first][2]['Cc']) && !isset($sent[$first][2]['Bcc']) && !str_contains($sent[$first][1],'2@example.invalid'),'envoi individuel sans accès à un contrat');
    preg_match('~company='.$tenant.'#desabonner/([0-9a-f]{48})~',$sent[$first][1],$m);
    $code=$m[1];$public=['company'=>$tenant];
    [, $mime]=LX\brandedMessage($sent[$first][1],'Entreprise','');
    preg_match('~Content-Type: text/html;.*?\r\n\r\n([a-zA-Z0-9+=/\r\n]+)~s',$mime,$match);
    ok(str_contains(base64_decode($match[1]),'#desabonner/'.$code.'">Se désabonner des courriels de groupe</a>'),'lien cliquable dans le courriel avec logo');
    refuse(fn()=>run($base,'mail.unsubscribe',['code'=>$code],false,$t),'retrait limité au bon espace');
    run($path,'mail.unsubscribe',['code'=>$code],false,$t,$public);
    $clients=$read()['customers'];
    ok(!$clients[1]['mailOptIn'] && !$clients[24]['mailOptIn'] && $clients[1]['consent'],'retrait de toutes les occurrences sans modifier les avis contractuels');
    $next=$read()['mailings'][1]['targets'];
    $last=array_search('queued',$next,true);
    $s=loadState($base,$tenant,$path.'/data.json');$before=$s;
    $s['customers'][(int)$last]['mailOptIn']=false;
    saveState($base,$tenant,$path.'/data.json',$s,$before);
    for($i=0;$i<2;$i++)run($path,'tick',[],false,$t,$public);
    ok(count($sent)===22 && $read()['mailings'][1]['targets'][$last]==='skipped','retrait respecté en cours de campagne et aucune nouvelle tentative');
    $sim=['real'=>false]+$mail;
    $p=$call('mail.preview',$sim)['result'];
    $r=$call('mail.send',$sim+['confirm'=>$p['confirm'],'confirmed'=>true]);
    ok(count($sent)===22&&$r['data']['mailings'][2]['counts']['simulated']===21,'simulation isolée même avec canal actif');
    ok(empty(run($path,'read',[],false,$t,$public)['data']['mailings']) && empty(run($path,'read',[],true,$t,['rights'=>['customers']]+$ctx)['data']['mailings']),'historique privé');
    $session=['demo'=>$s];
    refuse(fn()=>LX\runDemo($session,'mail.preview',$confirmed,true,$t),'démo limitée à la simulation');
    $p=LX\runDemo($session,'mail.preview',$sim+['version'=>$s['version']],true,$t)['result'];
    $log=LX\runDemo($session,'mail.send',$sim+['version'=>$s['version'],'confirm'=>$p['confirm'],'confirmed'=>true],true,$t);
    ok($log['data']['mailings'][2]['counts']['simulated']===21 && count($sent)===22,'démo locale sans transport');
}finally{
    if(is_dir($base))foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST) as $f){
        if($f->isDir())rmdir($f->getPathname());else unlink($f->getPathname());
    }
    if(is_dir($base))rmdir($base);
}
