<?php
// Local preview only. Never packaged with the Joomla extension.
if (PHP_SAPI!=='cli-server' || !in_array($_SERVER['REMOTE_ADDR'],['127.0.0.1','::1'],true)) exit;
if (str_starts_with($_SERVER['REQUEST_URI'],'/media/com_locationxpress/')) {
    $file=dirname(__DIR__).'/component/media/'.basename(parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH));
    if (!is_file($file)) {http_response_code(404); exit;}
    header('Content-Type: '.(['js'=>'text/javascript','css'=>'text/css','svg'=>'image/svg+xml','png'=>'image/png','woff2'=>'font/woff2'][pathinfo($file,PATHINFO_EXTENSION)]??'text/plain'));
    readfile($file); exit;
}
require_once dirname(__DIR__).'/component/admin/lib/http.php';
$storage=getenv('LX_PREVIEW_DATA')?:dirname(__DIR__).'/.local';
$route=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
if (in_array($route,['/gestion/','/gestion/demo/'],true)) {
    require_once dirname(__DIR__).'/component/admin/lib/portal.php';
    LX\portal($storage,str_ends_with($route,'demo/'),true);
    exit;
}
session_start();
$_SESSION['lx']??=bin2hex(random_bytes(24));
LX\serve($storage,'/',str_starts_with($_SERVER['REQUEST_URI'],'/administrator/'), $_SESSION['lx'],'Administrateur',true,'http://127.0.0.1:8912/');
