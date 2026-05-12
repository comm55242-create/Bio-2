<?php
require_once __DIR__ . '/../config.php';

$oraConn = getOracleConnection();
if (!$oraConn) die("Failed to connect to Oracle.\n");

$sql = "SELECT COUNT(*) as CNT FROM ATTENDANCE_DATA";
$stmt = oci_parse($oraConn, $sql);
oci_execute($stmt);
$row = oci_fetch_assoc($stmt);
echo "Total Records in Oracle: " . $row['CNT'] . "\n";

$sql = "SELECT * FROM (
    SELECT BADGENUMBER, NAME, TO_CHAR(CHECKTIME, 'YYYY-MM-DD HH24:MI:SS') as T, MACHINENUMBER, MACHINEALIAS
    FROM ATTENDANCE_DATA
    WHERE CHECKTIME >= TO_DATE('2026-03-09', 'YYYY-MM-DD')
    ORDER BY CHECKTIME DESC
) WHERE ROWNUM <= 10";
$stmt = oci_parse($oraConn, $sql);
oci_execute($stmt);

echo "\nRecords from 2026-03-09 (Yesterday):\n";
while ($row = oci_fetch_assoc($stmt)) {
    print_r($row);
}
