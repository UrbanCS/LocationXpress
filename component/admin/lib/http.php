<?php
namespace LX;
require_once __DIR__.'/store.php';

function serve(string $dir,string $root,bool $admin,string $csrf,string $user,bool $manager=false,string $site=''):void {
    ini_set('display_errors','0');
    header('Cache-Control: private, no-store, max-age=0');
    header('Referrer-Policy: no-referrer');
    header('X-Content-Type-Options: nosniff');
    header('X-Robots-Tag: noindex, nofollow');
    header("Content-Security-Policy: default-src 'self'; frame-ancestors 'self'; script-src 'self'; style-src 'self' 'unsafe-inline'; object-src 'none'; base-uri 'none'; form-action 'self'");
    $ctx=['site'=>$site,'manager'=>$admin && $manager,'session'=>hash('sha256',$csrf)];
    $route=$_GET['lx']??'';
    if ($route==='oauth' && $admin && $_SERVER['REQUEST_METHOD']==='GET') {
        $status='failed';
        try {$status=run($dir,'_oauth',$_GET,true,null,$ctx);}
        catch (\Throwable) {}
        $env=($_GET['env']??'')==='production'?'production':'sandbox';
        header('Location: '.$root.'administrator/index.php?option=com_locationxpress#paiements/'.$env.'/'.$status,true,303);
        return;
    }
    if ($route==='hook' && !$admin && $_SERVER['REQUEST_METHOD']==='POST') {
        try {
            $raw=file_get_contents('php://input',false,null,0,1000001);
            check(strlen($raw)<=1000000,'Notification trop volumineuse.');
            run($dir,'_hook',['body'=>$raw,'env'=>$_GET['env']??'',
                'signature'=>$_SERVER['HTTP_X_SQUARE_HMACSHA256_SIGNATURE']??''],false,null,$ctx);
            http_response_code(204);
        } catch (\DomainException $e) {
            http_response_code($e->getMessage()==='Signature incorrecte.'?403:503);
        } catch (\Throwable) {http_response_code(503);}
        return;
    }
    if ($_SERVER['REQUEST_METHOD']==='POST') {
        header('Content-Type: application/json; charset=utf-8');
        try {
            check(hash_equals($csrf,$_SERVER['HTTP_X_LX_TOKEN']??''),'Session expirée. Actualisez la page.');
            check(($_SERVER['CONTENT_LENGTH']??0)<7500000,'Fichier trop volumineux.');
            $in=json_decode(file_get_contents('php://input'),true,20,JSON_THROW_ON_ERROR);
            $a=field($in,'action',30,true);
            check($a!=='tick' && !str_starts_with($a,'_'),'Action privée.');
            echo json_encode(run($dir,$a,$in,$admin,null,$ctx),JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
        } catch (\DomainException $e) {
            http_response_code(422); echo json_encode(['error'=>$e->getMessage()]);
        } catch (\Throwable $e) {
            error_log('LocationXpress '.get_class($e).' '.basename($e->getFile()).' '.$e->getLine());
            http_response_code(500); echo json_encode(['error'=>'Échec du traitement. Vérifiez les données et le stockage du serveur.']);
        }
        return;
    }
    $assets=htmlspecialchars($root.'media/com_locationxpress/',ENT_QUOTES);
    $title=$admin?'Gestion des locations':'Catalogue d’équipement';
    $version='1.1.0';
    header('Content-Type: text/html; charset=utf-8');
    ?>
<!doctype html>
<html lang="fr-CA"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?=$title?> · LocationXpress</title>
<link rel="stylesheet" href="<?=$assets?>style.css?v=<?=$version?>">
<script defer src="<?=$assets?>app.js?v=<?=$version?>"></script></head>
<body data-root="<?=htmlspecialchars($root,ENT_QUOTES)?>" data-admin="<?=$admin?'1':'0'?>" data-token="<?=htmlspecialchars($csrf,ENT_QUOTES)?>" data-user="<?=htmlspecialchars($user,ENT_QUOTES)?>">
<div id="app"><p class="loading">Chargement de LocationXpress…</p></div>
<dialog id="dialog"></dialog><div id="toast" role="status" aria-live="polite"></div>
</body></html>
<?php
}
