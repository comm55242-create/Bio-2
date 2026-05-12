<?php
/**
 * clean_last_3_months.php
 * 
 * Clears attendance data for the last 3 months from Server 20 Oracle.
 * This is to resolve data corruption and duplicate issues.
 */

require_once __DIR__ . '/../config.php';
ini_set('memory_limit', '2G');
set_time_limit(0);

echo "============================================\n";
echo " CLEANUP: ATTENDANCE_DATA (Last 3 Months)\n";
echo " Oracle Server: 192.168.0.20\n";
echo "============================================\n\n";

$conn = getOracleConnection();
if (!$conn) {
    die("ERROR: Failed to connect to Oracle.\n");
}

// Targeted period: Dec 2025 onwards (3 months)
$targetDate = '2025-12-01';

// --- STEP 1: COUNT BEFORE ---
echo "1. Checking current record count for period >= $targetDate...\n";
$sqlCount = "SELECT COUNT(*) as CNT FROM " . ORACLE_TABLE . " WHERE CHECKTIME >= TO_DATE('$targetDate', 'YYYY-MM-DD')";
$stmtCount = oci_parse($conn, $sqlCount);
oci_execute($stmtCount);
$rowCount = oci_fetch_assoc($stmtCount);
$totalBefore = (int)$rowCount['CNT'];
echo "   Found " . number_format($totalBefore) . " records to delete.\n";

if ($totalBefore === 0) {
    echo "\n[!] No records found for this period. Nothing to clean.\n";
    oci_close($conn);
    exit(0);
}

// --- STEP 2: DELETE ---
echo "2. Deleting records from Oracle... ";
$sqlDelete = "DELETE FROM " . ORACLE_TABLE . " WHERE CHECKTIME >= TO_DATE('$targetDate', 'YYYY-MM-DD')";
$stmtDelete = oci_parse($conn, $sqlDelete);

if (oci_execute($stmtDelete)) {
    oci_commit($conn);
    echo "OK.\n";
    echo "   Successfully removed " . number_format($totalBefore) . " records.\n";
} else {
    $e = oci_error($stmtDelete);
    echo "FAILED: " . $e['message'] . "\n";
    oci_rollback($conn);
    oci_close($conn);
    exit(1);
}

// --- STEP 3: VERIFY ---
echo "3. Verifying final count... ";
oci_execute($stmtCount);
$rowCount = oci_fetch_assoc($stmtCount);
$totalAfter = (int)$rowCount['CNT'];
if ($totalAfter === 0) {
    echo "OK (Count is 0).\n";
} else {
    echo "WARNING (Still " . number_format($totalAfter) . " records found).\n";
}

oci_close($conn);
echo "\n✅ Cleanup finished. Database is ready for repull.\n";
?>
