<?php
require_once __DIR__ . '/payments/Payments.php';
$p = new Payments();
$id = $p->getNotPushedPayments();
$p->pushPayment($id);