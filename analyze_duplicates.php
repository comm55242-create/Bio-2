<?php
/**
 * analyze_duplicates.php
 * Investigates the attendance data discrepancy by checking for duplicate records in Oracle.
 */

require_once __DIR__ . '/config.php';

$conn = getOracleConnection();
if (!$conn) die("Failed to connect to Oracle.\n");

echo "=== Attendance Data Analysis ===\n";

// 1. Total Count
$stmt = oci_parse($conn, "SELECT COUNT(*) FROM ATTENDANCE_DATA");
oci_execute($stmt);
$total = oci_fetch_array($stmt)[0];
echo "Total Records in Oracle: " . number_format($total) . "\n";

// 2. Unique Checksums
$stmt = oci_parse($conn, "SELECT COUNT(DISTINCT CHECKSUM) FROM ATTENDANCE_DATA");
oci_execute($stmt);
$unique = oci_fetch_array($stmt)[0];
echo "Unique Checksums:        " . number_format($unique) . "\n";

$duplicates = $total - $unique;
echo "Duplicate Records:       " . number_format($duplicates) . " (" . round(($duplicates/$total)*100, 2) . "%)\n";

// 3. Breakdown by Source (if possible)
// Note: Some scripts use MACHINEALIAS which might indicate source by name pattern, 
// but let's check if we have multiple entries for the same Badge/Time/Machine.

echo "\nSample of duplicate groups (Top 10):\n";
$sql = "
    SELECT CHECKSUM, COUNT(*) as GRP_COUNT, MAX(BADGENUMBER) as BADGE, MAX(CHECKTIME) as CDATE
    FROM ATTENDANCE_DATA
    GROUP BY CHECKSUM
    HAVING COUNT(*) > 1
    ORDER BY GRP_COUNT DESC
    FETCH FIRST 10 ROWS ONLY
";
$stmt = oci_parse($conn, $sql);
oci_execute($stmt);
while ($row = oci_fetch_assoc($stmt)) {
    echo "Checksum: {$row['CHECKSUM']} | Count: {$row['GRP_COUNT']} | Badge: {$row['BADGE']} | Time: {$row['CDATE']}\n";
}

oci_close($conn);
?>
