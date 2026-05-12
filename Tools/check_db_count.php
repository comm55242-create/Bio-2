<?php
// check_db_count.php
require_once __DIR__ . '/../config.php';
$conn = getOracleConnection();
$stmt = oci_parse($conn, "SELECT COUNT(*) C FROM ATTENDANCE_LOG");
oci_execute($stmt);
$row = oci_fetch_assoc($stmt);
echo "Current Records: " . number_format($row['C']) . "\n";
?>
