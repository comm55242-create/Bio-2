<?php
require_once __DIR__ . '/../config.php';
$conn = getOracleConnection();
if (!$conn) die("Failed to connect");

// Test 1
$sql = "SELECT TO_CHAR(TO_DATE('01/21/26 09:24 AM', 'YYYY-MM-DD HH24:MI:SS'), 'YYYY-MM-DD HH24:MI:SS') as T FROM DUAL";
$stmt = oci_parse($conn, $sql);
if (oci_execute($stmt)) {
    $row = oci_fetch_assoc($stmt);
    echo "Result 1: " . $row['T'] . "\n";
} else {
    $e = oci_error($stmt);
    echo "Error 1: " . $e['message'] . "\n";
}

// Test 2 (How about if device no was glued?)
// Let's test checking what Oracle did to the row in the DB:
$sql = "SELECT USER_ID, NAME, TO_CHAR(CHECK_TIME, 'YYYY-MM-DD HH24:MI:SS') as C, DEVICE_NO, ATT_TIME FROM ATTENDANCE_LOG WHERE USER_ID='1' AND ROWNUM <= 5";
$stmt = oci_parse($conn, $sql);
if (oci_execute($stmt)) {
    while ($row = oci_fetch_assoc($stmt)) {
        echo "DB Row: " . implode(" | ", $row) . "\n";
    }
}
oci_close($conn);
?>
