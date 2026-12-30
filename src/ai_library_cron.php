#!/usr/bin/php
<?php
if (php_sapi_name() !== 'cli') {
    exit("This script can only be run from the command line.\n");
}

require_once __DIR__ . '/include.php';
require_once __DIR__ . '/ai_library.php';

$lib = new ai_library($db);
$items = $lib->listAll();

foreach ($items as $item) {
    $lib->refresh($item);
}
