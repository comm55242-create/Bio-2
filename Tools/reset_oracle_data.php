<?php
/**
 * Reset Oracle Attendance Data
 * 
 * Clears the ATTENDANCE_DATA table for the last 3 months to prepare for a clean repull.
 */

require_once __DIR__ . '/../config.php';

echo "=== Oracle Database Reset (Last 3 Months) ===\n";
echo "Target Table: " . ORACLE_TABLE . "\n";

// Connect to Oracle
$conn = getOracleConnection();
if (!$conn) {
    die("❌ Connection failed.\n");
}

// Calculate the start date (3 months ago from the 1st of the current month, or just 100 days to be safe)
$startDate = date('Y-m-d', strtotime('-100 days'));
echo "Resetting data from: $startDate onwards...\n";

// Count records first
$countSql = "SELECT COUNT(*) AS CNT FROM " . ORACLE_TABLE . " WHERE CHECKTIME >= TO_DATE(:start_date, 'YYYY-MM-DD')";
$stmt = oci_parse($conn, $countSql);
oci_bind_by_name($stmt, ':start_date', $startDate);
oci_execute($stmt);
$row = oci_fetch_assoc($stmt);
$count = $row['CNT'];

echo "Found " . number_format($count) . " records in target period.\n";

if ($count > 0) {
    echo "Deleting records... ";
    $deleteSql = "DELETE FROM " . ORACLE_TABLE . " WHERE CHECKTIME >= TO_DATE(:start_date, 'YYYY-MM-DD')";
    $stmt = oci_parse($conn, $deleteSql);
    oci_bind_by_name($stmt, ':start_date', $startDate);
    
    if (oci_execute($stmt)) {
        oci_commit($conn);
        echo "OK.\n";
        echo "Successfully deleted " . number_format($count) . " records.\n";
    } else {
        $e = oci_error($stmt);
        echo "FAILED: " . $e['message'] . "\n";
    }
} else {
    echo "Nothing to delete.\n";
}

oci_close($conn);
echo "\n✅ Reset Complete.\n";
?>
