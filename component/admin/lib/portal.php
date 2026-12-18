<?php
namespace LX;
require_once __DIR__.'/http.php';

function portal(string $dir,bool $demo,bool $local=false):void {
    privateHeaders();
    if (!$local && (empty($_SERVER['HTTPS']) || $_SERVER['HTTPS']==='off')) {
        header('Location: https://locationxpress.ca/gestion/'.($demo?'demo/':''),true,303);
        return;
    }
    $area=$demo?'demo':'staff';
    $sessions=$dir.'/sessions-'.$area;
    if (!is_dir($sessions) && !@mkdir($sessions,0700,true) && !is_dir($sessions)) {
        http_response_code(503);echo 'Stockage des sessions indisponible.';return;
    }
    session_name(($local?'':'__Host-').'LX'.ucfirst($area));
    session_save_path($sessions);
    session_set_cookie_params(['secure'=>!$local,'httponly'=>true,'samesite'=>'Lax','path'=>'/']);
    if (!session_start(['use_strict_mode'=>1,'use_only_cookies'=>1,'use_trans_sid'=>0,
        'gc_probability'=>1,'gc_divisor'=>50,'gc_maxlifetime'=>$demo?7200:1800,'cache_limiter'=>''])) {
        http_response_code(503);echo 'Session indisponible.';return;
    }
    $now=time();
    $post=$_SERVER['REQUEST_METHOD']==='POST';
    $task=$_POST['portalAction']??'';
    $member=$demo?[]:staffSession($dir,$_SESSION,$now);
    $allowed=$demo && demoAuthorized($dir,$_SESSION,$now);
    if (($demo && !$allowed && (isset($_SESSION['demoRevision']) || isset($_SESSION['demo']))) ||
        (!$demo && !$member && isset($_SESSION['login']))) {
        $_SESSION=[];
        session_regenerate_id(true);
    }
    $_SESSION['seen']=$now;
    $csrf=$_SESSION['csrf']??=token();
    if ($post && $task!=='') {
        if (!is_string($_POST['csrf']??null) || !hash_equals($csrf,$_POST['csrf'])) {
            http_response_code(403);echo 'Session expirée. <a href="./">Recommencer</a>';return;
        }
        if ($allowed && $task==='reset') {
            unset($_SESSION['demo']);
            header('Location: /gestion/demo/',true,303);
            return;
        }
        if ($task==='logout') {
            $_SESSION=[];
            session_destroy();
            setcookie(session_name(),'',1,'/','',!$local,true);
            $next=$demo?'/':'/gestion/';
            header('Location: '.$next,true,303);
            return;
        }
    }
    if ($demo) {
        $catalogue=isset($_GET['catalogue']);
        if ($allowed) {
            serve($dir,'/',!$catalogue,$csrf,'Démo',false,'','demo');
            return;
        }
        if ($post && $task==='') {
            http_response_code(401);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['error'=>'Code d’accès à la démo requis.']);
            return;
        }
        $error='';
        if ($post) {
            try {
                check($task==='unlock','Actualisez la page et entrez votre code.');
                $grant=demoUnlock($dir,$_POST,$now,$_SERVER['REMOTE_ADDR']);
                if (!session_regenerate_id(true)) throw new \RuntimeException('Session indisponible.');
                $_SESSION=$grant;
                header('Location: /gestion/demo/'.($catalogue?'?catalogue':''),true,303);
                return;
            } catch (\DomainException $e) {
                $error=$e->getMessage();
                http_response_code(422);
            }
        }
        loginView($csrf,'',false,false,$error,true);
        return;
    }
    if ($member) {
        serve($dir,'/',true,$csrf,$member['name'],$member['square'],
            $local?'http://127.0.0.1:8912/':'https://locationxpress.ca/','staff',$member['company'],$member);
        return;
    }
    if (($_GET['lx']??'')==='oauth') {
        header('Location: /gestion/?connexion&expired=1',true,303);
        return;
    }
    if ($post && $task==='') {
        http_response_code(401);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['error'=>'Session expirée. Reconnectez-vous.']);return;
    }
    $activation=$_COOKIE[$local?'LXActivation':'__Host-LXActivation']??'';
    $ready=is_string($activation) && preg_match('/^([a-z][a-z0-9._-]{2,39})\.([a-f0-9]{32})$/D',$activation,$match);
    $personal=$ready && !isset($_GET['connexion']) && !isset($_GET['activation']);
    $activate=$personal || isset($_GET['activation']);
    $login=$personal?$match[1]:'';
    $error=isset($_GET['expired'])?'Session expirée. Reconnectez-vous et relancez la connexion Square.':'';
    if ($post) {
        try {
            check($task===($activate?'activate':'login'),'Actualisez la page.');
            $input=$_POST;
            if ($personal) {$input['login']=$match[1];$input['code']=$match[2];}
            $updated=staffAuthenticate($dir,$task,$input,$now,$_SERVER['REMOTE_ADDR']);
            if (!session_regenerate_id(true)) throw new \RuntimeException('Session indisponible.');
            $_SESSION=$updated;
            if ($ready) inviteCookie('',$local);
            header('Location: /gestion/',true,303);
            return;
        } catch (\DomainException $e) {
            $error=$e->getMessage();
            if (!$personal && is_string($_POST['login']??null)) $login=substr($_POST['login'],0,40);
            http_response_code(422);
        }
    }
    loginView($csrf,$login,$activate,$personal,$error);
}

function loginView(string $csrf,string $login,bool $activate,bool $personal,string $error,bool $demo=false):void {
    header('Content-Type: text/html; charset=utf-8');
    $title=$demo?'Démonstration privée':($activate?'Activer mon accès':'Espace de gestion');
    $svg='/media/com_locationxpress/icons.svg#';
    ?>
<!doctype html>
<html lang="fr-CA"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?=$title?> · LocationXpress</title>
<?php faviconLinks(); ?>
<link rel="stylesheet" href="/media/com_locationxpress/style.css?v=<?=LX_VERSION?>">
</head><body class="login">
<main>
<div class="logo"><svg width="44" height="44" aria-hidden="true"><use href="<?=$svg?>calendar-check"/></svg>
<div>LOCATION<br><strong>XPRESS</strong></div></div>
<section class="card">
<h1><?=$title?></h1>
<p><?=$demo?'Entrez le code reçu avec votre invitation. Aucun compte à créer.':($activate?'Choisissez votre mot de passe LocationXpress.':'Connectez-vous pour gérer vos locations.')?></p>
<?php if ($error!==''): ?><div role="alert" class="error"><?=htmlspecialchars($error,ENT_QUOTES)?></div><?php endif ?>
<form method="post">
<input type="hidden" name="csrf" value="<?=$csrf?>">
<?php if ($demo): ?>
<input type="hidden" name="portalAction" value="unlock">
<label>Code d’accès<input type="password" name="code" autocomplete="one-time-code" autocapitalize="characters" spellcheck="false" required maxlength="64" placeholder="XXXX-XXXX-XXXX"></label>
<button class="btn primary" type="submit">Ouvrir la démo <svg width="18" height="18" aria-hidden="true"><use href="<?=$svg?>arrow-right"/></svg></button>
<?php else: ?>
<input type="hidden" name="portalAction" value="<?=$activate?'activate':'login'?>">
<label>Identifiant<input name="login" autocomplete="username" autocapitalize="none" spellcheck="false" required maxlength="40" value="<?=htmlspecialchars($login,ENT_QUOTES)?>" <?=$personal?'readonly':''?>></label>
<?php if ($activate && !$personal): ?><label>Code d’activation<input name="code" autocomplete="one-time-code" required maxlength="64"></label><?php endif ?>
<label><?=$activate?'Nouveau mot de passe':'Mot de passe'?><input type="password" name="password" autocomplete="<?=$activate?'new':'current'?>-password" required <?=$activate?'minlength="12"':''?> maxlength="72"></label>
<?php if ($activate): ?>
<label>Confirmer le mot de passe<input type="password" name="repeat" autocomplete="new-password" required minlength="12" maxlength="72"></label>
<p class="hint">Au moins 12 caractères, jusqu’à 72 octets.</p>
<?php endif ?>
<button class="btn primary" type="submit"><?=$activate?'Activer et ouvrir le tableau de bord':'Se connecter'?> <svg width="18" height="18" aria-hidden="true"><use href="<?=$svg?>arrow-right"/></svg></button>
<?php endif ?>
</form>
<?php if ($demo): ?>
<a class="loginlink" href="/index.php?option=com_locationxpress">Consulter le catalogue public</a>
<?php elseif ($activate): ?>
<a class="loginlink" href="?connexion">J’ai déjà un accès</a>
<?php else: ?>
<a class="loginlink" href="?activation">J’ai un code d’activation</a>
<details><summary>Mot de passe oublié ?</summary><p>Demandez un nouveau code au responsable de votre équipe, puis choisissez « J’ai un code d’activation ».</p></details>
<?php endif ?>
</section>
<?php if ($demo): ?>
<a class="trydemo" href="/gestion/">Accès du personnel</a>
<?php else: ?>
<a class="trydemo" href="/gestion/demo/"><svg width="19" height="19" aria-hidden="true"><use href="<?=$svg?>eye"/></svg> Accéder à la démo avec un code</a>
<?php endif ?>
</main>
</body></html>
<?php
}
