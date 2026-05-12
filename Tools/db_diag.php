<?php
/**
 * Advanced Oracle Diagnostics - Check for Locks & Sessions
 */
require_once __DIR__ . '/../config.php';
$conn = getOracleConnection();

echo "=== Oracle Session & Lock Diagnostic ===\n";

// Check for blocking sessions
$sql = "SELECT s.sid, s.serial#, s.status, s.program, s.last_call_et, 
               l.type, l.lmode, l.request, l.block
        FROM v\$session s
        LEFT JOIN v\$lock l ON s.sid = l.sid
        WHERE s.program LIKE '%php%' OR s.status = 'ACTIVE'
        ORDER BY s.last_call_et DESC";

$stmt = oci_parse($conn, $sql);
$r = @oci_execute($stmt);

if (!$r) {
    echo "⚠️ Cannot access V\$SESSION. Attempting simpler check...\n";
    $sql = "SELECT count(*) as CNT FROM user_objects WHERE status = 'INVALID'";
    $stmt = oci_parse($conn, $sql);
    oci_execute($stmt);
    $row = oci_fetch_assoc($stmt);
    echo "Invalid Objects: " . $row['CNT'] . "\n";
} else {
    echo "SID | Serial# | Status | Program | Seconds Active | Lock Type | Block?\n";
    echo "----|---------|--------|---------|----------------|-----------|-------\n";
    while ($row = oci_fetch_assoc($stmt)) {
        printf("%-3s | %-7s | %-6s | %-7s | %-14s | %-9s | %s\n",
            $row['SID'], $row['SERIAL#'], $row['STATUS'], 
            substr($row['PROGRAM'],0,7), $row['LAST_CALL_ET'],
            $row['TYPE'], $row['BLOCK']);
    }
}

oci_close($conn);
?>
