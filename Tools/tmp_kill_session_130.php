<?php
/**
 * Kill Session 130 to release ATTENDANCE_DATA lock
 */
require_once __DIR__ . '/../config.php';
$oracle = getOracleConnection();

$sid = 130;

echo "Finding Serial number for Session ID $sid...\n";
$sql = "SELECT serial# FROM v\$session WHERE sid = :sid";
$stmt = oci_parse($oracle, $sql);
oci_bind_by_name($stmt, ':sid', $sid);
oci_execute($stmt);

$row = oci_fetch_assoc($stmt);
if ($row) {
    $serial = $row['SERIAL#'];
    echo "Found Serial#: $serial\n";
    
    $killSql = "ALTER SYSTEM KILL SESSION '$sid,$serial'";
    echo "Running: $killSql...\n";
    $kStmt = oci_parse($oracle, $killSql);
    if (@oci_execute($kStmt)) {
        echo "✅ SUCCESS: Session $sid killed and lock released.\n";
    } else {
        $e = oci_error($kStmt);
        echo "❌ FAILED to kill session: " . ($e['message'] ?? 'Unknown Error') . "\n";
    }
} else {
    echo "Session ID $sid not found in v\$session! It may have already timed out.\n";
}

oci_free_statement($stmt);
oci_close($oracle);
?>
