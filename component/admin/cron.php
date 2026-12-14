<?php
if (PHP_SAPI !== 'cli') exit;
require_once __DIR__.'/lib/store.php';
LX\run(dirname(__DIR__,4).'/lx-data', 'tick', [], false);
echo date(DATE_ATOM)." LocationXpress OK\n";
