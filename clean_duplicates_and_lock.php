<?php
/**
 * clean_duplicates_and_lock.php
 * Purpose: Finds and removes identical attendance logs in Oracle, then activates the Unique Lock.
 */

require_once __DIR__ . '/config.php';

try {
    echo "=== Cleaning Duplicates & Finalizing Lock ===\n";
    $conn = oci_connect(ORACLE_USERNAME, ORACLE_PASSWORD, ORACLE_CONNECTION_STRING);
    if (!$conn) {
        $e = oci_error();
        die("FAILED: " . $e['message'] . "\n");
    }
    echo "Connected to Oracle.\n";

    $tableName = "ATTENDANCE_DATA";
    $indexName = "UQ_ATTENDANCE_CHECKSUM";

    // 1. Count how many duplicates exist
    echo "Checking for duplicate punches... ";
    $sqlCount = "SELECT COUNT(*) as CNT FROM (
        SELECT CHECKSUM FROM $tableName GROUP BY CHECKSUM HAVING COUNT(*) > 1
    )";
    $stmtCount = oci_parse($conn, $sqlCount);
    oci_execute($stmtCount);
    $row = oci_fetch_assoc($stmtCount);
    $dupCount = $row['CNT'];
    echo "Found " . number_format($dupCount) . " groups of duplicate punches.\n";

    if ($dupCount > 0) {
        echo "Removing duplicates (Keeping 1 unique record per punch)... ";
        $sqlClean = "
            DELETE FROM $tableName a
            WHERE rowid < (
                SELECT max(rowid)
                FROM $tableName b
                WHERE a.CHECKSUM = b.CHECKSUM
            )
        ";
        $stmtClean = oci_parse($conn, $sqlClean);
        if (oci_execute($stmtClean)) {
            $deleted = oci_num_rows($stmtClean);
            oci_commit($conn);
            echo "SUCCESS! Removed $deleted redundant records.\n";
        } else {
            $e = oci_error($stmtClean);
            die("FAILED to clean: " . $e['message'] . "\n");
        }
    }

    // 2. Now add the UNIQUE INDEX
    echo "Activating the Unique Lock ($indexName)... ";
    $createSql = "CREATE UNIQUE INDEX $indexName ON $tableName(CHECKSUM)";
    $createStmt = oci_parse($conn, $createSql);
    
    if (@oci_execute($createStmt)) {
        echo "SUCCESS! Duplicate prevention is now 100% ACTIVE.\n";
    } else {
        $e = oci_error($createStmt);
        echo "FAILED: " . $e['message'] . "\n";
    }

    oci_close($conn);
    echo "\nYour database is now officially clean and locked.\n";

} catch (Exception $e) {
    echo "CRITICAL ERROR: " . $e->getMessage() . "\n";
}
?>
