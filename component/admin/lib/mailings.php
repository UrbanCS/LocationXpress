<?php
namespace LX;

// Independent of rental notices and their private contract links.
function mailingAllowed(array $rights):bool {
    return !array_diff(['customers','links'],$rights);
}
function mailingRecipients(array $s,array $ids,bool $strict=true):array {
    $groups=[];$members=[];$emails=[];
    foreach($ids as $id){
        $g=is_int($id)?($s['groups'][$id]??null):null;
        if(empty($g['mailing'])){
            check(!$strict,'Choisissez des groupes d’envoi de cet espace.');
            continue;
        }
        $groups[$id]=$g['name'];
        foreach($g['members'] as $cid)$members[$cid]=true;
    }
    foreach(array_keys($members) as $cid){
        $c=$s['customers'][$cid]??null;
        if(empty($c['mailOptIn']))continue;
        $email=strtolower(trim($c['email']??''));
        if(!filter_var($email,FILTER_VALIDATE_EMAIL))continue;
        $language=$c['language']??'fr';
        if(array_key_exists($email,$emails) && $emails[$email]!==$language){
            check(!$strict,'Une même adresse a deux langues de communication. Harmonisez ses fiches avant l’envoi.');
            $language=null;
        }
        $emails[$email]=$language;
    }
    ksort($emails);
    return ['groups'=>$groups,'members'=>count($members),'addresses'=>array_keys($emails),'languages'=>$emails];
}
function mailingDraft(array $s,array $in,array $cfg):array {
    $ids=$in['groups']??[];
    check(is_array($ids) && $ids && array_is_list($ids),'Sélectionnez au moins un groupe d’envoi.');
    $result=mailingRecipients($s,$ids);
    check($result['addresses'],'Aucun destinataire autorisé. Vérifiez les courriels et le consentement de groupe sur les fiches.');
    foreach (['fr'=>'','en'=>'En'] as $language=>$suffix){
        if(!in_array($language,$result['languages'],true))continue;
        $subject=field($in,'subject'.$suffix,140);
        $body=field($in,'body'.$suffix,6000);
        check($subject!=='' && $body!=='',$suffix?'Rédigez aussi l’objet et le message en anglais pour les destinataires anglophones.':'Rédigez l’objet et le message en français pour les destinataires francophones.');
        check(!preg_match('/[\x00-\x1F\x7F]/',$subject) && !str_contains($body,"\0"),'Objet ou message invalide.');
        $result['subject'.$suffix]=$subject;
        $result['body'.$suffix]=$body;
    }
    $real=($in['real']??false)===true;
    check(!$real || deliveryMode($cfg,'email')==='client','Le canal de courriel client est désactivé. Utilisez la simulation.');
    $profile=($cfg['invoiceProfile']??[])+$s['config'];
    $footer=implode("\n",array_filter([$profile['company'],$profile['address']??'',$profile['phone']??'',$profile['email']??'']));
    $result+=compact('real','footer');
    $result['confirm']=hash('sha256',json_encode([$cfg['company']??'',$s['version'],$result],JSON_THROW_ON_ERROR));
    return $result;
}
function stageMailing(array &$s,array $in,array $cfg,string $actor):int {
    $draft=mailingDraft($s,$in,$cfg);
    check(($in['confirmed']??false)===true && ($in['confirm']??'')===$draft['confirm'],'Vérifiez à nouveau les destinataires et le message.');
    $id=nextId($s['mailings']??[]);
    $draft['targets']=array_fill_keys($draft['addresses'],$draft['real']?'queued':'simulated');
    unset($draft['addresses'],$draft['confirm']);
    $s['mailings'][$id]=$draft+['id'=>$id,'at'=>$s['now']];
    auditChange($s,'mail.send',$actor,$id);
    $s['version']++;
    return $id;
}
function mailingView(array $s,array $rights):array {
    if (!mailingAllowed($rights))return [];
    $history=[];
    foreach ($s['mailings']??[] as $id=>$m) {
        $m['counts']=array_count_values($m['targets']);
        $history[$id]=$m;
    }
    return $history;
}
// Mark every attempted handoff durably before the mailer can run. Never retry
// an ambiguous delivery. Recheck consent and group membership before each batch.
function sendMailBatch(array &$s,array $cfg,callable $persist,?int $only=null):void {
    $left=20;$pending=[];$changed=false;
    foreach(array_keys($s['mailings']??[]) as $id){
        if($only!==null && $id!==$only)continue;
        $m=$s['mailings'][$id];
        if(!$m['real'] || !in_array('queued',$m['targets'],true))continue;
        $current=mailingRecipients($s,array_keys($m['groups']),false);
        $allowed=$current['languages'];
        foreach ($m['targets'] as $email=>$status) {
            if($status!=='queued')continue;
            $changed=true;
            if(($allowed[$email]??null)!==($m['languages'][$email]??'fr') || deliveryMode($cfg,'email')!=='client'){
                $s['mailings'][$id]['targets'][$email]='skipped';
                continue;
            }
            $code=token();
            $s['mailOptOut'][hash('sha256',$code)]=hash('sha256',$email);
            $s['mailings'][$id]['targets'][$email]='uncertain';
            $pending[]=[$id,$email,$code];
            if(--$left===0)break 2;
        }
    }
    if(!$changed)return;
    $s['version']++;
    $persist($s);
    $cfg['brand']=$s['config'];
    foreach($pending as [$id,$email,$code]){
        $m=$s['mailings'][$id];
        $url=rtrim($cfg['delivery_site'],'/').catalogPath($cfg['company']??'').'#desabonner/'.$code;
        $language=$m['languages'][$email]??'fr';
        $suffix=$language==='en'?'En':'';
        $unsubscribe=$suffix?'Unsubscribe from group emails':'Se désabonner des courriels de groupe';
        $body=$m['body'.$suffix]."\n\n".$m['footer']."\n".$unsubscribe."\n".$url;
        try{
            transmit($cfg,'email',$email,$m['subject'.$suffix],$body,$language);
            $status='transmitted';
        }catch(\Throwable){$status='failed';}
        $s['mailings'][$id]['targets'][$email]=$status;
    }
    if($pending)$persist($s);
}
function mailingUnsubscribe(array &$s,array $in):void {
    $code=field($in,'code',48,true);
    $hash=$s['mailOptOut'][hash('sha256',$code)]??null;
    check($hash && preg_match('/^[a-f0-9]{48}$/D',$code),'Lien de désabonnement invalide.');
    $changed=false;
    foreach($s['customers'] as &$c){
        if(!empty($c['mailOptIn']) && hash_equals($hash,hash('sha256',strtolower(trim($c['email']))))){
            $c['mailOptIn']=false;$changed=true;
        }
    }
    unset($c);
    if($changed){
        $s['version']++;
        auditChange($s,'mail.unsubscribe','Destinataire');
    }
}
