<?php
require_once __DIR__ . '/../config.php';

$oraConn = getOracleConnection();
if (!$oraConn) die("Failed to connect to Oracle.\n");

echo "--- ORACLE (SERVER 20) DATA VERIFICATION ---\n";

// 1. Total Count
$stmt = oci_parse($oraConn, "SELECT COUNT(*) as CNT FROM ATTENDANCE_DATA");
oci_execute($stmt);
$row = oci_fetch_assoc($stmt);
echo "Total Records synced so far: " . $row['CNT'] . "\n\n";

// 2. Latest Record Time
$stmt = oci_parse($oraConn, "SELECT MAX(CHECKTIME) as LATEST FROM ATTENDANCE_DATA");
oci_execute($stmt);
$row = oci_fetch_assoc($stmt);
echo "Latest CheckTime in Oracle: " . $row['LATEST'] . "\n\n";

// 3. Diverse Sample of Mappings
echo "Diverse Alias Sample (Checking MachineNumbers):\n";
echo "Format: Badge | Name | Time | MachineNo | Alias\n";
echo "--------------------------------------------------\n";

$sql = "
    SELECT * FROM (
        SELECT BADGENUMBER, NAME, TO_CHAR(CHECKTIME, 'YYYY-MM-DD HH24:MI:SS') as T, MACHINENUMBER, MACHINEALIAS
        FROM ATTENDANCE_DATA
        WHERE MACHINEALIAS IN ('GF', 'MHT', 'SPN', 'IT', 'M06', 'HOV')
        ORDER BY SYNC_TIME DESC
    ) WHERE ROWNUM <= 15
";
$stmt = oci_parse($oraConn, $sql);
oci_execute($stmt);

while ($row = oci_fetch_assoc($stmt)) {
    echo str_pad($row['BADGENUMBER'], 10) . " | " . 
         str_pad(substr($row['NAME'], 0, 15), 15) . " | " . 
         $row['T'] . " | " . 
         str_pad($row['MACHINENUMBER'], 6) . " | " . 
         $row['MACHINEALIAS'] . "\n";
}
