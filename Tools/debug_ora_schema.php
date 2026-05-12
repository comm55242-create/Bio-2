<?php
require_once __DIR__ . '/../config.php';

$oraConn = getOracleConnection();
if (!$oraConn) die("Failed to connect to Oracle.\n");

$sql = "SELECT column_name, data_type, data_length, data_precision, data_scale 
        FROM user_tab_columns 
        WHERE table_name = 'ATTENDANCE_DATA'";
$stmt = oci_parse($oraConn, $sql);
oci_execute($stmt);

echo "Oracle Table Structure (ATTENDANCE_DATA):\n";
while ($row = oci_fetch_assoc($stmt)) {
    print_r($row);
}
