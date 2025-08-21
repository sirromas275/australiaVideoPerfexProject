<?php
require_once __DIR__ . '/customers/Customers.php';
$c = new Customers();
$userid = $c->getNotPushedClients();
$c->pushClient($userid);

