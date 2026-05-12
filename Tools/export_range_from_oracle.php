<?php
/**
 * Export Attendance Range from Oracle
 * 
 * Purpose: Fetch historical attendance data directly from the Oracle Database 
 *          to ensure "Cumulative Reports" are accurate and include data 
 *          from devices that might be offline today.
 * 
 * Usage: php export_range_from_oracle.php [START_DATE] [END_DATE]
 * Example: php export_range_from_oracle.php 2026-01-21 2026-02-06
 */

require_once __DIR__ . '/../config.php';
ini_set('memory_limit', '1G');

// 1. Parse Dates
$startDate = isset($argv[1]) ? $argv[1] : date('Y-m-01'); // Default: 1st of current month
$endDate = isset($argv[2]) ? $argv[2] : date('Y-m-d');     // Default: Today

// Validate Dates
if (!strtotime($startDate) || !strtotime($endDate)) {
    die("❌ Error: Invalid date format. Use YYYY-MM-DD.\n");
}

echo "============================================\n";
echo " ORACLE RANGE EXпорт\n";
echo " Range: $startDate to $endDate\n";
echo "============================================\n\n";

// 2. Connect to Oracle
echo "1. Connecting to Oracle... ";
$conn = getOracleConnection();
if (!$conn) die("Failed.\n");
echo "OK.\n";

// 3. Query Data
echo "2. Fetching records... ";

// Note: checking strictly within range. 
// Using TO_DATE to handle time components (00:00:00 to 23:59:59 effectively)
// We add +1 day to EndDate and use < to include the full end date.
$sql = "
    SELECT 
        USER_ID, 
        NAME, 
        TO_CHAR(CHECK_TIME, 'YYYY-MM-DD HH24:MI:SS') as CTIME, 
        DEVICE_NO, 
        DEVICE_NAME 
    FROM ATTENDANCE_LOG 
    WHERE CHECK_TIME >= TO_DATE(:StartDate, 'YYYY-MM-DD') 
      AND CHECK_TIME < TO_DATE(:EndDate, 'YYYY-MM-DD') + 1
    ORDER BY CHECK_TIME ASC
";

$stmt = oci_parse($conn, $sql);
oci_bind_by_name($stmt, ":StartDate", $startDate);
oci_bind_by_name($stmt, ":EndDate", $endDate);

if (!oci_execute($stmt)) {
    $e = oci_error($stmt);
    die("❌ Query Failed: " . $e['message'] . "\n");
}

// 4. Write to CSV
$filename = "ATTENDANCE_RANGE_{$startDate}_to_{$endDate}.csv";
$filepath = EXPORT_DIR . DIRECTORY_SEPARATOR . $filename;
// Fallback if EXPORT_DIR not accessible
if (!is_dir(EXPORT_DIR)) $filepath = __DIR__ . DIRECTORY_SEPARATOR . $filename;

$fp = fopen($filepath, 'w');
if (!$fp) die("❌ Error: Could not open $filepath for writing.\n");

// Header (Matches Manager's Format Preferance)
fputcsv($fp, ['User ID', 'Name', 'Date/Time', 'Device No', 'Device Name']);

$count = 0;
while ($row = oci_fetch_assoc($stmt)) {
    fputcsv($fp, [
        $row['USER_ID'],
        $row['NAME'],
        $row['CTIME'], // Already formatted by TO_CHAR
        $row['DEVICE_NO'],
        $row['DEVICE_NAME']
    ]);
    $count++;
    
    if ($count % 10000 == 0) echo ".";
}

fclose($fp);
oci_free_statement($stmt);
oci_close($conn);

echo "\n\n✅ Export Complete.\n";
echo "   Total Records: " . number_format($count) . "\n";
echo "   File: $filepath\n";
?>
