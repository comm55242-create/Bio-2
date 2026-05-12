<?php
/**
 * Kill Session 98 to release locking session
 */
require_once __DIR__ . '/../config.php';
$oracle = getOracleConnection();

$sid = 98;
$serial = 14167; // From diagnostics

echo "Killing Session ID $sid, Serial $serial...\n";

$killSql = "ALTER SYSTEM KILL SESSION '$sid,$serial'";
echo "Running: $killSql...\n";
$kStmt = oci_parse($oracle, $killSql);

if (@oci_execute($kStmt)) {
     echo "✅ SUCCESS: Session $sid killed and lock released.\n";
} else {
     $e = oci_error($kStmt);
     echo "❌ FAILED to kill session: " . ($e['message'] ?? 'Unknown Error') . "\n";
}

oci_free_statement($kStmt);
oci_close($oracle);
?>
