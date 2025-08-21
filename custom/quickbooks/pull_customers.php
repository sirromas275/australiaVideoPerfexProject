<?php

require_once __DIR__ . '/customers/Customers.php';
$c = new Customers();
$c->pullCustomers();
