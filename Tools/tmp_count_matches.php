<?php
/**
 * count_matches.php
 */

$reportFile = __DIR__ . '/logs/name_update_validation_report.csv';

if (!file_exists($reportFile)) {
    die("File not found\n");
}

$handle = fopen($reportFile, 'r');
$header = fgetcsv($handle);

$stats = [
    'MATCH' => 0,
    'S23_MISMATCH' => 0,
    'MISMATCH' => 0,
    'NOT_FOUND' => 0,
    'SKIPPED' => 0,
    'ERROR' => 0
];

echo "Analyzing Report Rows:\n";
while ($row = fgetcsv($handle)) {
    if (count($row) < 5) continue;
    $status = trim($row[4]); // Status Column
    if (isset($stats[$status])) {
        $stats[$status]++;
    } else {
        $stats[$status] = 1;
    }
}
fclose($handle);

print_r($stats);
