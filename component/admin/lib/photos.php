<?php
namespace LX;

// Each product holds an ordered list of content hashes. The first image is the cover.
function photoFile(string $file):string {
    check(preg_match('/^[a-f0-9]{64}\.(?:jpg|png|webp|avif)$/D',$file),'Référence de photo invalide.');
    return $file;
}
function photoFolder(string $path):void {
    check(!is_link($path) && (is_dir($path) || @mkdir($path,0700,true) || is_dir($path)),'Dossier de photos indisponible.');
}
function storePhoto(string $base,string $bytes,string $ext):string {
    $name=photoFile(hash('sha256',$bytes).'.'.$ext);
    photoFolder($base.'/equipment');
    $path=$base.'/equipment/'.$name;
    check(!is_link($path),'Photo inaccessible.');
    if(!is_file($path))privateWrite($path,$bytes);
    check(hash_file('sha256',$path)===substr($name,0,64),'Vérification de la photo impossible.');
    return $name;
}
function uploadedPhoto(string $encoded):string {
    check(strlen($encoded)<=1800000,'Photo trop volumineuse.');
    $raw=base64_decode($encoded,true);
    $info=$raw?@getimagesizefromstring($raw):false;
    check($info && in_array($info[2],[IMAGETYPE_JPEG,IMAGETYPE_PNG,IMAGETYPE_WEBP],true) &&
        max($info[0],$info[1])<=3000 && $info[0]*$info[1]<=5000000,'Photo invalide ou trop grande.');
    // Re-encode user uploads to strip metadata and any non-image payload.
    $src=@imagecreatefromstring($raw);
    check($src,'Image illisible.');
    $ratio=min(1,1600/max($info[0],$info[1]));
    $w=max(1,(int)round($info[0]*$ratio));$h=max(1,(int)round($info[1]*$ratio));
    $image=imagecreatetruecolor($w,$h);
    imagefill($image,0,0,imagecolorallocate($image,255,255,255));
    check(imagecopyresampled($image,$src,0,0,0,0,$w,$h,$info[0],$info[1]),'Conversion impossible.');
    ob_start();
    try{check(imagejpeg($image,null,90),'Conversion impossible.');return ob_get_contents();}
    finally{ob_end_clean();}
}
function editPhotos(array &$p,array $in,array $settings):void {
    $items=$in['gallery']??null;
    check(is_array($items) && array_is_list($items) && count($items)<=6,'Maximum de six photos par équipement.');
    $demo=!empty($settings['demo']);
    check($demo || !empty($settings['photoBase']),'Stockage des photos indisponible.');
    $new=[];$uploads=[];
    foreach($items as $item){
        if(is_int($item)){
            check(isset($p['photos'][$item]),'Photo introuvable sur cette fiche.');
            $name=$p['photos'][$item];
        }else{
            check(is_array($item) && count($item)===1 && is_string($item['image']??null),'Envoi de photo invalide.');
            $bytes=uploadedPhoto($item['image']);
            $name=$demo?'data:image/jpeg;base64,'.base64_encode($bytes):hash('sha256',$bytes).'.jpg';
            if(!$demo)$uploads[$name]=$bytes;
        }
        check(!in_array($name,$new,true),'Cette photo est déjà sur la fiche.');
        $new[]=$name;
    }
    foreach($uploads as $bytes)storePhoto($settings['photoBase'],$bytes,'jpg');
    $p['photos']=$new;
    unset($p['photo']);
}

// A separate public path for every company and product allows immediate removal
// without affecting another record referencing the same private original.
function photoCache(string $base):string {
    $root=dirname($base).'/public_html';
    $cache=$root.'/images/locationxpress';
    return basename($base)==='lx-data' && is_dir($root) && !is_link($cache) ? $cache:'';
}
function photoPath(string $tenant,int $id,string $name):string {
    check(preg_match('/^(main|[a-f0-9]{32})$/D',$tenant) && $id>0,'Fiche inconnue.');
    return '/'.$tenant.'-'.$id.'-'.photoFile($name);
}
function syncPhotoCache(string $base,string $tenant,array $previous,array $next,bool $publish):void {
    $cache=photoCache($base);
    if(!$cache)return;
    foreach($publish?$next:$previous as $id=>$p){
        if(empty($p['photos']) || !inCatalog($p))continue;
        $other=($publish?$previous:$next)[$id]??null;
        $same=$other && inCatalog($other)?($other['photos']??[]):[];
        foreach(array_diff($p['photos'],$same) as $name){
            $file=$cache.photoPath($tenant,$id,$name);
            if(!$publish){
                check(!is_link($file) && (!is_file($file) || @unlink($file)),'Retrait de la photo publique impossible.');
                continue;
            }
            // The checked application route remains available if the cache is unavailable.
            if(!is_dir($cache) && !@mkdir($cache,0755,true) && !is_dir($cache))continue;
            if(is_link($cache) || is_link($file))continue;
            if(!file_exists($cache.'/index.html') && ($index=@fopen($cache.'/index.html','x'))){
                fwrite($index,'<!doctype html><title>LocationXpress</title>');fclose($index);
            }
            $source=$base.'/equipment/'.$name;
            if(!is_file($source) || is_link($source) || hash_file('sha256',$source)!==substr($name,0,64))continue;
            $temp=@tempnam($cache,'lx-');
            if(!$temp)continue;
            if(!@copy($source,$temp) || !@chmod($temp,0644) || !@rename($temp,$file))@unlink($temp);
        }
    }
}
function photoView(array $p,bool $admin,array $settings):array {
    if(empty($p['photos']) || !empty($settings['demo'])){
        if(!empty($p['photos']))$p['photo']=$p['photos'][0];
        return $p;
    }
    $base=$settings['photoBase']??'';
    $cache=$base!==''?photoCache($base):'';
    $company=$settings['company']??'';
    $public=inCatalog($p);
    $urls=[];
    foreach($p['photos'] as $name){
        $path=photoPath($company?:'main',$p['id'],$name);
        if($public && $cache && is_file($cache.$path) && !is_link($cache.$path)){
            $urls[]='/images/locationxpress'.$path;
        }else{
            $route=$admin?(($settings['photoStaff']??false)?'/gestion/?':'/administrator/index.php?option=com_locationxpress&'):catalogPath($company).'&';
            $urls[]=$route.'lx=equipment&id='.$p['id'].'&file='.$name;
        }
    }
    $p['photos']=$urls;$p['photo']=$urls[0];
    return $p;
}
function serveEquipmentPhoto(string $dir,bool $admin,bool $driver):void {
    try{
        check(!$driver && is_string($_GET['file']??null) && is_string($_GET['id']??null),'Photo inconnue.');
        $file=photoFile($_GET['file']);
        $base=baseDir($dir);$guard=gate($base);
        $p=loadState($base,tenantKey($dir),$dir.'/data.json')['products'][$_GET['id']]??null;
        check($p && ($admin || inCatalog($p)) && in_array($file,$p['photos']??[],true),'Photo inaccessible.');
        $path=$base.'/equipment/'.$file;
        check(is_file($path) && !is_link($path),'Photo indisponible.');
        $type=pathinfo($file,PATHINFO_EXTENSION);
        header('Content-Type: image/'.($type==='jpg'?'jpeg':$type));
        readfile($path);
    }catch(\Throwable){http_response_code(404);}
}
