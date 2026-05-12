<?php
/**
 * Export Attendance Range from Oracle (Enriched with Badge Numbers)
 * Modified: Outputs DAILY SUMMARY (First/Last Punch)
 */

require_once __DIR__ . '/../config.php';
ini_set('memory_limit', '1G');

// 1. Parse Dates
$startDate = isset($argv[1]) ? $argv[1] : date('Y-m-01');
$endDate = isset($argv[2]) ? $argv[2] : date('Y-m-d');

if (!strtotime($startDate) || !strtotime($endDate)) {
    die("❌ Error: Invalid date format. Use YYYY-MM-DD.\n");
}

/*
// Use consistent filename so other tools can find it
if (defined('EXPORT_DIR') && is_dir(EXPORT_DIR)) {
    $filepath = EXPORT_DIR . DIRECTORY_SEPARATOR . "ATTENDANCE_RANGE_BADGES_{$startDate}_to_{$endDate}.csv";
} else {
    $filepath = __DIR__ . DIRECTORY_SEPARATOR . "ATTENDANCE_RANGE_BADGES_{$startDate}_to_{$endDate}.csv";
}
*/
// Strict enforcement of test server destination path
$exportDir = "C:\\Users\\Administrator\\Desktop\\Attendance";
if (!is_dir($exportDir)) {
    if (!@mkdir($exportDir, 0777, true)) {
        die("❌ Error: Target export directory ($exportDir) does not exist and could not be created automatically.\n");
    }
}
$filename = "ATTENDANCE_RANGE_BADGES_{$startDate}_to_{$endDate}.csv";
$filepath = $exportDir . DIRECTORY_SEPARATOR . $filename;

echo "============================================\n";
echo " ORACLE DAILY SUMMARY EXPORT\n";
echo " Range: $startDate to $endDate\n";
echo " Output: $filepath\n";
echo "============================================\n\n";

// --- STEP 1: CONNECT TO ORACLE ---
echo "1. Connecting to Oracle... ";
$conn = getOracleConnection();
if (!$conn) die("Failed.\n");
echo "OK.\n";

// --- STEP 2: QUERY ORACLE (DETAILED + DEDUPLICATED) ---
echo "2. Fetching detailed attendance records (Deduplicated)... ";
// We use LAG() to enforce a strict 60-second debounce filter per user.
// This preserves single isolated punches, while grouping rapid successive punches (e.g. 12:30:03, 12:30:09) into a single valid attendance record.
$sql = "
    SELECT USER_ID, NAME, CTIME, DEVICE_NO, DEVICE_NAME
    FROM (
        SELECT 
            USER_ID, 
            NAME, 
            TO_CHAR(CHECK_TIME, 'MM/DD/YYYY HH:MI:SS AM') as CTIME, 
            DEVICE_NO, 
            DEVICE_NAME,
            CHECK_TIME,
            LAG(CHECK_TIME) OVER (PARTITION BY USER_ID ORDER BY CHECK_TIME ASC) as prev_time
        FROM ATTENDANCE_LOG 
        WHERE CHECK_TIME >= TO_DATE(:StartDate, 'YYYY-MM-DD') 
          AND CHECK_TIME < TO_DATE(:EndDate, 'YYYY-MM-DD') + 1
    )
    WHERE prev_time IS NULL 
       OR (CHECK_TIME - prev_time) * 86400 >= 60
    ORDER BY NAME ASC, CTIME ASC
";

$stmtOracle = oci_parse($conn, $sql);
oci_bind_by_name($stmtOracle, ":StartDate", $startDate);
oci_bind_by_name($stmtOracle, ":EndDate", $endDate);
oci_execute($stmtOracle);
echo "Query Executed.\n";

// --- STEP 3: WRITE TO CSV ---
$fp = fopen($filepath, 'w');
if (!$fp) die("❌ Error: Cannot write to $filepath. Check permissions.\n");

// Header (Matches User's desired output columns?)
// Manager's Format: USERID, Name, Date/Time, Device No, Device Name
fputcsv($fp, ['USERID', 'Name', 'Date/Time', 'Device No', 'Device Name']);

$count = 0;
while ($row = oci_fetch_assoc($stmtOracle)) {
    fputcsv($fp, [
        $row['USER_ID'],
        $row['NAME'],
        $row['CTIME'],
        $row['DEVICE_NO'],
        $row['DEVICE_NAME']
    ]);
    $count++;
    if ($count % 5000 == 0) echo ".";
}

fclose($fp);
oci_free_statement($stmtOracle);
oci_close($conn);

echo "\n\n✅ Export Complete.\n";
echo "   Records: " . number_format($count) . "\n";
echo "   File: $filepath\n";
