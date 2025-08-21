<?php

require_once '/home/thinkvpc/public_html/portal/crons/classes/Reminder.php';
$r = new Reminder();

$now1 = date('Y-m-d h:i:s', time());
echo "Start sending email: $now1 \n";
$r->getTasksList();
$now2 = date('Y-m-d h:i:s', time());
echo "End of sending email: $now2 \n";