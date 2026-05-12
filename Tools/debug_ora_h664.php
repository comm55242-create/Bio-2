<?php
require_once __DIR__ . '/../config.php';

$oraConn = getOracleConnection();
if (!$oraConn) die("Failed to connect to Oracle.\n");

$target = '327651'; // Badge for H664
echo "Records in Oracle for Badge $target (H664):\n";
$sql = "
    SELECT BADGENUMBER, NAME, TO_CHAR(CHECKTIME, 'YYYY-MM-DD HH24:MI:SS') as T, MACHINENUMBER, MACHINEALIAS
    FROM ATTENDANCE_DATA
    WHERE BADGENUMBER = '$target'
    ORDER BY CHECKTIME DESC
";
$stmt = oci_parse($oraConn, $sql);
oci_execute($stmt);

while ($row = oci_fetch_assoc($stmt)) {
    print_r($row);
}
