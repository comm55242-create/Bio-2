<?php
$reportFile = __DIR__ . '/logs/name_update_validation_report.csv';
if (!file_exists($reportFile)) die("File not found\n");

$handle = fopen($reportFile, 'r');
$header = fgetcsv($handle);

$stats = [];

while ($row = fgetcsv($handle)) {
    if (count($row) < 5) continue;
    $status = trim($row[4]); 
    if (!isset($stats[$status])) {
        $stats[$status] = 0;
    }
    $stats[$status]++;
}
fclose($handle);

file_put_contents(__DIR__ . '/logs/match_counts.txt', print_r($stats, true));
echo "Done! check match_counts.txt\n";
?>
