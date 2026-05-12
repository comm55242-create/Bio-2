<?php
require_once __DIR__ . '/config.php';
$conn = getOracleConnection();
$sql = "SELECT COUNT(*) as CNT FROM ATTENDANCE_LOG";
$stmt = oci_parse($conn, $sql);
oci_execute($stmt);
$row = oci_fetch_assoc($stmt);
echo "Current DB Total Rows: " . number_format($row['CNT']) . "\n";
oci_close($conn);
?>
