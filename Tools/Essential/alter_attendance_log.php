<?php
/**
 * Migration Script: Separate Date and Time columns
 * 
 * 1. Adds ATT_DATE and ATT_TIME columns to ATTENDANCE_LOG.
 * 2. Backfills them from CHECK_TIME.
 */

require_once __DIR__ . '/../../config.php';

echo "Connecting to Oracle (" . ORACLE_HOST . ")...\n";
$conn = getOracleConnection();
if (!$conn) {
    die("Connection failed: " . print_r(oci_error(), true));
}

$tableName = 'ATTENDANCE_LOG';

// 1. ADD Columns
echo "Adding columns ATT_DATE and ATT_TIME...\n";
$alterSql = "ALTER TABLE $tableName ADD (ATT_DATE VARCHAR2(20), ATT_TIME VARCHAR2(20))";
$stmt = oci_parse($conn, $alterSql);

// Suppress error if columns already exist (ORA-01430)
if (@oci_execute($stmt)) {
    echo "✅ SUCCESS: Columns added.\n";
} else {
    $e = oci_error($stmt);
    if ($e['code'] == 1430) {
        echo "ℹ️  Columns already exist. Proceeding to backfill.\n";
    } else {
        echo "❌ ERROR adding columns: " . $e['message'] . "\n";
    }
}

// 2. BACKFILL Data
echo "Backfilling data (This may take a moment for 336k records)...\n";
$updateSql = "UPDATE $tableName 
              SET ATT_DATE = TO_CHAR(CHECK_TIME, 'YYYY-MM-DD'), 
                  ATT_TIME = TO_CHAR(CHECK_TIME, 'HH:MI AM') 
              WHERE ATT_DATE IS NULL";

$stmtUpdate = oci_parse($conn, $updateSql);
if (oci_execute($stmtUpdate)) {
    $rows = oci_num_rows($stmtUpdate);
    echo "✅ SUCCESS: Updated $rows records.\n";
} else {
    $e = oci_error($stmtUpdate);
    echo "❌ ERROR updating records: " . $e['message'] . "\n";
}

oci_close($conn);
echo "Done.\n";
?>
