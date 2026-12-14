<?php
if (PHP_SAPI!=='cli') exit;
require_once __DIR__.'/lib/store.php';
$base=dirname(__DIR__,4).'/lx-data';
if ($argc!==2) exit("Usage: php recover.php NOM.lxb\n");
$target=dirname($base).'/lx-restore-'.bin2hex(random_bytes(6));
LX\recoverCopy($base,$argv[1],$target);
echo 'Copie restaurée et vérifiée dans '.$target.PHP_EOL;
