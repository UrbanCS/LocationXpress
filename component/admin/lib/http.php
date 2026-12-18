<?php
namespace LX;
require_once __DIR__.'/access.php';
require_once __DIR__.'/places.php';
const LX_VERSION='2.2.0';

function faviconLinks(string $root='/'):void {
    $base=htmlspecialchars($root.'media/com_locationxpress/',ENT_QUOTES);
    foreach ([16,32,48,64] as $size) {
        $href=$base."favicon-$size.png?v=".LX_VERSION;
        echo '<link rel="icon" type="image/png" sizes="'.$size.'x'.$size.'" href="'.$href.'">'."\n";
    }
}

function inviteCookie(string $value,bool $local=false):void {
    setcookie($local?'LXActivation':'__Host-LXActivation',$value,['path'=>'/','httponly'=>true,'samesite'=>'Lax',
        'secure'=>!$local,'expires'=>$value===''?1:time()+86400]);
}

function privateHeaders():void {
    ini_set('display_errors','0');
    header('Cache-Control: private, no-store, max-age=0');
    header('Referrer-Policy: no-referrer');
    header('X-Content-Type-Options: nosniff');
    header('X-Robots-Tag: noindex, nofollow');
    header("Content-Security-Policy: default-src 'self'; img-src 'self' data: https://pub-cdd804bab42743428e9e8d044bc0f665.r2.dev; frame-ancestors 'self'; script-src 'self'; style-src 'self' 'unsafe-inline'; object-src 'none'; base-uri 'none'; form-action 'self'");
}

function serve(string $dir,string $root,bool $admin,string $csrf,string $user,bool $manager=false,string $site='',string $area='joomla',string $company='',array $member=[]):void {
    privateHeaders();
    $storage=$dir;
    if (isset($_GET['company'])) {
        if ($area!=='joomla' || $admin || !is_string($_GET['company']) || $_GET['company']==='') {
            http_response_code(404);return;
        }
        $company=$_GET['company'];
    }
    if ($company!=='') {
        try {$storage=companyPath($dir,$company);}
        catch (\DomainException) {http_response_code(404);return;}
        if (!existsCompany($storage)) {http_response_code(404);return;}
        if (!$admin) $csrf=hash_hmac('sha256','company:'.$company,$csrf);
    }
    $joomlaManager=$admin && $manager && $area==='joomla' && $company==='';
    $squareManager=$joomlaManager || ($area==='staff' && $admin && $company!=='' && $manager);
    $reviewCompany=$admin && $area==='staff' && $company===''?($member['reviewCompany']??''):'';
    $ctx=['site'=>$site,'manager'=>$squareManager,'joomlaManager'=>$joomlaManager,'company'=>$company,'session'=>hash('sha256',$csrf)];
    if ($admin) {
        $ctx['rights']=$squareManager?RIGHTS:($member['rights']??STAFF_RIGHTS);
        $ctx['companyStaff']=$area==='staff' && $company!=='';
        $ctx['driver']=!empty($member['driver']);
        $ctx['actor']=$area==='staff'?$member['login']:'Joomla · '.$user;
    }
    $route=$area==='demo'?'':($_GET['lx']??'');
    $ctx['photoStaff']=$area==='staff';
    if ($route==='equipment' && $_SERVER['REQUEST_METHOD']==='GET') {
        serveEquipmentPhoto($storage,$admin,!empty($ctx['driver']));
        return;
    }
    if ($route==='oauth' && $admin && $_SERVER['REQUEST_METHOD']==='GET') {
        $status='failed';
        try {if ($squareManager) $status=run($storage,'_oauth',$_GET,true,null,$ctx);}
        catch (\Throwable) {}
        $env=($_GET['env']??'')==='production'?'production':'sandbox';
        $destination=$area==='staff'?'gestion/':'administrator/index.php?option=com_locationxpress';
        header('Location: '.$root.$destination.'#paiements/'.$env.'/'.$status,true,303);
        return;
    }
    if ($route==='hook' && !$admin && $_SERVER['REQUEST_METHOD']==='POST') {
        try {
            $raw=file_get_contents('php://input',false,null,0,1000001);
            check(strlen($raw)<=1000000,'Notification trop volumineuse.');
            run($storage,'_hook',['body'=>$raw,'env'=>$_GET['env']??'',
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
            if (!hash_equals($csrf,$_SERVER['HTTP_X_LX_TOKEN']??'')) {
                http_response_code(401);echo json_encode(['error'=>'Session expirée. Actualisez la page.']);return;
            }
            $max=$area==='demo'?1100000:7500000;
            check(($_SERVER['CONTENT_LENGTH']??0)<$max,'Fichier trop volumineux.');
            $raw=file_get_contents('php://input',false,null,0,$max);
            check(strlen($raw)<$max,'Fichier trop volumineux.');
            $in=json_decode($raw,true,20,JSON_THROW_ON_ERROR);
            check(is_array($in),'Requête invalide.');
            $a=field($in,'action',30,true);
            if (!$admin && str_starts_with($a,'account.')) {
                check($area!=='demo','Les comptes clients sont disponibles sur le catalogue de l’entreprise.');
                // Account security messages are distinct from marketing and rental notices.
                // No request field may supply their destination host or enable live mail locally.
                if(defined('_JEXEC') && $area==='joomla' && in_array($a,['account.register','account.resend'],true)){
                    check(in_array(rtrim($site,'/'),[DELIVERY_ORIGIN,'https://www.locationxpress.ca'],true),'Utilisez le catalogue sécurisé de LocationXpress.');
                    $ctx['activationEnabled']=true;
                }
                $cookieName=accountCookie(tenantKey($storage));
                $ctx['clientSession']=$_COOKIE[$cookieName]??null;
            }
            if (!empty($ctx['driver']) && $a!=='password') authorizeAction($a,$ctx);
            if ($admin && empty($ctx['driver']) && $area!=='demo' && in_array('rentals',$ctx['rights'],true)) {
                $ctx['drivers']=driverDirectory($dir,$company);
            }
            check($a!=='tick' && !str_starts_with($a,'_'),'Action privée.');
            if (str_starts_with($a,'places.')) {
                $payload=['result'=>placesAction($storage,$area==='demo',$joomlaManager,substr($a,7),$in,$csrf)];
            } elseif (str_starts_with($a,'demoAccess.')) {
                check($joomlaManager,'Gestion de la démo réservée à Joomla.');
                $payload=['result'=>demoManage($dir,substr($a,11),$in,time())];
            } elseif ($area==='demo') {
                require_once __DIR__.'/demo.php';
                $payload=runDemo($_SESSION,$a,$in,$admin,time());
                if (isset($payload['data']) && is_file($dir.'/demo-letterhead.json')) {
                    $payload['data']['invoiceProfile']=json_decode(file_get_contents($dir.'/demo-letterhead.json'),true);
                }
            } elseif (str_starts_with($a,'backup.')) {
                check($joomlaManager,'Maintenance réservée à Joomla.');
                $op=substr($a,7);
                check(in_array($op,['info','manual','verify','migrate'],true) && ($op!=='migrate' || ($in['confirm']??'')==='MYSQL'),'Opération non confirmée.');
                try {$payload=['result'=>backupTask($dir,$op)];}
                catch (\Throwable $e) {
                    error_log('LocationXpress maintenance '.get_class($e).' '.basename($e->getFile()).' '.$e->getLine());
                    throw new \DomainException('Maintenance interrompue. Vérifiez l’accès au stockage, les extensions PHP et le journal du serveur.');
                }
            } elseif ($reviewCompany!=='' && str_starts_with($a,'review.')) {
                // A shared account keeps its home workspace. Only this request is scoped to the grant.
                check(field($in,'target',40)==='','Sélection réservée à Joomla.');
                $ctx['company']=$ctx['reviewCompany']=$reviewCompany;
                $ctx['reviewBooking']=$member['reviewBooking']??'';
                check(canReview($a,$ctx),'Accès limité à la consultation et au suivi du relevé.');
                $reviewPath=companyPath($dir,$reviewCompany);
                check(existsCompany($reviewPath),'Entreprise non disponible.');
                $payload=run($reviewPath,$a,$in,true,null,$ctx);
            } elseif (str_starts_with($a,'channels.') || str_starts_with($a,'review.') || str_starts_with($a,'catalog.')) {
                check($squareManager || (str_starts_with($a,'review.') && canReview($a,$ctx)),'Accès réservé au responsable.');
                $target=field($in,'target',40);
                if ($target!=='') {
                    check($joomlaManager,'Sélection réservée à Joomla.');
                    $ctx['company']=accessRegistry($dir,function (&$db) use($target,$a) {
                        $person=$db['people'][$target]??null;
                        check(!empty($person['company']) && (!str_starts_with($a,'review.') || empty($person['employee'])),'Entreprise inconnue.');
                        return [$person['company']];
                    })[0];
                    $storage=companyPath($dir,$ctx['company']);
                    check(existsCompany($storage),'Entreprise non disponible.');
                }
                $payload=run($storage,$a,$in,true,null,$ctx);
            } elseif (str_starts_with($a,'access.') || str_starts_with($a,'team.')) {
                $team=str_starts_with($a,'team.');
                check($team?($area==='staff' && $squareManager && $company!==''):$joomlaManager,'Accès refusé.');
                $result=staffAdmin($dir,substr($a,$team?5:7),$in,true,time(),$team?$company:'',$ctx['actor']);
                if (isset($result['code']) && !empty($in['here'])) {
                    inviteCookie($result['login'].'.'.$result['code'],PHP_SAPI==='cli-server');
                    unset($result['code']);
                }
                $payload=['result'=>$result];
            } elseif ($area==='staff' && $a==='password') {
                $updated=staffAuthenticate($dir,'password',['login'=>$_SESSION['login']]+$in,time(),$_SERVER['REMOTE_ADDR'],$_SESSION);
                if (!session_regenerate_id(true)) throw new \RuntimeException('Session indisponible.');
                $_SESSION=$updated;
                $payload=['result'=>[]];
            } else {
                $payload=run($storage,$a,$in,$admin,null,$ctx);
            }
            if (isset($cookieName) && isset($payload['result']['session'])) {
                $value=$payload['result']['session'];
                setcookie($cookieName,$value,['path'=>'/','secure'=>PHP_SAPI!=='cli-server','httponly'=>true,
                    'samesite'=>'Lax','expires'=>$value===''?1:time()+3600]);
                unset($payload['result']['session']);
            }
            if ($reviewCompany!=='' && isset($payload['data'])) $payload['data']['reviewAccess']=true;
            echo json_encode($payload,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
        } catch (\DomainException $e) {
            http_response_code(422); echo json_encode(['error'=>$e->getMessage()]);
        } catch (\Throwable $e) {
            error_log('LocationXpress '.get_class($e).' '.basename($e->getFile()).' '.$e->getLine());
            http_response_code(500); echo json_encode(['error'=>'Échec du traitement. Vérifiez les données et le stockage du serveur.']);
        }
        return;
    }
    $assets=htmlspecialchars($root.'media/com_locationxpress/',ENT_QUOTES);
    $title=($area==='demo'?'Démo · ':'').($admin?'Gestion des locations':'Catalogue d’équipement');
    $version=LX_VERSION;
    $places=placesEnabled($storage,$area==='demo');
    header('Content-Type: text/html; charset=utf-8');
    ?>
<!doctype html>
<html lang="fr-CA"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?=$title?> · LocationXpress</title>
<?php if ($admin || $area==='demo') faviconLinks($root); ?>
<?php if ($admin && empty($ctx['driver'])): ?>
<link rel="stylesheet" href="<?=$assets?>quill.core.css?v=<?=$version?>">
<script defer src="<?=$assets?>quill.js?v=<?=$version?>"></script>
<?php endif; ?>
<link rel="stylesheet" href="<?=$assets?>style.css?v=<?=$version?>">
<script defer src="<?=$assets?>editor.js?v=<?=$version?>"></script>
<script defer src="<?=$assets?>photos.js?v=<?=$version?>"></script>
<script defer src="<?=$assets?>mailings.js?v=<?=$version?>"></script>
<script defer src="<?=$assets?>operations.js?v=<?=$version?>"></script>
<script defer src="<?=$assets?>review.js?v=<?=$version?>"></script>
<script defer src="<?=$assets?>catalog.js?v=<?=$version?>"></script>
<script defer src="<?=$assets?>routes.js?v=<?=$version?>"></script>
<script defer src="<?=$assets?>accounts.js?v=<?=$version?>"></script>
<script defer src="<?=$assets?>fulfillment.js?v=<?=$version?>"></script>
<script defer src="<?=$assets?>addresses.js?v=<?=$version?>"></script>
<script defer src="<?=$assets?>invoice.js?v=<?=$version?>"></script>
<script defer src="<?=$assets?>app.js?v=<?=$version?>"></script></head>
<body data-places="<?=$places?'1':'0'?>" data-company="<?=$company?>" data-area="<?=$area?>" data-root="<?=htmlspecialchars($root,ENT_QUOTES)?>" data-admin="<?=$admin?'1':'0'?>" data-token="<?=htmlspecialchars($csrf,ENT_QUOTES)?>" data-user="<?=htmlspecialchars($user,ENT_QUOTES)?>">
<div id="app"><p class="loading">Chargement de LocationXpress…</p></div>
<dialog id="dialog"></dialog><div id="toast" role="status" aria-live="polite"></div>
</body></html>
<?php
}
