<?php
namespace LX;

function manageContacts(array &$s,string $op,array $in,array $settings):array {
    $id=(int)($in['id']??0);
    if ($op==='crm.group' || $op==='crm.members') {
        $groups=$s['groups']??[];
        check(!$id || isset($groups[$id]),'Groupe introuvable.');
        $id=$id?:nextId($groups);
        $name=field($in,'name',70,true);
        $members=$in['members']??[];
        check(is_array($members),'Liste invalide.');
        foreach ($members as $m)check(is_int($m) && isset($s['customers'][$m]),'Client inconnu.');
        $members=array_values(array_unique($members));
        $mailing=!empty($in['mailing']);
        $s['groups'][$id]=compact('id','name','members','mailing');
        return compact('id');
    }
    check(!array_diff(['billing','customers','links'],$settings['rights']??[]),'Validation réservée au personnel habilité.');
    check(isset($s['accounts'][$id]),'Inscription inconnue.');
    $p=&$s['accounts'][$id];
    if ($op==='account.disable') {
        $p=['state'=>'disabled']+array_intersect_key($p,array_flip(['name','kind','phone','email','id','at','language']));
        return compact('id');
    }
    check($op==='account.approve' && !empty($in['verified']),'Vérifiez le demandeur et son droit de consulter les factures.');
    $cid=(int)($in['cid']??0);
    if (!$cid) {
        check(!empty($in['newClient']),'Choisissez une fiche ou confirmez sa création.');
        $cid=nextId($s['customers']);
        $s['customers'][$cid]=customer(['channel'=>'none','type'=>'cash']+$p)+['id'=>$cid];
    }
    check(isset($s['customers'][$cid]),'Client introuvable.');
    foreach($s['accounts'] as $key=>$other)if($key!==$id && ($other['cid']??0)===$cid)check(false,'Une autre inscription est liée à cette fiche.');
    if ($p['state']==='pending' && isset($p['language'])) $s['customers'][$cid]['language']=communicationLanguage($p);
    $code=bin2hex(random_bytes(16));
    $p=['cid'=>$cid,'state'=>'invited','until'=>$s['now']+86400,'invitation'=>hash('sha256',$code)]+
        array_intersect_key($p,array_flip(['name','kind','phone','email','id','at','language']));
    return compact('id','code');
}
function accountCookie(string $tenant):string {
    return (PHP_SAPI==='cli-server'?'':'__Host-').'LXClient_'.$tenant;
}
function accountAuth(array &$s,string $op,array $in,string $tenant,?string $cookie):array {
    $now=$s['now'];
    $all=&$s['accounts'];$all??=[];
    if (in_array($op,['register','login','activate'],true)) {
        $email=strtolower(field($in,'email',150,true));
        check(filter_var($email,FILTER_VALIDATE_EMAIL),'Courriel invalide.');
        $limits=array_filter($s['accountLimits']??[],fn($l)=>$l['until']>$now);
        $ip=$_SERVER['REMOTE_ADDR']??'test';
        foreach ([hash('sha256',$ip.'|'.$op)=>30,hash('sha256',$ip.'|'.$email.'|'.$op)=>8] as $key=>$cap) {
            $limits[$key]??=['until'=>$now+900,'n'=>0];
            check($limits[$key]['n']<$cap,'Trop de tentatives. Réessayez dans 15 minutes.');
            $limits[$key]['n']++;
        }
        $s['accountLimits']=$limits;
        $id=0;
        foreach($all as $k=>$p)if($p['email']===$email && $p['state']!=='disabled')$id=$k;
        if ($op==='register') {
            $language=communicationLanguage($in);
            $kind=field($in,'kind',12,true);
            check(in_array($kind,['person','business'],true) && !empty($in['consent']) && empty($in['website']),'Indiquez le type et confirmez la demande.');
            $name=field($in,'name',100,true);
            $phone=field($in,'phone',24,true);
            check(preg_match('/^[+0-9 ().-]{7,24}$/D',$phone),'Numéro de téléphone invalide.');
            if (!$id) {
                $id=nextId($all);
                $all[$id]=compact('id','kind','email','name','phone')+['at'=>$now,'state'=>'pending'];
                if (isset($in['language'])) $all[$id]['language']=$language;
                $s['version']++;
                auditChange($s,'account.register','Portail client',$id);
            }
            return ['registered'=>true];
        }
        $pw=field($in,'password',72,true);
        check(!str_contains($pw,"\0") && strlen($pw)<=72,'Mot de passe invalide.');
        if ($op==='activate') {
            $code=field($in,'code',64,true);
            check(mb_strlen($pw)>=12 && $pw===($in['repeat']??''),'Choisissez et confirmez un mot de passe de 12 caractères minimum.');
            check($id && $all[$id]['state']==='invited' && $all[$id]['until']>$now &&
                hash_equals($all[$id]['invitation'],hash('sha256',$code)),'Code incorrect ou expiré.');
            $all[$id]['password']=password_hash($pw,PASSWORD_BCRYPT,['cost'=>12]);
            $all[$id]['state']='active';unset($all[$id]['invitation'],$all[$id]['until']);
            $s['version']++;
        } else {
            $dummy='$2y$12$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2uheWG/igi.';
            check(password_verify($pw,$all[$id]['password']??$dummy) && $id && $all[$id]['state']==='active','Courriel ou mot de passe incorrect, ou activation requise.');
        }
        unset($s['accountLimits'][$key]);
        $session=token();
        $all[$id]['session']=hash('sha256',$session);$all[$id]['expires']=$now+3600;
        return compact('session');
    }
    $id=0;
    if ($cookie)foreach($all as $k=>$p)if($p['state']==='active' && ($p['expires']??0)>$now && hash_equals($p['session'],hash('sha256',$cookie)))$id=$k;
    if ($op==='logout') {
        if($id)unset($all[$id]['session'],$all[$id]['expires']);
        return ['session'=>''];
    }
    if ($op==='statement' && !$id)return ['signedIn'=>false];
    check($id && isset($s['customers'][$all[$id]['cid']]),'Reconnectez-vous au compte client.');
    return ['cid'=>$all[$id]['cid']];
}
function statementDue(array $j):int {
    return max(0,min(billed($j),$j['total'])-paid($j));
}
function accountStatement(array $s,int $cid,array $settings):array {
    $entries=[];
    foreach ($s['jobs'] as $j) {
        if ($j['cid']!==$cid || !$j['bills'] || $j['state']==='cancel')continue;
        $entry=array_intersect_key($j,array_flip(['id','bills','lines','extensions','start','end','returned','sale','late','hours','tax','total','percent']));
        foreach ($entry['bills'] as &$b)$b['party']??=invoiceParty($s,$j);
        unset($b);
        $entry['payments']=array_map(fn($p)=>array_intersect_key($p,array_flip(['at','amount','method'])),$j['payments']);
        $entry['mode']=$j['gateway']['env']??'simulation';
        $entry['due']=statementDue($j);
        $entry['payable']=$entry['mode']==='simulation'||($settings['gateway']??null)?->payable($j['gateway']??[]);
        $entry['pending']=($j['pending']['kind']??'')==='balance'?($j['pending']['url']??null):null;
        $entry['busy']=!empty($j['pending']);
        $entries[]=$entry;
    }
    return ['signedIn'=>true,'language'=>$s['customers'][$cid]['language']??'fr','name'=>$s['customers'][$cid]['name'],'entries'=>array_reverse($entries)];
}
function accountAction(array &$s,string $op,array $in,array $settings,string $tenant,?string $cookie):array {
    $auth=accountAuth($s,$op,$in,$tenant,$cookie);
    if(!isset($auth['cid']))return $auth;
    $cid=$auth['cid'];
    if($op==='statement')return accountStatement($s,$cid,$settings);
    $id=(int)($in['id']??0);
    check(isset($s['jobs'][$id]) && $s['jobs'][$id]['cid']===$cid && $s['jobs'][$id]['bills'] && $s['jobs'][$id]['state']!=='cancel','Facture inconnue.');
    $j=&$s['jobs'][$id];
    if ($op==='verify') {
        check(($j['pending']['kind']??'')==='balance' && isset($j['pending']['env']),'Aucun paiement à vérifier.');
        return ['status'=>$settings['gateway']->reconcile($s,$id)];
    }
    check($op==='pay' && !$j['pending'] && !pendingRefund($j),'Paiement indisponible.');
    $due=statementDue($j);
    $env=$j['gateway']['env']??'simulation';
    check($due>0 && $due===($in['amount']??null) && $env===($in['mode']??null) && $env!=='counter' &&
        (int)($in['version']??0)===$s['version'],'Actualisez votre état de compte et vérifiez le montant.');
    $p=paymentRequest($s,$j,'balance');
    $p['amount']=$due;
    if($env==='simulation'){
        check(!empty($in['simulate']),'Confirmez le paiement simulé.');
        settle($s,$j,$p,'Simulation','D-'.bin2hex(random_bytes(4)));
        return ['status'=>'paid'];
    }
    check(empty($in['simulate']) && in_array($env,['production','sandbox'],true),'Paiement indisponible.');
    $j['pending']=$p+$settings['gateway']->start($j,$p);
    return ['redirect'=>$j['pending']['url']];
}
