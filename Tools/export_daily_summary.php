<?php
/**
 * Export Daily Attendance Summary (First In / Last Out)
 * 
 * Purpose:
 * Generates a clean CSV with one row per user per day, showing
 * the First Punch (AM) and Last Punch (PM).
 * 
 * Usage:
 * php export_daily_summary.php [START_DATE] [END_DATE]
 * Example: php export_daily_summary.php 2026-01-21 2026-02-19
 */

require_once __DIR__ . '/../config.php';
ini_set('memory_limit', '1G');

// 1. Parse Dates
$startDate = isset($argv[1]) ? $argv[1] : date('Y-m-01');
$endDate = isset($argv[2]) ? $argv[2] : date('Y-m-d');

if (!strtotime($startDate) || !strtotime($endDate)) {
    die("❌ Error: Invalid date format. Use YYYY-MM-DD.\n");
}

$filename = "DAILY_SUMMARY_" . $startDate . "_to_" . $endDate . ".csv";
$filepath = "C:\\Users\\Administrator\\Desktop\\Attendance\\" . $filename;

echo "============================================\n";
echo " DAILY ATTENDANCE SUMMARY (FIRST/LAST)\n";
echo " Range: $startDate to $endDate\n";
echo " Output: $filepath\n";
echo "============================================\n\n";

// --- STEP 1: CONNECT TO ORACLE ---
echo "1. Connecting to Oracle... ";
$conn = getOracleConnection();
if (!$conn) die("Failed.\n");
echo "OK.\n";

// --- STEP 2: QUERY ORACLE (AGGREGATED) ---
echo "2. Fetching daily summary... ";
$sql = "
    SELECT 
        USER_ID, 
        MAX(NAME) as NAME, -- Use MAX to pick a name if grouped
        TO_CHAR(TRUNC(CHECK_TIME), 'YYYY-MM-DD') AS ATT_DATE,
        TO_CHAR(MIN(CHECK_TIME), 'HH24:MI:SS') AS AM_TIME,
        TO_CHAR(MAX(CHECK_TIME), 'HH24:MI:SS') AS PM_TIME
    FROM ATTENDANCE_LOG 
    WHERE CHECK_TIME >= TO_DATE(:StartDate, 'YYYY-MM-DD') 
      AND CHECK_TIME < TO_DATE(:EndDate, 'YYYY-MM-DD') + 1
    GROUP BY USER_ID, TRUNC(CHECK_TIME)
    ORDER BY ATT_DATE ASC, NAME ASC
";

$stmt = oci_parse($conn, $sql);
oci_bind_by_name($stmt, ":StartDate", $startDate);
oci_bind_by_name($stmt, ":EndDate", $endDate);
oci_execute($stmt);
echo "Query Executed.\n";

// --- STEP 3: WRITE TO CSV ---
$fp = fopen($filepath, 'w');
if (!$fp) die("❌ Error: Cannot write to $filepath. Check permissions.\n");

// Header
fputcsv($fp, ['USER_ID', 'NAME', 'DATE', 'AC_NO', 'AM_TIME', 'PM_TIME']);

$count = 0;
while ($row = oci_fetch_assoc($stmt)) {
    // Logic: If AM == PM, usually implies only 1 punch.
    // User might want to see it in both, or just AM? 
    // Standard is Min and Max. If 1 punch, Min=Max.
    
    // AC_NO? Manager's file had it. We don't have it in the group by query, 
    // but maybe USER_ID is AC_NO? 
    // We will leave AC_NO empty or same as USER_ID
    
    fputcsv($fp, [
        $row['USER_ID'],
        $row['NAME'],
        $row['ATT_DATE'],
        $row['USER_ID'], // AC_NO maps to USER_ID typically
        $row['AM_TIME'],
        $row['PM_TIME']
    ]);
    $count++;
    if ($count % 5000 == 0) echo ".";
}

fclose($fp);
oci_free_statement($stmt);
oci_close($conn);

echo "\n\n✅ Export Complete.\n";
echo "   Records: " . number_format($count) . "\n";
echo "   File: $filepath\n";
