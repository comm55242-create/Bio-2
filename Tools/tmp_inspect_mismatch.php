<?php
/**
 * inspect_execution_mismatch.php
 */

$reportFile = __DIR__ . '/logs/name_update_execution_report.csv';

if (!file_exists($reportFile)) {
    die("File not found\n");
}

$handle = fopen($reportFile, 'r');
$header = fgetcsv($handle);

$out = "Details of SOME Mismatch Rows:\n";
$count = 0;

while ($row = fgetcsv($handle)) {
    if (count($row) < 8) continue;
    $status = trim($row[4]);
    if ($status === 'MISMATCH') {
        $count++;
        $out .= "User_Id: {$row[0]} | EmpCode: '{$row[1]}' | Loc: '{$row[2]}' | Status: $status | Reason: {$row[5]} | OracleName: '{$row[6]}' | OracleLoc: '{$row[7]}'\n";
        if ($count >= 10) break;
    }
}
fclose($handle);

file_put_contents(__DIR__ . '/logs/mismatch_details.txt', $out);
echo "Done! check mismatch_details.txt\n";
?>
