<?php
namespace LX;

function applyBrand(array &$s,array $in):void {
    if (!empty($in['remove'])) {unset($s['config']['logo']);return;}
    check(function_exists('imagecreatefromstring') && function_exists('imagejpeg'),'Activez GD pour convertir le logo.');
    $raw=$in['image']??null;
    check(is_string($raw) && strlen($raw)<1400000,'Choisissez une image de 1 Mo maximum.');
    $bytes=base64_decode($raw,true);
    check($bytes && strlen($bytes)<=1048576,'Image invalide.');
    $info=@getimagesizefromstring($bytes);
    check($info && in_array($info[2],[IMAGETYPE_PNG,IMAGETYPE_JPEG],true) && $info[0]*$info[1]<=4000000 &&
        $info[0]<=4096 && $info[1]<=4096 && min($info[0],$info[1])>0,'Choisissez un PNG ou JPEG de 4 mégapixels maximum.');
    $image=@imagecreatefromstring($bytes);
    check($image,'Logo illisible.');
    $scale=min(1,640/$info[0],240/$info[1]);
    $w=max(1,(int)round($scale*$info[0]));$h=max(1,(int)round($scale*$info[1]));
    $out=imagecreatetruecolor($w,$h);
    imagefill($out,0,0,imagecolorallocate($out,255,255,255));
    imagecopyresampled($out,$image,0,0,0,0,$w,$h,$info[0],$info[1]);
    ob_start();
    try {check(imagejpeg($out,null,90),'Conversion du logo impossible.');$jpg=ob_get_contents();}
    finally {ob_end_clean();}
    $s['config']['logo']=base64_encode($jpg);
}

// Inline image, no request to an external image host. Supply the complete
// plain-text alternative, including its private link, for text-only clients.
function brandedMessage(string $body,string $company,string $logo,string $language='fr',bool $activation=false):array {
    $en=$language==='en';
    $boundary='lx'.bin2hex(random_bytes(16));$alt=$boundary.'a';
    $company=htmlspecialchars($company,ENT_QUOTES,'UTF-8');
    $lines=explode("\n",str_replace("\r",'',$body));
    $link=end($lines);
    $action='';
    if ($activation && str_starts_with($link,DELIVERY_ORIGIN.'/') && preg_match('~#activer/[a-f0-9]{64}$~D',$link)) {
        array_pop($lines);
        $label=htmlspecialchars(array_pop($lines),ENT_QUOTES,'UTF-8');
        $url=htmlspecialchars($link,ENT_QUOTES,'UTF-8');
        $action='<p><a style="display:inline-block;background:#172234;color:white;font-weight:bold;padding:14px 20px;text-decoration:none;border-radius:6px" href="'.$url.'">'.$label.'</a></p>'.
            '<p style="font-size:13px;overflow-wrap:anywhere">'.($en?'Or copy this link into your browser':'Ou copiez ce lien dans votre navigateur').'<br>'.$url.'</p>';
    } elseif (str_starts_with($link,'https://') && preg_match('~#desabonner/[a-f0-9]{48}$~D',$link)) {
        array_pop($lines);
        $label=$en?'Unsubscribe from group emails':'Se désabonner des courriels de groupe';
        if(end($lines)===$label)array_pop($lines);
        $action='<p><a href="'.htmlspecialchars($link,ENT_QUOTES,'UTF-8').'">'.$label.'</a></p>';
    } elseif (str_starts_with($link,'https://') && str_contains($link,'#dossier/')) {
        array_pop($lines);
        $action='<p><a href="'.htmlspecialchars($link,ENT_QUOTES,'UTF-8').'">'.($en?'Open my file':'Ouvrir mon dossier').'</a></p>';
    }
    if($activation)array_shift($lines);
    $image=$logo!==''?'<img width="180" alt="'.$company.'" src="cid:logo@locationxpress.ca">':'';
    $html='<html lang="'.($en?'en-CA':'fr-CA').'"><body style="font:16px Arial;color:#202737">'.$image.
        '<h2>'.$company.'</h2><p>'.nl2br(htmlspecialchars(trim(implode("\n",$lines)),ENT_QUOTES,'UTF-8')).'</p>'.$action.'</body></html>';
    $part=fn($type,$value)=>"--$alt\r\nContent-Type: text/$type; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n".chunk_split(base64_encode($value));
    $parts=$part('plain',$body).$part('html',$html)."--$alt--\r\n";
    if($logo==='')return ['multipart/alternative; boundary="'.$alt.'"',$parts];
    $text="--$boundary\r\nContent-Type: multipart/alternative; boundary=\"$alt\"\r\n\r\n".
        $parts."--$boundary\r\nContent-Type: image/jpeg\r\n".
        "Content-ID: <logo@locationxpress.ca>\r\nContent-Disposition: inline; filename=\"logo.jpg\"\r\nContent-Transfer-Encoding: base64\r\n\r\n".
        chunk_split($logo)."--$boundary--\r\n";
    return ['multipart/related; boundary="'.$boundary.'"',$text];
}
