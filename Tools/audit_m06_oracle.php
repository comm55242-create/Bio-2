<?php
require_once __DIR__ . '/../config.php';

$oraConn = getOracleConnection();
if (!$oraConn) die("Failed to connect to Oracle.\n");

echo "--- M06 MAPPING AUDIT (ORACLE) ---\n";
$sql = "
    SELECT * FROM (
        SELECT BADGENUMBER, NAME, TO_CHAR(CHECKTIME, 'YYYY-MM-DD HH24:MI:SS') as T, MACHINENUMBER, MACHINEALIAS
        FROM ATTENDANCE_DATA
        WHERE MACHINEALIAS = 'M06'
        ORDER BY CHECKTIME DESC
    ) WHERE ROWNUM <= 10
";
$stmt = oci_parse($oraConn, $sql);
oci_execute($stmt);

$found = false;
while ($row = oci_fetch_assoc($stmt)) {
    $found = true;
    print_r($row);
}

if (!$found) {
    echo "No M06 records found yet in Oracle.\n";
}
