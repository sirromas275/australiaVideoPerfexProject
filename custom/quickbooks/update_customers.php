<?php
require_once __DIR__ . '/customers/Customers.php';
$c = new Customers();
$users = $c->getChangedCustomers();
if (count($users) > 0) {
    foreach ($users as $userid) {
        $c->updateQBCustomer($userid);
    }
}
