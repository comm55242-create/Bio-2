<?php
require_once __DIR__ . '/../config.php';
$oracle = getOracleConnection();

$sql = "SELECT COUNT(*) AS CNT FROM ATTENDANCE_DATA WHERE CHECKTIME >= TO_DATE('2025-12-21', 'YYYY-MM-DD')";
$stmt = oci_parse($oracle, $sql);
oci_execute($stmt);
$row = oci_fetch_assoc($stmt);

echo "Current Rows in Oracle (Dec 21 onwards): " . number_format($row['CNT'] ?? 0) . "\n";
oci_free_statement($stmt);
oci_close($oracle);
?>
