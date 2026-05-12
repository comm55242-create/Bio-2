<?php
/**
 * activate_duplicate_prevention.php
 * Purpose: Adds a UNIQUE index to the CHECKSUM column in Oracle.
 * This ensures that the database physically blocks any duplicate attendance records.
 */

require_once __DIR__ . '/config.php';

try {
    echo "=== Activating Duplicate Prevention Lock ===\n";
    $conn = oci_connect(ORACLE_USERNAME, ORACLE_PASSWORD, ORACLE_CONNECTION_STRING);
    if (!$conn) {
        $e = oci_error();
        die("FAILED to connect to Oracle: " . $e['message'] . "\n");
    }
    echo "Connected to Oracle.\n\n";

    $tableName = "ATTENDANCE_DATA";
    $indexName = "UQ_ATTENDANCE_CHECKSUM";

    // 1. Check if index already exists
    $checkSql = "SELECT index_name FROM user_indexes WHERE table_name = :tname AND index_name = :iname";
    $stmt = oci_parse($conn, $checkSql);
    oci_bind_by_name($stmt, ":tname", $tableName);
    oci_bind_by_name($stmt, ":iname", $indexName);
    oci_execute($stmt);
    $existing = oci_fetch_assoc($stmt);

    if ($existing) {
        echo "INFO: The Unique Lock ($indexName) already exists on $tableName.\n";
    } else {
        echo "Creating UNIQUE INDEX $indexName on $tableName (CHECKSUM)...\n";
        echo "This will officially block all duplicate attendance records.\n";
        
        $createSql = "CREATE UNIQUE INDEX $indexName ON $tableName(CHECKSUM)";
        $createStmt = oci_parse($conn, $createSql);
        
        if (@oci_execute($createStmt)) {
            echo "SUCCESS: Duplicate prevention is now ACTIVE.\n";
        } else {
            $e = oci_error($createStmt);
            echo "ERROR: Could not create unique index. " . $e['message'] . "\n";
            echo "TIP: If you have existing duplicates, you must delete them before adding the 'Unique' lock.\n";
        }
    }

    // 2. Also ensure CHECKTIME is indexed for report speed
    $idxTime = "IDX_ATTENDANCE_TIME";
    $checkTimeSql = "SELECT index_name FROM user_indexes WHERE table_name = :tname AND index_name = :iname";
    $stmtTime = oci_parse($conn, $checkTimeSql);
    oci_bind_by_name($stmtTime, ":tname", $tableName);
    oci_bind_by_name($stmtTime, ":iname", $idxTime);
    oci_execute($stmtTime);
    
    if (!oci_fetch_assoc($stmtTime)) {
        echo "\nAdding performance index for reports (CHECKTIME)...\n";
        $createTime = "CREATE INDEX $idxTime ON $tableName(CHECKTIME)";
        $stmtCreateTime = oci_parse($conn, $createTime);
        if (@oci_execute($stmtCreateTime)) {
             echo "SUCCESS: Report performance index added.\n";
        }
    }

    oci_close($conn);
    echo "\nAll database locks and performance indexes are in sync.\n";

} catch (Exception $e) {
    echo "CRITICAL ERROR: " . $e->getMessage() . "\n";
}
?>
