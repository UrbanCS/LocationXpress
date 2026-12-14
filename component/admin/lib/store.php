<?php
namespace LX;
require_once __DIR__.'/actions.php';
require_once __DIR__.'/seed.php';

// One private, locked, atomically replaced snapshot for this demonstration.
function run(string $dir,string $a,array $in,bool $admin,?int $time=null):array {
    if (!is_dir($dir) && !@mkdir($dir,0700,true) && !is_dir($dir)) throw new \RuntimeException('Stockage privé inaccessible.');
    $settings=is_file($dir.'/settings.php')?require $dir.'/settings.php':[];
    $lock=fopen($dir.'/write.lock','c');
    if (!$lock || !flock($lock,LOCK_EX)) throw new \RuntimeException('Verrou indisponible.');
    try {
        $path=$dir.'/data.json'; $now=$time??time();
        $exists=is_file($path);
        $s=$exists?json_decode(file_get_contents($path),true,512,JSON_THROW_ON_ERROR):seed($now);
        $s['now']=$now;
        $before=$s;
        if ($a==='tick' || $admin) tick($s);
        if (!$admin && $a!=='tick' && !empty($in['token'])) {
            $requested=$s['jobs'][(int)($in['id']??0)]??null;
            check($requested && validLink($requested,$in,$now),'Ce lien est invalide ou expiré.');
        }
        $readonly=in_array($a,['read','availability','tick'],true);
        if (!$readonly && $admin) check((int)($in['version']??0)===$s['version'],'Données modifiées ailleurs. Actualisez avant de réessayer.');
        $result=action($s,$a,$in,$admin,$settings);
        if (!$readonly && $admin) tick($s);
        if (!$exists || !$readonly || $s!==$before) {
            deliver($s,$settings);
            $s['version']++;
            $data=json_encode($s,JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
            $tmp=tempnam($dir,'lx-');
            if (file_put_contents($tmp,$data)!==strlen($data) || !rename($tmp,$path)) throw new \RuntimeException('Écriture impossible.');
        }
        if ($a==='tick' || $a==='availability') return $result;
        return ['result'=>$result,'data'=>present($s,$admin,$in,$settings)];
    } finally {
        flock($lock,LOCK_UN); fclose($lock);
    }
}
