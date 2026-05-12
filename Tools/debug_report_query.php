<?php
/**
 * Debug: Why is the report empty?
 * 
 * Check:
 * 1. Oracle Connection
 * 2. Date Format
 * 3. Count Records
 */
require_once __DIR__ . '/../config.php';

$startDate = "2026-01-21";
$endDate = "2026-02-13";

echo "========================================\n";
echo " DEBUG: REPORT QUERY CHECK\n";
echo " Range: $startDate -> $endDate\n";
echo "========================================\n";

$conn = getOracleConnection();
if (!$conn) die("❌ DB Connection Failed.\n");

// Query
$sql = "SELECT COUNT(*) AS total 
        FROM ATTENDANCE_LOG 
        WHERE CHECK_TIME >= TO_DATE(:start_date, 'YYYY-MM-DD') 
          AND CHECK_TIME <= TO_DATE(:end_date, 'YYYY-MM-DD') + 1";

$stmt = oci_parse($conn, $sql);
oci_bind_by_name($stmt, ":start_date", $startDate);
oci_bind_by_name($stmt, ":end_date", $endDate);

if (!oci_execute($stmt)) {
    $e = oci_error($stmt);
    die("❌ SQL Error: " . $e['message'] . "\n");
}

$row = oci_fetch_assoc($stmt);
$count = $row['TOTAL'];

echo "Records Found in Range: " . number_format($count) . "\n";
echo "========================================\n";

if ($count == 0) {
    echo "⚠️  ZERO RECORDS FOUND!\n";
    echo "This means Oracle has NO data for these dates.\n";
    echo "Did the sync work? Check clean_up_today.php output.\n";
} else {
    echo "✅ Data Exists! The report script *should* work.\n";
}

oci_close($conn);
?>
