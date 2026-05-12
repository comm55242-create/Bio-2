<?php
/**
 * purge_attendance.php
 * Purpose: Completely empty the Oracle ATTENDANCE_DATA table to allow for a clean re-sync.
 */

require_once __DIR__ . '/config.php';

try {
    echo "Connecting to Oracle... ";
    $conn = oci_connect(ORACLE_USERNAME, ORACLE_PASSWORD, ORACLE_CONNECTION_STRING);
    if (!$conn) {
        $e = oci_error();
        die("FAILED: " . $e['message'] . "\n");
    }
    echo "OK.\n";

    echo "WARNING: This will permanently delete ALL data in the ATTENDANCE_DATA table.\n";
    echo "Proceeding with TRUNCATE... ";

    $sql = "TRUNCATE TABLE ATTENDANCE_DATA";
    $stmt = oci_parse($conn, $sql);
    
    if (oci_execute($stmt)) {
        echo "SUCCESS! The table is now empty.\n";
    } else {
        $e = oci_error($stmt);
        echo "FAILED: " . $e['message'] . "\n";
    }

    oci_close($conn);

} catch (Exception $e) {
    echo "CRITICAL ERROR: " . $e->getMessage() . "\n";
}
?>
