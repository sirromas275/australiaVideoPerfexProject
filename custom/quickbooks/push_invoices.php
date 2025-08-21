<?php

require_once __DIR__ . '/invoices/Invoices.php';
$i = new Invoices();
$id = $i->getNotPushedInvoices();
$i->pushInvoice($id);
