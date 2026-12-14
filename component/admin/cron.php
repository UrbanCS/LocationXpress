<?php
if (PHP_SAPI !== 'cli') exit;
require_once __DIR__.'/lib/store.php';
$count=LX\scheduledRuns(dirname(__DIR__,4).'/lx-data');
echo date(DATE_ATOM)." LocationXpress OK ($count)\n";
