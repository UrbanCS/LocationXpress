<?php
// CLI maintenance only. Never published under the Joomla document root.
if(PHP_SAPI!=='cli')exit;
use function LX\{check,gate,locations,loadState,saveState,inCatalog,photoFile,storePhoto,photoCache,photoPath};

// Build an offline bundle. Input files use the SHA-256 of their original URL as
// their basename. Decode the entire file here, including the original AVIF.
function makePhotoBundle(array $rows,string $dir,string $destination):array {
    $zip=new ZipArchive;
    check($zip->open($destination,ZipArchive::CREATE|ZipArchive::OVERWRITE)===true,'ZIP');
    $manifest=[];$added=[];
    foreach($rows as $row){
        $url=$row['photo'];
        check(preg_match('~^https://pub-cdd804bab42743428e9e8d044bc0f665\.r2\.dev/uploads/[^?#]+$~D',$url),'Unexpected host');
        $key=hash('sha256',$url);
        if(isset($manifest[$key]))continue;
        $bytes=file_get_contents($dir.'/'.$key.'.bin');
        check($bytes && strlen($bytes)<=4000000,'Source size');
        $info=@getimagesizefromstring($bytes);
        $ext=[IMAGETYPE_JPEG=>'jpg',IMAGETYPE_WEBP=>'webp',IMAGETYPE_PNG=>'png',IMAGETYPE_AVIF=>'avif'][$info[2]??0]??null;
        check($ext && $info[0]*$info[1]<=8000000 && @imagecreatefromstring($bytes),'Damaged source photo');
        $file=hash('sha256',$bytes).'.'.$ext;
        $manifest[$key]=$file;
        if(!isset($added[$file]))check($zip->addFromString($file,$bytes),'ZIP write');
        $added[$file]=true;
    }
    check($zip->addFromString('manifest.json',json_encode($manifest,JSON_THROW_ON_ERROR)) && $zip->close(),'ZIP incomplete');
    return $manifest;
}

// Only the supplied spaces are eligible. Compare the reviewed content hashes,
// preserve unrelated fields, and roll back previous writes if any space fails.
function migratePhotoBundle(string $base,array $tenants,string $archive,string $hash,int $expected):array {
    check(hash_file('sha256',$archive)===$hash,'Photo package checksum mismatch');
    $zip=new ZipArchive;
    check($zip->open($archive)===true,'Invalid photo archive');
    $manifest=json_decode($zip->getFromName('manifest.json'),true,4,JSON_THROW_ON_ERROR);
    $files=array_unique($manifest);
    foreach($files as $name){
        photoFile($name);
        $bytes=$zip->getFromName($name);
        check($bytes && hash('sha256',$bytes)===substr($name,0,64),'Bad photo checksum');
        check(storePhoto($base,$bytes,pathinfo($name,PATHINFO_EXTENSION))===$name,'Staging failed');
    }
    $zip->close();
    $guard=gate($base,true);
    $paths=locations($base);$written=[];$old=[];$new=[];$summary=[];
    try{
        foreach($tenants as $tenant){
            check(isset($paths[$tenant]),'Unknown workspace');
            $old[$tenant]=$s=loadState($base,$tenant,$paths[$tenant].'/data.json');
            $count=0;
            foreach($s['products'] as $id=>$p){
                if(!inCatalog($p))continue;
                check(!empty($p['source']) && !empty($p['photo']) && !isset($p['photos']),'Catalog changed');
                $key=hash('sha256',$p['photo']);
                check(isset($manifest[$key]),'Unreviewed photo');
                $s['products'][$id]['photos']=[$manifest[$key]];
                unset($s['products'][$id]['photo']);
                $count++;
            }
            check($count===$expected,'Unexpected product count');
            $summary[$tenant]=$count;
            $s['version']++;
            $s['events'][]=['at'=>time(),'actor'=>'Maintenance','op'=>'catalog.photos','id'=>0,'fields'=>['photos']];
            $new[$tenant]=$s;
        }
        foreach($tenants as $tenant){
            $path=$paths[$tenant].'/data.json';
            saveState($base,$tenant,$path,$new[$tenant],$old[$tenant]);
            $written[]=$tenant;
            check(loadState($base,$tenant,$path)===$new[$tenant],'Data verification failed');
            if($cache=photoCache($base))foreach($new[$tenant]['products'] as $id=>$p){
                if(!inCatalog($p))continue;
                $file=$p['photos'][0];$published=$cache.photoPath($tenant,$id,$file);
                check(is_file($published) && hash_file('sha256',$published)===substr($file,0,64),'Public copy missing');
            }
        }
        return $summary;
    }catch(Throwable $e){
        foreach(array_reverse($written) as $tenant)
            saveState($base,$tenant,$paths[$tenant].'/data.json',$old[$tenant],$new[$tenant]);
        throw $e;
    }finally{fclose($guard);}
}
