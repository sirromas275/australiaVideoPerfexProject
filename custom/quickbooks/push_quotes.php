<?php

require_once __DIR__ . '/quotes/Quotes.php';
$q = new Quotes();
$id = $q->getNotPushedQuotes();
$q->pushQuote($id);