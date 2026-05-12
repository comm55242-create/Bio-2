<?php
require_once __DIR__ . '/../config.php';
$oracle = getOracleConnection();

$sql = "SELECT COUNT(*) AS CNT FROM ATTENDANCE_DATA";
$stmt = oci_parse($oracle, $sql);
oci_execute($stmt);
$row = oci_fetch_assoc($stmt);

echo "Final verification - ATTENDANCE_DATA count: " . ($row['CNT'] ?? 0) . "\n";
oci_free_statement($stmt);
oci_close($oracle);
?>
