<?php
require_once __DIR__ . '/config.php';
$conn = getOracleConnection();
$sql = "SELECT USER_ID, TO_CHAR(CHECK_TIME, 'YYYY-MM-DD HH24:MI:SS') as CTIME FROM ATTENDANCE_LOG WHERE ROWNUM <= 10";
$stmt = oci_parse($conn, $sql);
$r = oci_execute($stmt);
if (!$r) {
    $e = oci_error($stmt);
    die("OCI Execute Error: " . $e['message']);
}
echo "DATABASE SAMPLE:\n";
while ($row = oci_fetch_assoc($stmt)) {
    echo "USER_ID: [" . $row['USER_ID'] . "] | TIME: [" . $row['CTIME'] . "]\n";
}
?>
