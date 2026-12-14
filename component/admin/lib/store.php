<?php
namespace LX;
require_once __DIR__.'/actions.php';
require_once __DIR__.'/seed.php';
require_once __DIR__.'/square.php';
require_once __DIR__.'/channels.php';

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
    persist($path,$path.'/data.json',$data);
    return $company;
}
function scheduledRuns(string $base):int {
    $count=0;
    $errors=0;
    $paths=[''=>$base];
    foreach (glob($base.'/companies/*',GLOB_ONLYDIR)?:[] as $path) {
        $key=basename($path);
        if (preg_match('/^[a-f0-9]{32}$/D',$key) && is_file($path.'/data.json') && !is_link($path)) $paths[$key]=$path;
    }
    foreach ($paths as $company=>$path) {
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

// One private, locked, atomically replaced snapshot per company.
function run(string $dir,string $a,array $in,bool $admin,?int $time=null,array $ctx=[]):array|string {
    if (!is_dir($dir) && !@mkdir($dir,0700,true) && !is_dir($dir)) throw new \RuntimeException('Stockage privé inaccessible.');
    $settings=is_file($dir.'/settings.php')?require $dir.'/settings.php':[];
    $lock=fopen($dir.'/write.lock','c');
    if (!$lock || !flock($lock,LOCK_EX)) throw new \RuntimeException('Verrou indisponible.');
    try {
        $path=$dir.'/data.json'; $now=$time??time();
        $square=new SquareGateway($dir,$ctx,$now);
        if ($a==='_oauth') return $square->callback($in);
        $vault=new Vault($dir,'Channels');
        $channels=$vault->read();
        if (str_starts_with($a,'channels.')) {
            check($admin,'Accès refusé.');
            $info=manageChannels($vault,$channels,substr($a,9),$in,$settings,$ctx,$now);
            $info['cron']=is_file($dir.'/cron.ok')?filemtime($dir.'/cron.ok'):0;
            $info['sales']=$square->mode();
            return ['result'=>$info];
        }
        $settings=channelSettings($settings,$channels);
        $settings['canManageChannels']=!empty($ctx['manager']) && (!empty($ctx['joomlaManager']) || !empty($channels['delegated']));
        $settings['gateway']=$square;
        $settings['company']=$ctx['company']??'';
        $settings['site']??=$ctx['site']??'';
        $exists=is_file($path);
        $s=$exists?json_decode(file_get_contents($path),true,512,JSON_THROW_ON_ERROR):seed($now);
        $s['now']=$now;
        $before=$s;
        if ($a==='tick') $square->cron($s);
        if ($a==='tick' || $admin) tick($s);
        if (!$admin && $a!=='tick' && !empty($in['token'])) {
            $requested=$s['jobs'][(int)($in['id']??0)]??null;
            check($requested && validLink($requested,$in,$now),'Ce lien est invalide ou expiré.');
        }
        $readonly=in_array($a,['read','availability','tick','_hook','verify'],true);
        if (!$readonly && $admin) check((int)($in['version']??0)===$s['version'],'Données modifiées ailleurs. Actualisez avant de réessayer.');
        if ($a==='_hook') {
            $square->webhook($s,$in);
            $result=[];
        } elseif (str_starts_with($a,'square.')) {
            check($admin,'Accès refusé.');
            $result=$square->settings(substr($a,7),$in,$s['jobs']);
        } else $result=action($s,$a,$in,$admin,$settings);
        if (!$readonly && $admin) tick($s);
        if (!$exists || !$readonly || $s!==$before) {
            $s['version']++;
            $keys=[];
            foreach ($s['messages'] as $key=>$m) {
                if ($m['status']!=='En attente') continue;
                $keys[]=$key;
                $s['messages'][$key]['status']='Transmission à vérifier';
            }
            persist($dir,$path,$s);
            if ($keys) {
                deliver($s,$settings,$keys);
                persist($dir,$path,$s);
            }
        }
        if (in_array($a,['tick','availability','_hook'],true)) return $result;
        return ['result'=>$result,'data'=>present($s,$admin,$in,$settings)];
    } finally {
        flock($lock,LOCK_UN); fclose($lock);
    }
}
function persist(string $dir,string $path,array $s):void {
    $data=json_encode($s,JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    $tmp=tempnam($dir,'lx-');
    if (file_put_contents($tmp,$data)!==strlen($data) || !rename($tmp,$path)) throw new \RuntimeException('Écriture impossible.');
}
