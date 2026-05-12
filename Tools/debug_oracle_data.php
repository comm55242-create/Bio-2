<?php
require_once __DIR__ . '/../config.php';

$oraConn = getOracleConnection();
if (!$oraConn) die("Failed to connect to Oracle.\n");

$sql = "
    SELECT * FROM (
        SELECT BADGENUMBER, NAME, TO_CHAR(CHECKTIME, 'YYYY-MM-DD HH24:MI:SS') as T, MACHINENUMBER, MACHINEALIAS
        FROM ATTENDANCE_DATA
        ORDER BY SYNC_TIME DESC
    ) WHERE ROWNUM <= 20
";
$stmt = oci_parse($oraConn, $sql);
oci_execute($stmt);

echo "Latest Records in Oracle:\n";
while ($row = oci_fetch_assoc($stmt)) {
    print_r($row);
}
