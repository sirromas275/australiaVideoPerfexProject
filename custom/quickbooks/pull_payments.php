<?php
require_once __DIR__ . '/payments/Payments.php';
$p = new Payments();
$p->pullPayments();