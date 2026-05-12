<?php
/**
 * CLEARS the ATTENDANCE_LOG table to allow a fresh import.
 * This resolves ID collision issues by resetting the identity sequence.
 */

require_once __DIR__ . '/../config.php';

echo "⚠️  WARNING: This will DELETE ALL DATA from ATTENDANCE_LOG on " . ORACLE_HOST . "\n";
echo "Are you sure? (Type 'YES' to continue): ";
$handle = fopen ("php://stdin","r");
$line = fgets($handle);
if(trim($line) != 'YES'){
    echo "ABORTED.\n";
    exit;
}

echo "Connecting to Oracle...\n";
$conn = getOracleConnection();
if (!$conn) {
    die("Connection failed: " . print_r(oci_error(), true));
}

$tableName = 'ATTENDANCE_LOG'; // Ensure uppercase for Oracle

echo "Truncating table $tableName...\n";
$sql = "TRUNCATE TABLE $tableName";
$stmt = oci_parse($conn, $sql);

if (@oci_execute($stmt)) {
    echo "✅ SUCCESS: Table $tableName has been truncated.\n";
    echo "You can now run the pipeline to re-import all data.\n";
} else {
    $e = oci_error($stmt);
    echo "❌ ERROR: " . $e['message'] . "\n";
}

oci_close($conn);
?>
