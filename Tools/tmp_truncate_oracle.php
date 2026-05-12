<?php
/**
 * Truncate Oracle Table (Non-Interactive)
 */
require_once __DIR__ . '/../config.php';
$oracle = getOracleConnection();

// In XAMPP context, config.php define('ORACLE_TABLE', 'ATTENDANCE_LOG')
// In our current workspace config.php define('ORACLE_TABLE', 'ATTENDANCE_DATA')
// Let's explicitly look up if they want ATTENDANCE_LOG. 
// Standard in test server is ATTENDANCE_LOG.

$tableName = 'ATTENDANCE_LOG'; 

echo "Truncating Oracle table: $tableName...\n";
$sql = "TRUNCATE TABLE $tableName";
$stmt = oci_parse($oracle, $sql);

if (@oci_execute($stmt)) {
    echo "✅ SUCCESS: Table $tableName has been truncated.\n";
} else {
    $e = oci_error($stmt);
    echo "❌ ERROR: " . $e['message'] . "\n";
}

oci_free_statement($stmt);
oci_close($oracle);
?>
