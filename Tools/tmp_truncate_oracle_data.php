<?php
/**
 * Truncate Oracle Table ATTENDANCE_DATA
 */
require_once __DIR__ . '/../config.php';
$oracle = getOracleConnection();

$tableName = 'ATTENDANCE_DATA'; 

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
