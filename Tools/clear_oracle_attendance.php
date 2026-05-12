<?php
/**
 * Clear ALL Oracle Attendance Data
 * 
 * Performs a TRUNCATE on the ATTENDANCE_DATA table.
 */

require_once __DIR__ . '/../config.php';

echo "=== Oracle Database Full Clear ===\n";
echo "Target Table: " . ORACLE_TABLE . "\n";

// Connect to Oracle
$conn = getOracleConnection();
if (!$conn) {
    die("❌ Connection failed.\n");
}

echo "Truncating table " . ORACLE_TABLE . "... ";
$sql = "TRUNCATE TABLE " . ORACLE_TABLE;
$stmt = oci_parse($conn, $sql);

if (@oci_execute($stmt)) {
    echo "OK.\n";
    echo "Successfully cleared all records.\n";
} else {
    $e = oci_error($stmt);
    echo "FAILED: " . $e['message'] . "\n";
    
    echo "Attempting DELETE fallback... ";
    $sql = "DELETE FROM " . ORACLE_TABLE;
    $stmt = oci_parse($conn, $sql);
    if (oci_execute($stmt)) {
        oci_commit($conn);
        echo "OK.\n";
    } else {
        $e = oci_error($stmt);
        echo "FAILED: " . $e['message'] . "\n";
    }
}

oci_close($conn);
echo "\n✅ Full Clear Complete.\n";
?>
