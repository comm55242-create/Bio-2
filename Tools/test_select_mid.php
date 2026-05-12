<?php
error_reporting(0);
require_once __DIR__ . '/../config.php';
$csvFile = __DIR__ . '/missing_users.csv';

$handle = fopen($csvFile, "r");
fgetcsv($handle, 0, ",", '"', "\\");
$row = null;
for ($i=0; $i<1000; $i++) {
    $row = fgetcsv($handle, 0, ",", '"', "\\");
}
fclose($handle);

$conn = getOracleConnection();
$empId = trim($row[0]);
$timestamp = trim($row[2]);
$source = trim($row[3]);

$time = strtotime($timestamp);
echo "Testing $empId on " . date('Y-m-d H:i:s', $time) . " from $source\n";

$sql = "SELECT COUNT(*) as CNT FROM ATTENDANCE_LOG 
        WHERE USER_ID = :empId 
          AND CHECK_TIME = TO_DATE(:chkTime, 'YYYY-MM-DD HH24:MI:SS')";

$stmt = oci_parse($conn, $sql);
$chkTime = date('Y-m-d H:i:s', $time);
oci_bind_by_name($stmt, ":empId", $empId, 50);
oci_bind_by_name($stmt, ":chkTime", $chkTime, 50);

oci_execute($stmt);
$res = oci_fetch_assoc($stmt);
print_r($res);

echo "\nChecking all records for user $empId on " . date('Y-m-d', $time) . "...\n";
$sql2 = "SELECT TO_CHAR(CHECK_TIME, 'YYYY-MM-DD HH24:MI:SS') as CTIME FROM ATTENDANCE_LOG 
         WHERE USER_ID = :empId 
           AND TRUNC(CHECK_TIME) = TO_DATE(:chkTime, 'YYYY-MM-DD')";
$stmt2 = oci_parse($conn, $sql2);
$chkDay = date('Y-m-d', $time);
oci_bind_by_name($stmt2, ":empId", $empId, 50);
oci_bind_by_name($stmt2, ":chkTime", $chkDay, 50);
oci_execute($stmt2);
while ($r = oci_fetch_assoc($stmt2)) {
    echo "Found time: " . $r['CTIME'] . "\n";
}
?>
