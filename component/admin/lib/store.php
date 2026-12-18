<?php
namespace LX;
require_once __DIR__.'/actions.php';
require_once __DIR__.'/seed.php';
require_once __DIR__.'/square.php';
require_once __DIR__.'/channels.php';
require_once __DIR__.'/backup.php';
require_once __DIR__.'/permissions.php';
require_once __DIR__.'/routes.php';
require_once __DIR__.'/accounts.php';

// Only a Joomla administrator provisions a company. Public addresses may only
// reference existing catalogues, never choose the scope of an authenticated user.
function companyPath(string $base,string $company):string {
    check((bool)preg_match('/^[a-f0-9]{32}$/D',$company),'Entreprise inconnue.');
    return $base.'/companies/'.$company;
}
function createCompany(string $base,string $name,int $now):string {
    $company=bin2hex(random_bytes(16));
    $path=companyPath($base,$company);
    if (!mkdir($path,0700,true)) throw new \RuntimeException('Création impossible.');
    // Use fresh examples, never another company's contracts or payment links.
    $data=seed($now);
    $data['config']['company']=$name;
    saveState($base,$company,$path.'/data.json',$data,null);
    if (generation($base)!=='') privateWrite($path.'/company.ready','1');
    return $company;
}
function scheduledRuns(string $base):int {
    $count=0;
    $errors=0;
    if (generation($base)!=='' && backupDue($base)) {
        try {backupTask($base,'daily');} catch (\Throwable $e) {$errors++;error_log('LocationXpress backup '.get_class($e));}
    }
    foreach (locations($base) as $key=>$path) {
        $company=$key==='main'?'':$key;
        try {
            run($path,'tick',[],false,null,['company'=>$company]);
            if (is_file($path.'/channels.bin')) touch($path.'/cron.ok');
            $count++;
        }
        catch (\Throwable $e) {
            $errors++;
            error_log('LocationXpress cron '.($company?:'site').' '.get_class($e));
        }
    }
    if ($errors) throw new \RuntimeException('Échec de la mise à jour de '.$errors.' espace(s).');
    return $count;
}

// Reads, writes and delivery attempts share one lock per enterprise.
function run(string $dir,string $a,array $in,bool $admin,?int $time=null,array $ctx=[]):array|string {
    if (!is_dir($dir) && !@mkdir($dir,0700,true) && !is_dir($dir)) throw new \RuntimeException('Stockage privé inaccessible.');
    $base=baseDir($dir);
    $guard=gate($base);
    $tenant=tenantKey($dir);
    $settings=is_file($dir.'/settings.php')?require $dir.'/settings.php':[];
    $lock=fopen($dir.'/write.lock','c');
    if (!$lock || !flock($lock,LOCK_EX)) throw new \RuntimeException('Verrou indisponible.');
    try {
        $path=$dir.'/data.json'; $now=$time??time();
        if ($admin && isset($ctx['rights'])) authorizeAction($a,$ctx);
        if (!empty($ctx['driver']) || in_array($a,['proof.add','proof.view','route.assign'],true)) {
            check($admin,'Droits du personnel requis.');
            authorizeAction($a,$ctx);
            if (!empty($ctx['driver']) || $a==='proof.view') {
                $before=loadState($base,$tenant,$path);
                check($before,'Entreprise inconnue.');
                $s=$before;$s['now']=$now;$result=[];
                if ($a==='proof.view') return ['result'=>routeOperation($s,$a,$in,$ctx,$dir)];
                if ($a==='proof.add') {
                    $result=routeOperation($s,$a,$in,$ctx,$dir);
                    auditChange($s,$a,$ctx['actor'],$result['id']);
                    $s['version']++;
                    saveState($base,$tenant,$path,$s,$before);
                }
                return ['result'=>$result,'data'=>routeDay($s,$ctx['actor'],date('Y-m-d',$now))];
            }
        }
        if (in_array($a,['catalog.preview','catalog.publish'],true)) {
            check($admin && !empty($ctx['joomlaManager']),'Administration requise.');
            $before=loadState($base,$tenant,$path);
            check($before!==null,'Espace introuvable.');
            $s=$before;
            $result=syncCatalog($s,$in,$a==='catalog.publish');
            if ($a==='catalog.publish' && $s!==$before) {
                $s['now']=$now;
                auditChange($s,$a,$ctx['actor']);
                $s['version']++;
                saveState($base,$tenant,$path,$s,$before);
            }
            return ['result'=>$result];
        }
        if (str_starts_with($a,'review.')) {
            check($admin && canReview($a,$ctx) && $tenant!=='main' && ($ctx['company']??'')===$tenant,'Espace privé requis.');
            require_once __DIR__.'/review.php';
        }
        if (str_starts_with($a,'review.') && $a!=='review.reserve') {
            // No inventory updates, contract processing or notification delivery during review.
            $previous=loadState($base,$tenant,$path);
            check($previous!==null,'Entreprise non disponible.');
            $state=$previous;
            if ($a==='review.availability') {
                $state['now']=$now;
                return ['result'=>reviewAvailability($state,$in,$tenant)];
            }
            $result=stockReview($state,substr($a,7),$in,$tenant,$now);
            if ($state!==$previous) {
                $state['now']=$now;
                auditChange($state,$a,$ctx['actor']??'Responsable');
                $state['version']++;
                saveState($base,$tenant,$path,$state,$previous);
                $result['newVersion']=$state['version'];
            }
            return ['result'=>reviewView($result,$state,$ctx)];
        }
        $settings['rights']=$ctx['rights']??RIGHTS;
        $settings['drivers']=$ctx['drivers']??[];
        $square=new SquareGateway($dir,$ctx,$now);
        if ($a==='_oauth') return $square->callback($in);
        $vault=new Vault($dir,'Channels');
        $channels=$vault->read();
        if (str_starts_with($a,'channels.')) {
            check($admin,'Accès refusé.');
            $previous=loadState($base,$tenant,$path);
            $settings['brand']=$previous['config']??[];
            $info=manageChannels($vault,$channels,substr($a,9),$in,$settings,$ctx,$now);
            if ($a==='channels.invoiceProfile' && $tenant==='main') {
                // The isolated demo can read only this public letterhead, never the communications vault.
                privateWrite($base.'/demo-letterhead.json',json_encode($info['invoiceProfile'],JSON_THROW_ON_ERROR));
            }
            $info['cron']=is_file($dir.'/cron.ok')?filemtime($dir.'/cron.ok'):0;
            $info['sales']=$square->mode();
            if ($a!=='channels.info' && (is_file($path) || generation($base)!=='')) {
                $event=$previous;
                $event['now']=$now;
                auditChange($event,$a,$ctx['actor']??'Joomla');
                $event['version']++;
                saveState($base,$tenant,$path,$event,$previous);
            }
            return ['result'=>$info];
        }
        $settings=channelSettings($settings,$channels);
        $settings['canManageChannels']=!empty($ctx['manager']) && (!empty($ctx['joomlaManager']) || !empty($channels['delegated']));
        $settings['gateway']=$square;
        $settings['company']=$ctx['company']??'';
        $settings['photoBase']=$base;
        $settings['photoStaff']=!empty($ctx['photoStaff']);
        $settings['site']??=$ctx['site']??'';
        $stored=loadState($base,$tenant,$path);
        $exists=$stored!==null;
        $s=$stored??seed($now);
        $s['now']=$now;
        if (in_array($a,['product.archive','product.restore','product.translate','product.photos'],true)) {
            // Text and archive edits never process outstanding reminders or invoices.
            check($admin && $exists,'Accès refusé.');
            check(($in['version']??null)===$s['version'],'Données modifiées ailleurs. Actualisez avant de réessayer.');
            $result=action($s,$a,$in,true,$settings);
            recordChange($s,$stored,$a,$ctx,$result['id']);
            $s['version']++;
            saveState($base,$tenant,$path,$s,$stored);
            return ['result'=>$result,'data'=>present($s,true,[],$settings)];
        }
        if ($a==='tick' || str_starts_with($a,'mail.')) {
            $persistMail=function(array $state)use($base,$tenant,$path,&$stored){
                saveState($base,$tenant,$path,$state,$stored);
                $stored=$state;
            };
            if ($a==='tick') {
                if (!empty($s['mailings']))sendMailBatch($s,$settings,$persistMail);
            } elseif ($a==='mail.unsubscribe') {
                check(!$admin && $exists,'Utilisez le lien reçu par courriel.');
                mailingUnsubscribe($s,$in);
                if($stored['version']!==$s['version'])$persistMail($s);
                return ['result'=>['unsubscribed'=>true]];
            } else {
                check($admin && $exists && in_array($a,['mail.preview','mail.send'],true),'Accès refusé.');
                authorizeAction($a,$ctx);
                check((int)($in['version']??0)===$s['version'],'Données modifiées. Actualisez les groupes et vérifiez le message de nouveau.');
                if ($a==='mail.preview')return ['result'=>mailingDraft($s,$in,$settings)];
                $id=stageMailing($s,$in,$settings,$ctx['actor']??'Personnel');
                $persistMail($s);
                sendMailBatch($s,$settings,$persistMail,$id);
                return ['result'=>compact('id'),'data'=>present($s,true,[],$settings)];
            }
        }
        $before=$s;
        $publicAccount=!$admin && str_starts_with($a,'account.');
        if ($publicAccount) {
            check(in_array($a,['account.register','account.resend','account.confirm','account.activate','account.login','account.logout','account.statement','account.pay','account.verify'],true),'Action inconnue.');
            $settings['activationEnabled']=!empty($ctx['activationEnabled']);
            $mail=null;
            try {
                $result=accountAction($s,substr($a,8),$in,$settings,$tenant,$ctx['clientSession']??null,$mail);
            } catch (\DomainException $e) {
                if (($before['accountLimits']??[])!==($s['accountLimits']??[])) {
                    $before['accountLimits']=$s['accountLimits'];
                    saveState($base,$tenant,$path,$before,$stored);
                }
                throw $e;
            }
            if (!in_array($a,['account.pay','account.verify'],true)) {
                if ($s!==$before) saveState($base,$tenant,$path,$s,$stored);
                // Persist the hash before handing off the link. No automatic retry after
                // an ambiguous delivery, and no secret in the public or management API.
                if($mail!==null){
                    $saved=$s;
                    try{
                        deliverAccountLink($s,$mail,$settings);
                        $status='sent';
                    }catch(\Throwable){
                        $status='failed';
                    }
                    $s['accounts'][$mail['id']]['mailStatus']=$status;
                    saveState($base,$tenant,$path,$s,$saved);
                }
                if(in_array($a,['account.register','account.resend'],true))return ['result'=>$result];
                return ['result'=>$result+['version'=>$s['version']]];
            }
        }
        if ($a==='tick') $square->cron($s);
        $delegated=$a==='review.reserve' && !empty($ctx['reviewCompany']);
        if ($delegated) {
            // A shared user may only submit a new counter booking. No reading,
            // processing or notification of any other contract in this workspace.
            $result=reviewReserve($s,$in,$ctx,$settings);
            auditChange($s,$a,$ctx['actor'],$result['id']);
            $s['version']++;
            saveState($base,$tenant,$path,$s,$stored);
            return ['result'=>$result];
        }
        if ($a==='tick' || $admin) tick($s);
        if (!$admin && $a!=='tick' && !empty($in['token'])) {
            $requested=$s['jobs'][(int)($in['id']??0)]??null;
            check($requested && validLink($requested,$in,$now),'Ce lien est invalide ou expiré.');
        }
        $readonly=in_array($a,['read','availability','tick','_hook','verify'],true);
        if (!$readonly && $admin) check((int)($in['version']??0)===$s['version'],'Données modifiées ailleurs. Actualisez avant de réessayer.');
        if ($publicAccount) {
            // Account payments follow the same durable receipt queue as private links.
            $in=['id'=>$in['id']];
        } elseif (in_array($a,['proof.add','route.assign'],true)) {
            $result=routeOperation($s,$a,$in,$ctx,$dir);
        } elseif ($a==='review.reserve') {
            $result=reviewReserve($s,$in,$ctx,$settings);
        } elseif ($a==='_hook') {
            $square->webhook($s,$in);
            $result=[];
        } elseif (str_starts_with($a,'square.')) {
            check($admin,'Accès refusé.');
            $result=$square->settings(substr($a,7),$in,$s['jobs']);
        } elseif ($a==='refundCheck') {
            $id=(int)($in['id']??0);
            check($admin && isset($s['jobs'][$id]) && pendingRefund($s['jobs'][$id]),'Aucun remboursement à vérifier.');
            $retry=($in['confirmation']??'')==='REMBOURSER';
            $result=['id'=>$id,'notice'=>checkRefund($s,$s['jobs'][$id],$square,$retry)];
        } else $result=action($s,$a,$in,$admin,$settings);
        if ($a==='refund' && pendingRefund($s['jobs'][$result['id']])) {
            // Durably reserve this exact request before any money can move.
            $id=$result['id'];
            check($square->payable($s['jobs'][$id]['gateway']),'Rétablissez la connexion Square avant de rembourser.');
            auditChange($s,'refundStart',$ctx['actor']??'Personnel',$id);
            $s['version']++;
            saveState($base,$tenant,$path,$s,$stored);
            $stored=loadState($base,$tenant,$path);
            $result['notice']=checkRefund($s,$s['jobs'][$id],$square,true);
        }
        if (!$readonly && $admin) tick($s);
        if (!$exists || !$readonly || $s!==$before) {
            recordChange($s,$before,$a,$ctx,(int)($result['id']??$in['id']??0));
            $s['version']++;
            $keys=[];
            foreach ($s['messages'] as $key=>$m) {
                if ($m['status']!=='En attente') continue;
                $keys[]=$key;
                $s['messages'][$key]['status']='Transmission à vérifier';
            }
            saveState($base,$tenant,$path,$s,$stored);
            $requestId=$a==='inquiry'?($result['requestId']??0):0;
            $alert=$requestId && !empty($channels['inbox']['enabled']);
            unset($result['requestId']);
            if ($keys || $alert) {
                $queued=$s;
                if ($keys) deliver($s,$settings,$keys);
                if ($alert) {
                    try {
                        inquiryAlert($settings,$channels,$s['config']['company'],$requestId);
                        $s['requests'][$requestId]['notice']='Transmis au service';
                    } catch (\Throwable) {$s['requests'][$requestId]['notice']='Échec de transmission';}
                }
                saveState($base,$tenant,$path,$s,$queued);
            }
        }
        if ($publicAccount) return ['result'=>$result];
        if (in_array($a,['tick','availability','_hook'],true)) return $result;
        return ['result'=>$result,'data'=>present($s,$admin,$in,$settings)];
    } finally {
        flock($lock,LOCK_UN); fclose($lock); fclose($guard);
    }
}
function persist(string $dir,string $path,array $s):void {
    $data=json_encode($s,JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION);
    $tmp=tempnam($dir,'lx-');
    if (file_put_contents($tmp,$data)!==strlen($data) || !rename($tmp,$path)) throw new \RuntimeException('Écriture impossible.');
}
