<?php
require dirname(__DIR__).'/component/admin/lib/store.php';
use function LX\{run,stamp,local,after};

$n=0;
function test(bool $v,string $title):void {
    global $n;
    if (!$v) throw new Exception('Échec · '.$title);
    echo ++$n." · ".$title."\n";
}
function refused(callable $work,string $title):void {
    try {$work();} catch (DomainException $e) {test(true,$title);return;}
    throw new Exception('Refus manquant · '.$title);
}
$t=stamp('2026-12-14T09:00');
$dir=sys_get_temp_dir().'/lx-square-test-'.bin2hex(random_bytes(6));
$base=$dir;
$company=in_array('--company',$argv,true)?LX\createCompany($base,'Loueur de test',$t):'';
if ($company!=='') $dir=LX\companyPath($base,$company);
$api=['paid'=>false,'wrong'=>false,'amount'=>0,'calls'=>[],'refreshes'=>0,'num'=>0];
$transport=function($method,$url,$headers,$body)use(&$api,&$t){
    $path=parse_url($url,PHP_URL_PATH); $api['calls'][]=$method.' '.$url;
    if($path==='/v2/refunds'){
        $api['keys'][]=$body['idempotency_key'];
        $api['refund']=['id'=>'r'.count($api['keys']),'location_id'=>'CA','payment_id'=>$body['payment_id'],'amount_money'=>$body['amount_money']];
        if (!empty($api['timeout'])) throw new RuntimeException('Timeout simulé');
        return ['refund'=>$api['refund']+['status'=>$api['refundStatus']??'PENDING']];
    }
    if(str_starts_with($path,'/v2/refunds/'))return ['refund'=>['status'=>'COMPLETED']+$api['refund']];
    if($path==='/oauth2/token'){
        if($body['grant_type']==='refresh_token')$api['refreshes']++;
        return ['merchant_id'=>'shop','access_token'=>'test-access-only','refresh_token'=>'test-renew-only','expires_at'=>date(DATE_ATOM,$t+30*86400)];
    }
    if($path==='/oauth2/revoke')return ['success'=>true];
    if(!in_array('Authorization: Bearer test-access-only',$headers,true))throw new Exception('Jeton absent');
    if($path==='/v2/locations'){
        $base=['merchant_id'=>'shop','status'=>'ACTIVE','currency'=>'CAD','capabilities'=>['CREDIT_CARD_PROCESSING']];
        return ['locations'=>[['id'=>'CA','name'=>'Ottawa']+$base,['id'=>'USD','currency'=>'USD']+$base,
          ['id'=>'inactive','status'=>'INACTIVE']+$base,['id'=>'other','merchant_id'=>'other']+$base]];
    }
    if($path==='/v2/online-checkout/payment-links'){
        $api['amount']=$body['quick_pay']['price_money']['amount'];
        $api['num']++; $api['last']=$body;
        return ['payment_link'=>['order_id'=>'order'.$api['num'],'url'=>'https://square.invalid/checkout','id'=>'link'.$api['num']]];
    }
    $money=['amount'=>$api['amount'],'currency'=>'CAD'];
    if(str_starts_with($path,'/v2/orders/'))return ['order'=>['id'=>basename($path),'state'=>$api['paid']?'COMPLETED':'OPEN',
        'location_id'=>'CA','total_money'=>$money,'tenders'=>$api['paid']?[['payment_id'=>'p'.$api['num']]]:[]]];
    if(str_starts_with($path,'/v2/payments/'))return ['payment'=>['id'=>basename($path),'status'=>'COMPLETED','order_id'=>'order'.$api['num'],
        'location_id'=>'CA','amount_money'=>$api['wrong']?['amount'=>1,'currency'=>'CAD']:$money]];
    if($method==='DELETE')return ['cancelled_order_id'=>'order'.$api['num']];
    throw new Exception('Appel inattendu');
};
$ctx=['company'=>$company,'site'=>'https://example.invalid/','session'=>'session-1','manager'=>true,'transport'=>$transport];
function cmd(string $op,array $data=[],bool $admin=true,array $overrides=[]):mixed {
    global $dir,$t,$ctx;
    if ($admin && !str_starts_with($op,'_')) {
        $data['version']=run($dir,'read',[],true,$t,$ctx)['data']['version'];
    }
    return run($dir,$op,$data,$admin,$t,$overrides+$ctx);
}
$prod=['env'=>'production'];
$app=$prod+['client'=>'sq0idp-testclient','secret'=>'fake-test-only-secret','signature'=>'test-webhook-only'];
refused(fn()=>cmd('square.configure',$app,false),'aucune configuration publique');
refused(fn()=>cmd('square.configure',$app,true,['manager'=>false]),'configuration interdite sans autorisation');
refused(fn()=>cmd('square.configure',['env'=>'sandbox']+$app),'identifiants de production refusés en test');
$r=cmd('square.configure',$app);
test(!str_contains(json_encode($r),$app['secret']) && !str_contains(file_get_contents($dir.'/square.bin'),$app['secret']),'clés absentes de la réponse et chiffrées au repos');
function authorize(string $env):array {
    $res=cmd('square.connect',compact('env'));
    parse_str(parse_url($res['result']['redirect'],PHP_URL_QUERY),$params);
    return ['env'=>$env,'state'=>$params['state'],'code'=>'fake','redirect'=>$res['result']['redirect']];
}
$auth=authorize('production');
test(str_contains($auth['redirect'],'session=false') && str_starts_with($auth['redirect'],'https://connect.squareup.com/'),'autorisation sur le domaine de production');
refused(fn()=>cmd('_oauth',$auth,true,['session'=>'another']),'état OAuth lié à la session');
refused(fn()=>cmd('_oauth',['state'=>'fake']+$auth),'état invalide refusé');
test(cmd('_oauth',['error'=>'access_denied']+$auth)==='refused','refus du commerçant');
refused(fn()=>cmd('_oauth',$auth),'état consommé après refus');
$auth=authorize('production');$t+=601;
refused(fn()=>cmd('_oauth',$auth),'état expiré');
$auth=authorize('production');
test(cmd('_oauth',$auth)==='connected','échange du code et récupération des établissements');
refused(fn()=>cmd('_oauth',$auth),'rejeu de code refusé');
$d=cmd('read')['data'];$x=$d['payments']['production'];
$catalog='https://example.invalid/index.php?option=com_locationxpress'.($company?'&company='.$company:'');
$expectedCallback='https://example.invalid/'.($company?'gestion/?':'administrator/index.php?option=com_locationxpress&').'lx=oauth&env=production';
test($x['callback']===$expectedCallback && $x['webhook']===$catalog.'&lx=hook&env=production','redirection et notification dans le bon espace');
test(!str_contains(json_encode($d),'test-access-only') && !str_contains(json_encode($d),'test-renew-only'),'aucun jeton livré au navigateur');
test(array_keys($x['locations'])===['CA'],'seul établissement actif CAD acceptant les cartes');
refused(fn()=>cmd('square.select',$prod+['location'=>'USD']),'établissement non autorisé refusé');
$target=$prod+['location'=>'CA','merchant'=>'shop'];
cmd('square.select',$target);
refused(fn()=>cmd('square.activate',$target),'confirmation explicite obligatoire');
$d=cmd('square.activate',$target+['confirmation'=>'ACTIVER','consent'=>true])['data'];
test($d['mode']==='production','activation de production sur serveur simulé');
$old=cmd('read',['id'=>1115,'token'=>$d['jobs'][1115]['token']],false)['data'];
test($old['mode']==='simulation' && !isset($old['payments']),'anciens contrats isolés de la production');
$job=['state'=>'active','cid'=>1,'lines'=>[['pid'=>3,'qty'=>1]],'start'=>local($t),'end'=>local(after($t,1))];
refused(fn()=>cmd('create',$job),'dossier réel soumis au consentement du personnel');
$res=cmd('create',$job+['realOrder'=>true,'paymentMode'=>'production']);
$id=$res['result']['id'];$j=$res['data']['jobs'][$id];
$link=['id'=>$id,'token'=>$j['token']];
test(LX\linkFor($ctx,$j)===$catalog.'#dossier/'.$id.'/'.$j['token'],'bonne entreprise dans le lien du document');
$detail=cmd('read',$link,false)['data'];
$pay=$link+$detail['options'][0]+['end'=>$j['end'],'paymentMode'=>'production'];
refused(fn()=>cmd('checkout',$pay+['simulate'=>true],false),'simulation impossible sur un vrai dossier');
$r=cmd('checkout',$pay,false);
test(isset($r['result']['redirect']) && !str_contains(json_encode($api['last']),$link['token']) && $r['data']['job']['end']===$j['end'],'redirection sans lien privé ni prolongation anticipée');
test($api['last']['checkout_options']['redirect_url']===$catalog.'&lx=return','retour de paiement vers le catalogue de l’entreprise');
refused(fn()=>cmd('checkout',$pay,false),'double checkout refusé');
refused(fn()=>cmd('square.disconnect',$prod),'déconnexion interdite pendant un paiement');
test(count(cmd('verify',$link,false)['data']['job']['payments'])===0,'retour non payé sans effet');
$api['paid']=true;$api['wrong']=true;
refused(fn()=>cmd('verify',$link,false),'montant différent refusé');
$api['wrong']=false;
function hook(array $body):array {
    global $x,$app;
    $body=json_encode($body);
    return ['env'=>'production','body'=>$body,'signature'=>base64_encode(hash_hmac('sha256',$x['webhook'].$body,$app['signature'],true))];
}
$event=['merchant_id'=>'shop','type'=>'payment.updated','data'=>['object'=>['payment'=>['status'=>'COMPLETED','id'=>'p1','order_id'=>'order1']]]];
refused(fn()=>cmd('_hook',['signature'=>'wrong']+hook($event),false),'signature de notification refusée');
cmd('_hook',hook(['merchant_id'=>'autre']+$event),false);
test(count(cmd('read',$link,false)['data']['job']['payments'])===0,'événement d’un autre commerçant ignoré');
cmd('_hook',hook($event),false);cmd('_hook',hook($event),false);
$d=cmd('read',$link,false)['data'];
test(count($d['job']['payments'])===1 && $d['job']['end']===$j['end']+14400,'notification en double, une seule prolongation');
$pay=$link+$d['options'][1]+['end'=>$d['job']['end'],'paymentMode'=>'production'];
$api['paid']=false;cmd('checkout',$pay,false);
$t+=1801;cmd('tick',[],false);
test(cmd('read',$link,false)['data']['job']['pending']===null,'annulation confirmée du lien abandonné');
$lastKey=$api['last']['idempotency_key'];cmd('checkout',$pay,false);
test($api['last']['idempotency_key']!==$lastKey,'nouvelle tentative distincte');
$api['paid']=true;cmd('tick',[],false);
test(count(cmd('read',$link,false)['data']['job']['payments'])===2,'confirmation automatique de secours');
$sale=cmd('create',['state'=>'sale','cid'=>1,'lines'=>[['pid'=>3,'qty'=>1]],'realOrder'=>true,'paymentMode'=>'production']);
$record=$sale['data']['jobs'][$sale['result']['id']];
$private=['id'=>$record['id'],'token'=>$record['token']];
$buyer=cmd('read',$private,false)['data'];
test($record['payable'] && count($buyer['options'])===1 && $buyer['options'][0]['kind']==='balance','lien de vente individuel, solde uniquement');
$checkout=$private+$buyer['options'][0]+['end'=>$record['end'],'paymentMode'=>'production'];
$api['paid']=false;
$opened=cmd('checkout',$checkout,false);
test(isset($opened['result']['redirect']) && $api['amount']===$record['total'] && !$opened['data']['job']['bills'],'vente au prix du serveur, facture retenue avant paiement');
$api['paid']=true;
cmd('verify',$private,false);
$paid=cmd('verify',$private,false)['data']['job'];
test(count($paid['payments'])===1 && count($paid['bills'])===1 && $paid['bills'][0]['amount']===$record['total'],'vente Square simulée, un seul encaissement et une facture');
refused(fn()=>cmd('checkout',$checkout,false),'second paiement de la vente refusé');
$refund=['id'=>$record['id'],'value'=>'30','reason'=>'Motif privé','ref'=>$paid['payments'][0]['ref'],'confirmed'=>true];
refused(fn()=>cmd('refund',$refund),'confirmation explicite du remboursement Square');
$refund['confirmation']='REMBOURSER';
refused(fn()=>cmd('refund',$refund,true,['rights'=>['billing']]),'autorisation de remboursement distincte');
$api['timeout']=true;
$d=cmd('refund',$refund)['data']['jobs'][$record['id']];
test($d['refunds'][0]['status']==='pending' && !isset($d['refunds'][0]['key']),'demande conservée en cas de coupure réseau');
refused(fn()=>cmd('refund',$refund),'second remboursement bloqué pendant la vérification');
refused(fn()=>cmd('square.disconnect',$prod),'déconnexion refusée avant le rapprochement');
$api['timeout']=false;
cmd('tick',[],false);
test(count($api['keys'])===1,'aucune répétition automatique d’un ordre incertain');
cmd('refundCheck',$refund);
test(count($api['keys'])===2 && $api['keys'][0]===$api['keys'][1],'reprise avec une clé identique');
cmd('tick',[],false);cmd('tick',[],false);
$view=cmd('read',$private,false)['data'];
$credit=$view['job']['refunds'][0];
test($credit['amount']===3000 && $credit['status']==='complete' && isset($credit['credit']) && !isset($credit['reason'],$credit['provider']) && empty($view['options']),'avoir et remboursement partiel sans rouvrir le solde');
refused(fn()=>cmd('refund',['value'=>(string)($record['total']/100)]+$refund),'plafond du remboursement appliqué');
$api['refundStatus']='REJECTED';
$d=cmd('refund',$refund)['data']['jobs'][$record['id']];
test($d['refunds'][1]['status']==='failed' && empty($d['refunds'][1]['credit']),'aucun avoir en cas de refus');
$t+=7*86400;cmd('tick',[],false);
test($api['refreshes']===1,'renouvellement périodique du jeton');
cmd('square.pause',$prod);
test(cmd('read',$link,false)['data']['disabled'],'suspension sans bascule fictive');
cmd('_hook',hook(['merchant_id'=>'shop','type'=>'oauth.authorization.revoked','created_at'=>date(DATE_ATOM,$t)]),false);
test(!cmd('read')['data']['payments']['production']['connected'],'révocation distante prise en compte');
$sandbox=['env'=>'sandbox','client'=>'sandbox-sq0idb-test']+$app;
cmd('square.configure',$sandbox);$auth=authorize('sandbox');
test(str_starts_with($auth['redirect'],'https://connect.squareupsandbox.com/') && !str_contains($auth['redirect'],'session='),'autorisation Sandbox séparée');
cmd('_oauth',$auth);cmd('square.disconnect',$sandbox);
test(in_array('POST https://connect.squareupsandbox.com/oauth2/revoke',$api['calls'],true),'déconnexion locale révoquée chez le fournisseur simulé');
foreach (['square.bin','square.key','data.json','write.lock'] as $f)unlink($dir.'/'.$f);
if (is_file($dir.'/storage.lock')) unlink($dir.'/storage.lock');
rmdir($dir);
if ($company!=='') {
    $sample=LX\createCompany($base,'Exemple',$t);
    $folder=LX\companyPath($base,$sample);
    test(LX\scheduledRuns($base)===2 && is_file($folder.'/write.lock'),'tâche périodique du site et de chaque entreprise');
    foreach ([$folder,$base] as $path) foreach (['data.json','write.lock'] as $file) unlink($path.'/'.$file);
    unlink($base.'/storage.lock');rmdir($folder);rmdir($base.'/companies');rmdir($base);
}
