<?php
/**
 * fix_device_ids.php
 * 
 * Corrects DEVICE_NO in ATTENDANCE_LOG based on DEVICE_NAME.
 * Uses ZKTime 'Machines' table as the source of truth.
 * 
 * Usage:
 *   php fix_device_ids.php            (Dry Run)
 *   php fix_device_ids.php --commit   (Execute)
 */
require_once __DIR__ . '/../config.php';

$isCommit = in_array('--commit', $argv);

// 1. Get Source of Truth (SQL Server)
echo "1. Fetching Device Map from SQL Server...\n";
// Manually connect since getMsSqlConn might be missing
$serverName = '192.168.0.23\\SQLEXPRESS';
$connectionInfo = ["Database"=>"att2000SQL23", "UID"=>"sa", "PWD"=>"sa"];
$msConn = sqlsrv_connect($serverName, $connectionInfo);
if (!$msConn) die("SQL Server Connection failed.\n");

$sql = "SELECT MachineAlias, MachineNumber FROM Machines WHERE MachineAlias IS NOT NULL";
$stmt = sqlsrv_query($msConn, $sql);

$deviceMap = []; // Alias => ID
while ($row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
    $alias = trim($row['MachineAlias']);
    $id    = trim($row['MachineNumber']);
    if ($alias) $deviceMap[$alias] = $id;
}
echo "Loaded " . count($deviceMap) . " devices.\n\n";

// 2. Scan Oracle for Mismatches
echo "2. Scanning Oracle for Wrong IDs...\n";
$conn = getOracleConnection();
if (!$conn) die("Oracle Connection failed.\n");

// Get all (Name, ID) pairs
$sql = "SELECT DEVICE_NAME, DEVICE_NO, COUNT(*) as CNT FROM ATTENDANCE_LOG GROUP BY DEVICE_NAME, DEVICE_NO";
$stmt = oci_parse($conn, $sql);
oci_execute($stmt);

$updates = [];

while ($row = oci_fetch_assoc($stmt)) {
    $name = trim($row['DEVICE_NAME']);
    $currentId = trim($row['DEVICE_NO']);
    $cnt = $row['CNT'];

    if (!isset($deviceMap[$name])) {
        // Unknown device name? Skip or warn?
        // echo "Warning: Device '$name' not found in ZKTime.\n";
        continue;
    }

    $correctId = $deviceMap[$name];

    if ($currentId != $correctId) {
        $updates[] = [
            'name' => $name,
            'wrong' => $currentId,
            'right' => $correctId,
            'count' => $cnt
        ];
    }
}

// 3. Plan/Execute
if (empty($updates)) {
    echo "No mismatches found. Database is clean.\n";
    exit;
}

echo "Found " . count($updates) . " mismatches to fix:\n";
foreach ($updates as $up) {
    echo " - Device '{$up['name']}': Change ID {$up['wrong']} -> {$up['right']} ({$up['count']} records)\n";
}

if ($isCommit) {
    echo "\nApplying Fixes...\n";
    foreach ($updates as $up) {
        $sql = "UPDATE ATTENDANCE_LOG SET DEVICE_NO = :rid WHERE DEVICE_NAME = :name AND DEVICE_NO = :wid";
        $s = oci_parse($conn, $sql);
        oci_bind_by_name($s, ':rid', $up['right']);
        oci_bind_by_name($s, ':name', $up['name']);
        oci_bind_by_name($s, ':wid', $up['wrong']);
        oci_execute($s, OCI_NO_AUTO_COMMIT);
    }
    oci_commit($conn);
    echo "COMMIT COMPLETE.\n";
} else {
    echo "\nDRY RUN: No changes made. Run with --commit to execute.\n";
}
?>
