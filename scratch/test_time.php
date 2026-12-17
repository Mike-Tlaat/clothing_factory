<?php
$tests = ['08:00', '8:30', '16:45:00', '4:30 PM', '04:30 pm', '08:00:00', '14:20'];
foreach ($tests as $t) {
    $ts = strtotime($t);
    echo "$t -> " . ($ts ? date('H:i:s', $ts) : 'FAIL') . "\n";
}
