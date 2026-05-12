<?php
require_once __DIR__ . '/../config.php';
$conn = getOracleConnection();
if (!$conn) die("DB Connection failed");

$sql = "SELECT DEVICE_NAME, DEVICE_NO, COUNT(*) as CNT 
        FROM ATTENDANCE_LOG 
        GROUP BY DEVICE_NAME, DEVICE_NO 
        ORDER BY DEVICE_NAME, CNT DESC";

$stmt = oci_parse($conn, $sql);
if (!oci_execute($stmt)) {
    die(print_r(oci_error($stmt), true));
}

echo "DEVICE_NAME,DEVICE_NO,COUNT\n";
while ($row = oci_fetch_assoc($stmt)) {
    // Suppress notices
    $name = $row['DEVICE_NAME'] ?? 'NULL';
    $id   = $row['DEVICE_NO']   ?? 'NULL';
    $cnt  = $row['CNT'];
    echo "$name,$id,$cnt\n";
}
?>
