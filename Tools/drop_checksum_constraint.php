<?php
/**
 * Drops ANY Unique constraints/indexes from ATTENDANCE_LOG to allow duplicates.
 */

require_once __DIR__ . '/../config.php';

echo "Connecting to Oracle (" . ORACLE_HOST . ")...\n";
$conn = getOracleConnection();
if (!$conn) {
    die("Connection failed: " . print_r(oci_error(), true));
}

$tableName = 'ATTENDANCE_LOG'; // Ensure uppercase for Oracle

// 1. Find and Drop Unique Constraints
echo "Checking for UNIQUE constraints on $tableName...\n";
$sql = "SELECT CONSTRAINT_NAME 
        FROM USER_CONSTRAINTS 
        WHERE TABLE_NAME = :tc 
        AND CONSTRAINT_TYPE = 'U'";

$stmt = oci_parse($conn, $sql);
oci_bind_by_name($stmt, ':tc', $tableName);
oci_execute($stmt);

$constraints = [];
while ($row = oci_fetch_assoc($stmt)) {
    $constraints[] = $row['CONSTRAINT_NAME'];
}
oci_free_statement($stmt);

if (empty($constraints)) {
    echo "No UNIQUE constraints found.\n";
} else {
    foreach ($constraints as $const) {
        echo "Found UNIQUE constraint: $const. Dropping...\n";
        $dropSql = "ALTER TABLE $tableName DROP CONSTRAINT $const";
        $dropStmt = oci_parse($conn, $dropSql);
        if (@oci_execute($dropStmt)) {
            echo "SUCCESS: Dropped constraint $const.\n";
        } else {
            $e = oci_error($dropStmt);
            echo "ERROR dropping constraint $const: " . $e['message'] . "\n";
        }
    }
}

// 2. Find and Drop Unique Indexes (sometimes constraints rely on them)
echo "Checking for UNIQUE INDEXES on $tableName...\n";
$sqlIdx = "SELECT INDEX_NAME 
           FROM USER_INDEXES 
           WHERE TABLE_NAME = :tc 
           AND UNIQUENESS = 'UNIQUE'
           AND INDEX_NAME NOT IN (SELECT CONSTRAINT_NAME FROM USER_CONSTRAINTS WHERE CONSTRAINT_TYPE = 'P')"; // Exclude PK index

$stmtIdx = oci_parse($conn, $sqlIdx);
oci_bind_by_name($stmtIdx, ':tc', $tableName);
oci_execute($stmtIdx);

$indexes = [];
while ($row = oci_fetch_assoc($stmtIdx)) {
    $indexes[] = $row['INDEX_NAME'];
}
oci_free_statement($stmtIdx);

if (empty($indexes)) {
    echo "No other UNIQUE indexes found.\n";
} else {
    foreach ($indexes as $idx) {
        echo "Found UNIQUE index: $idx. Dropping...\n";
        $dropSql = "DROP INDEX $idx";
        $dropStmt = oci_parse($conn, $dropSql);
        if (@oci_execute($dropStmt)) {
            echo "SUCCESS: Dropped index $idx.\n";
        } else {
            $e = oci_error($dropStmt);
            echo "ERROR dropping index $idx: " . $e['message'] . "\n";
        }
    }
}

oci_close($conn);
echo "Done.\n";
?>
