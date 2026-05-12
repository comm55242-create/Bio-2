<?php
require_once __DIR__ . '/../config.php';
$oracle = getOracleConnection();

$sql = "SELECT MIN(CHECKTIME) as MIN_DATE, MAX(CHECKTIME) as MAX_DATE, COUNT(*) as CNT FROM ATTENDANCE_DATA";
$stmt = oci_parse($oracle, $sql);
oci_execute($stmt);
$row = oci_fetch_assoc($stmt);

echo "\n--- ATTENDANCE_DATA AUDIT ---\n";
echo "Total Rows: " . number_format($row['CNT'] ?? 0) . "\n";
echo "Earliest Punch Date: " . ($row['MIN_DATE'] ?? 'N/A') . "\n";
echo "Latest Punch Date: " . ($row['MAX_DATE'] ?? 'N/A') . "\n";

oci_free_statement($stmt);
oci_close($oracle);
?>
