<?php
$f = fopen('missing_users.csv', 'r');
fgetcsv($f); // header
$counts = [];
while ($row = fgetcsv($f)) {
    if (!$row) continue;
    $reason = $row[4];
    $source = $row[3];
    if (!isset($counts[$source])) $counts[$source] = 0;
    if (!isset($counts[$reason])) $counts[$reason] = 0;
    $counts[$source]++;
    $counts[$reason]++;
}
fclose($f);
print_r($counts);
