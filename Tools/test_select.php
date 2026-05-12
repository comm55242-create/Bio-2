<?php
require_once __DIR__ . '/../config.php';
$conn = getOracleConnection();

// Test the exact timestamp format we are trying to delete
$sql = "SELECT COUNT(*) as CNT FROM ATTENDANCE_LOG 
        WHERE USER_ID = '1047886' 
          AND CHECK_TIME = TO_DATE('2026-01-21 17:21:00', 'YYYY-MM-DD HH24:MI:SS')";

$stmt = oci_parse($conn, $sql);
oci_execute($stmt);
$row = oci_fetch_assoc($stmt);
print_r($row);

// Let's also check what timestamps ACTUALLY exist for this user on this day
$sql2 = "SELECT TO_CHAR(CHECK_TIME, 'YYYY-MM-DD HH24:MI:SS') as CTIME FROM ATTENDANCE_LOG 
         WHERE USER_ID = '1047886' 
           AND TRUNC(CHECK_TIME) = TO_DATE('2026-01-21', 'YYYY-MM-DD')";
$stmt2 = oci_parse($conn, $sql2);
oci_execute($stmt2);
while ($r = oci_fetch_assoc($stmt2)) {
    echo "Found time: " . $r['CTIME'] . "\n";
}
?>
