<?php
namespace LX;
require_once __DIR__.'/store.php';

// Stored outside the document root, separate from rental data and Square credentials.
function accessRegistry(string $dir,callable $work):array {
    if (!is_dir($dir) && !@mkdir($dir,0700,true) && !is_dir($dir)) throw new \RuntimeException('Stockage indisponible.');
    $guard=gate($dir);
    $lock=fopen($dir.'/access.lock','c');
    if (!$lock || !flock($lock,LOCK_EX)) throw new \RuntimeException('Verrou indisponible.');
    try {
        $path=$dir.'/access.json';
        $stored=loadState($dir,'staff',$path);
        $db=$stored??['people'=>[],'limits'=>[]];
        $before=$db;
        try {return $work($db);}
        finally {if ($db!==$before) saveState($dir,'staff',$path,$db,$stored);}
    } finally {flock($lock,LOCK_UN);fclose($lock);fclose($guard);}
}

// One shared demo invitation. Only its verifier and a revocable session
// revision are persisted. It never creates a staff identity or an invitation.
function demoManage(string $dir,string $op,array $in,int $now):array {
    check(in_array($op,['info','issue','revoke'],true),'Action de démonstration inconnue.');
    $hash=null;
    $days=0;
    if ($op==='issue') {
        $days=$in['days']??0;
        check(in_array($days,[1,7,30],true),'Durée invalide.');
        $alphabet='ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $raw='';
        for ($i=0;$i<12;++$i) $raw.=$alphabet[random_int(0,31)];
        $hash=password_hash($raw,PASSWORD_BCRYPT,['cost'=>12]);
        $code=implode('-',str_split($raw,4));
    }
    $result=accessRegistry($dir,function (&$db) use($op,$in,$now,$hash,$days) {
        $current=$db['demoAccess']??['revision'=>'','until'=>0];
        if ($op!=='info') {
            check($current['revision']===($in['revision']??null),'Le code a changé. Rouvrez les réglages de la démo.');
            $current=['revision'=>token(),'until'=>0];
            if ($op==='issue') {
                $current['until']=$now+86400*$days;
                $current['hash']=$hash;
            }
            $db['demoAccess']=$current;
            unset($db['demoLimits']);
        }
        return ['revision'=>$current['revision'],'until'=>$current['until'],'active'=>$current['until']>$now && isset($current['hash'])];
    });
    if ($op==='issue') $result['code']=$code;
    return $result;
}

function demoAuthorized(string $dir,array $session,int $now):bool {
    if (empty($session['demoRevision']) || ($session['seen']??0)+7200<=$now) return false;
    return accessRegistry($dir,function (&$db) use($session,$now) {
        $grant=$db['demoAccess']??[];
        return [isset($grant['hash']) && $grant['until']>$now && hash_equals($grant['revision'],$session['demoRevision'])];
    })[0];
}

function demoUnlock(string $dir,array $in,int $now,string $ip):array {
    $error='Code incorrect ou expiré. Demandez un code valide à la personne qui vous a invité.';
    $key=hash('sha256',$ip);
    $grant=accessRegistry($dir,function (&$db) use($now,$key,$error) {
        check(($db['demoAccess']['until']??0)>$now,$error);
        $limits=array_filter($db['demoLimits']??[],fn($v)=>$v['until']>$now);
        check(($limits[$key]['count']??0)<8,'Trop de tentatives. Réessayez dans 15 minutes.');
        $limits[$key]??=['until'=>$now+900,'count'=>0];
        ++$limits[$key]['count'];
        $db['demoLimits']=$limits;
        return $db['demoAccess'];
    });
    $code=$in['code']??'';
    check(is_string($code) && strlen($code)<=64,$error);
    $code=strtoupper(str_replace(['-',' '],'',trim($code)));
    check(preg_match('/^[A-HJ-NP-Z2-9]{12}$/D',$code) && password_verify($code,$grant['hash']),$error);
    // Do the costly verification outside the registry lock, then check for rotation.
    return accessRegistry($dir,function (&$db) use($grant,$key,$now,$error) {
        check(($db['demoAccess']['revision']??null)===$grant['revision'] && $grant['until']>$now,$error);
        unset($db['demoLimits'][$key]);
        return ['demoRevision'=>$grant['revision'],'seen'=>$now,'csrf'=>token()];
    });
}

function staffId(array $in):string {
    $id=strtolower(field($in,'login',40,true));
    check(preg_match('/^[a-z][a-z0-9._-]{2,39}$/D',$id),'Utilisez 3 à 40 caractères. Commencez par une lettre, sans accents ni espaces.');
    return $id;
}

function selectedRights(array $in):array {
    $names=$in['rights']??[];
    check(is_array($names) && count($names)<=count(RIGHTS),'Autorisations invalides.');
    foreach ($names as $name) check(is_string($name) && in_array($name,RIGHTS,true),'Autorisation inconnue.');
    return array_values(array_unique($names));
}
function staffAdmin(string $dir,string $action,array $in,bool $authorized,int $now,string $scope='',string $actor='Joomla'):array {
    check($authorized,'Accès réservé au super utilisateur.');
    return accessRegistry($dir,function (&$db) use($dir,$action,$in,$now,$scope,$actor) {
        $out=[];
        if ($scope!=='') {
            $owner=$db['people'][$actor]??[];
            check(!empty($owner['square']) && ($owner['company']??null)===$scope &&
                in_array($action,['list','invite','rights','disable'],true),'Accès réservé au responsable de l’entreprise.');
        }
        if ($action!=='list') {
            $login=staffId($in);
            $person=$db['people'][$login]??null;
            if ($scope!=='' && $person) check(!empty($person['employee']) && $person['company']===$scope,'Accès non disponible.');
            $reviewTarget=null;
            if ($action==='invite') {
                if (!$person && ($scope!=='' || !empty($in['attach']) || !empty($in['employee']))) {
                    check(count($db['people'])<100,'Limite de comptes atteinte.');
                    $team=$scope;
                    if ($scope==='' && !empty($in['attach'])) {
                        $target=$db['people'][field($in,'attach',40,true)]??null;
                        check(!empty($target['company']) && empty($target['employee']),'Sélectionnez le responsable de l’entreprise.');
                        $team=$target['company'];
                    }
                    $person=['login'=>$login,'name'=>field($in,'name',60,true),'password'=>null,'auth'=>null,'square'=>false,
                        'employee'=>true,'driver'=>!empty($in['driver']),'company'=>$team,'rights'=>!empty($in['driver'])?[]:selectedRights($in),'revision'=>null];
                }
                check(!$person || ($in['revision']??null)===$person['revision'],'Cet identifiant existe déjà. Actualisez la liste.');
                check($person || count($db['people'])<100,'Limite de comptes atteinte.');
                $code=bin2hex(random_bytes(16));
                $person??=['login'=>$login,'name'=>field($in,'name',60,true),'password'=>null,'auth'=>null];
                $person['invitation']=hash('sha256',$code);
                $person['until']=$now+86400;
                $out=compact('login','code');
            } elseif ($action==='renewInvite') {
                // Extend only an unused first invitation. Never revive an expired or revoked code.
                check($scope==='' && $person && ($in['revision']??null)===$person['revision'],'Actualisez la liste des accès.');
                check(empty($person['password']) && !empty($person['invitation']) && $person['until']>$now,
                    'Cette invitation ne peut plus être prolongée. Actualisez la liste des accès.');
                $person['until']=$now+86400;
            } elseif (in_array($action,['grantReview','revokeReview','allowBooking','denyBooking'],true)) {
                check($scope==='' && !empty($person['password']) && empty($person['employee']) && empty($person['company'])
                    && ($in['revision']??null)===$person['revision'],'Choisissez un compte partagé actif et actualisez ses droits.');
                $reviewTarget=field($in,'target',40,true);
                $owner=$db['people'][$reviewTarget]??null;
                check(!empty($owner['company']) && empty($owner['employee']),'Sélectionnez le responsable du relevé privé.');
                if ($action==='grantReview') {
                    check(empty($person['reviewCompany']) && existsCompany(companyPath($dir,$owner['company'])),'Vérifiez les accès existants et l’entreprise.');
                    $person['reviewCompany']=$owner['company'];
                    unset($person['reviewBooking']);
                } else {
                    check(($person['reviewCompany']??'')===$owner['company'],'Cette autorisation a changé.');
                    if ($action==='revokeReview') unset($person['reviewCompany'],$person['reviewBooking']);
                    elseif ($action==='allowBooking') $person['reviewBooking']=$owner['company'];
                    else unset($person['reviewBooking']);
                }
            } elseif ($action==='rights') {
                check(!empty($person['employee']) && ($in['revision']??null)===$person['revision'],'Actualisez les droits du personnel.');
                $person['driver']=!empty($in['driver']);
                $person['rights']=$person['driver']?[]:selectedRights($in);
                if ($person['auth']) $person['auth']=token();
            } elseif (in_array($action,['grantSquare','revokeSquare'],true)) {
                check(empty($person['employee']),'Un employé ne peut pas devenir titulaire du compte Square.');
                check($person && ($in['revision']??null)===$person['revision'],'Actualisez la liste des accès.');
                $grant=$action==='grantSquare';
                check($grant!==($person['square']??false),'Le droit Square a déjà changé.');
                if ($grant) {
                    check(!empty($person['password']) || $person['until']>$now,'Réactivez d’abord cet accès.');
                    $person['company']??=createCompany($dir,$person['name'],$now);
                    unset($person['reviewCompany'],$person['reviewBooking']);
                }
                // A withdrawal never puts this user back into the shared workspace.
                $person['square']=$grant;
                if ($person['auth']) $person['auth']=token();
            } elseif ($action==='disable') {
                check($person && ($in['revision']??null)===$person['revision'],'Actualisez la liste des accès.');
                unset($person['reviewCompany'],$person['reviewBooking']);
                $person['auth']=$person['password']=$person['invitation']=null;
                $person['until']=0;
                $person['square']=false;
            } else throw new \DomainException('Opération inconnue.');
            $person['revision']=token();
            $db['people'][$login]=$person;
            $db['history'][]=['at'=>$now,'actor'=>$actor,'op'=>$action,'login'=>$login,'reviewTarget'=>$reviewTarget,
                'company'=>$person['company']??'','rights'=>$person['rights']??[]];
        }
        $out['history']=array_slice(array_values(array_filter($db['history']??[],fn($e)=>$scope==='' || $e['company']===$scope)),-150);
        $out['people']=[];
        foreach ($db['people'] as $p) {
            if ($scope!=='' && (empty($p['employee']) || $p['company']!==$scope)) continue;
            $out['people'][]=array_intersect_key($p,array_flip(['name','login','revision','until','company','square','employee','driver','rights','reviewCompany','reviewBooking']))+
                ['active'=>!empty($p['password'])];
        }
        return $out;
    });
}

function staffSession(string $dir,array $session,int $now):array {
    if (empty($session['login']) || empty($session['auth']) || $session['seen']+1800<=$now || $session['start']+43200<=$now) return [];
    return accessRegistry($dir,function (&$db) use($session) {
        $p=$db['people'][$session['login']]??null;
        if (!$p || !$p['auth'] || !hash_equals($p['auth'],$session['auth'])) return [];
        return ['login'=>$p['login'],'name'=>$p['name'],'company'=>$p['company']??'',
            'driver'=>!empty($p['employee']) && !empty($p['driver']),
            'rights'=>!empty($p['employee'])?($p['rights']??[]):(!empty($p['square'])?RIGHTS:STAFF_RIGHTS),
            // Re-evaluated on every request, independently of the account's normal workspace.
            'reviewCompany'=>empty($p['company']) && empty($p['employee'])?($p['reviewCompany']??''):'',
            'reviewBooking'=>$p['reviewBooking']??'',
            'square'=>!empty($p['company']) && !empty($p['square'])];
    });
}

function staffAuthenticate(string $dir,string $action,array $in,int $now,string $ip,array $session=[]):array {
    $login=staffId($in);
    check(in_array($action,['login','activate','password'],true),'Opération inconnue.');
    $password=$in['password']??'';
    check(is_string($password) && !str_contains($password,"\0") && strlen($password)<=72,'Mot de passe invalide ou trop long.');
    if ($action!=='login') {
        check(mb_strlen(trim($password))>=12,'Choisissez au moins 12 caractères.');
        check($password===($in['repeat']??null),'Les deux mots de passe doivent être identiques.');
    }
    $snapshot=accessRegistry($dir,function (&$db) use($login,$now,$ip) {
        $p=$db['people'][$login]??null;
        $limits=&$db['limits'];
        $limits=array_filter($limits,fn($l)=>$l['until']>$now);
        $keys=[hash('sha256',$ip)=>30,hash('sha256',$ip.'|'.$login)=>8];
        foreach ($keys as $k=>$max) {
            check(($limits[$k]['count']??0)<$max,'Trop de tentatives. Réessayez dans 15 minutes.');
        }
        foreach ($keys as $k=>$max) {
            $limits[$k]??=['count'=>0,'until'=>$now+900];
            $limits[$k]['count']++;
        }
        return ['record'=>$p,'keys'=>array_keys($keys)];
    });
    // Verify outside the exclusive lock. Recheck the revision before committing.
    $p=$snapshot['record'];
    if ($action==='activate') {
        $code=field($in,'code',64,true);
        check($p && $p['until']>$now && hash_equals($p['invitation'],hash('sha256',$code)),
            'Code d’activation invalide ou expiré. Demandez un nouveau code au responsable.');
    } else {
        if ($action==='password') {
            check($p && ($session['login']??null)===$login && $p['auth'] && $p['auth']===($session['auth']??null),'Session expirée.');
        }
        $candidate=$action==='login'?$password:($in['current']??'');
        $dummy='$2y$12$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2uheWG/igi.';
        check(is_string($candidate) && strlen($candidate)<=72 && !str_contains($candidate,"\0") &&
            password_verify($candidate,$p['password']??$dummy) && !empty($p['password']),'Identifiant ou mot de passe incorrect.');
    }
    if ($action!=='login') {
        if ($action==='activate') unset($p['reviewCompany'],$p['reviewBooking']);
        $p['password']=password_hash($password,PASSWORD_BCRYPT,['cost'=>12]);
        $p['auth']=token();
        $p['invitation']=null;
        $p['until']=0;
    }
    return accessRegistry($dir,function (&$db) use($snapshot,$login,$p,$action,$now) {
        check($db['people'][$login]['revision']===$p['revision'],'Cet accès a changé. Recommencez.');
        if ($action!=='login') $db['people'][$login]=['revision'=>token()]+$p;
        foreach ($snapshot['keys'] as $key) if (isset($db['limits'][$key])) $db['limits'][$key]['count']--;
        unset($db['limits'][$snapshot['keys'][1]]);
        return ['login'=>$login,'auth'=>$p['auth'],'start'=>$now,'seen'=>$now,'csrf'=>token()];
    });
}
