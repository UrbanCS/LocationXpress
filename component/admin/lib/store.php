<?php
namespace LX;
require_once __DIR__.'/actions.php';
require_once __DIR__.'/seed.php';
require_once __DIR__.'/square.php';

// One private, locked, atomically replaced snapshot for this demonstration.
function run(string $dir,string $a,array $in,bool $admin,?int $time=null,array $ctx=[]):array|string {
    if (!is_dir($dir) && !@mkdir($dir,0700,true) && !is_dir($dir)) throw new \RuntimeException('Stockage privé inaccessible.');
    $settings=is_file($dir.'/settings.php')?require $dir.'/settings.php':[];
    $lock=fopen($dir.'/write.lock','c');
    if (!$lock || !flock($lock,LOCK_EX)) throw new \RuntimeException('Verrou indisponible.');
    try {
        $path=$dir.'/data.json'; $now=$time??time();
        $square=new SquareGateway($dir,$ctx,$now);
        if ($a==='_oauth') return $square->callback($in);
        $settings['gateway']=$square;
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
