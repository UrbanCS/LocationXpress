<?php
// Always use the isolated demonstration, regardless of query parameters.
$root=dirname(__DIR__,2);
require_once $root.'/administrator/components/com_locationxpress/lib/portal.php';
LX\portal(dirname($root).'/lx-data',true);
