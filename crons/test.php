<?php

require_once '/home/thinkvpc/public_html/portal/crons/classes/Mailer.php';
require_once '/home/thinkvpc/public_html/portal/crons/classes/Reminder.php';

$m = new Mailer();
$r = new Reminder();

$m->sendTestEmail();

