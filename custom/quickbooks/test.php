<?php

require_once __DIR__ . '/items/Items.php';
require_once __DIR__ . '/quotes/Quotes.php';
require_once __DIR__ . '/invoices/Invoices.php';
require_once __DIR__ . '/payments/Payments.php';
require_once __DIR__ . '/customers/Customers.php';

$it = new Items();
$q = new Quotes();
$i = new Invoices();
$p = new Payments();
$c = new Customers();


$d1 = '2020-02-18 21:38:45';
$update = $q->moveDateAhead($d1);
$d2=$update['pdate'] . ' ' . $update['ptime'];
echo "Old Date: $d1 <br>";
echo "New date $d2 <br>";