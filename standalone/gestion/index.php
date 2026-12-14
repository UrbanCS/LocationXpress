<?php
// LocationXpress staff portal. Install at the site root.
$root=dirname(__DIR__);
require_once $root.'/administrator/components/com_locationxpress/lib/portal.php';
LX\portal(dirname($root).'/lx-data',false);
