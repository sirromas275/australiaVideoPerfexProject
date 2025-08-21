<?php

require_once __DIR__ . '/webhooks/Webhooks.php';
$w = new Webhooks();

if ($_REQUEST) {
    $w::writeLog($_REQUEST);
} else {
    $w::writeLog('There are no any data posted ...');
    echo "There are no any data posted ...";
}
