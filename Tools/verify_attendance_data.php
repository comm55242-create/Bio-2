<?php
/**
 * Verify Attendance Data: CSV vs Oracle Database
 * 
 * Usage: php verify_attendance_data.php <csv_file>
 * 
 * Logic:
 * 1. Read CSV to determine Date Range and expected record counts.
 * 2. Query Oracle for all records in that Date Range.
 * 3. Compare counts for each unique record (User+Time+Device).
 * 4. Report discrepancies (Missing records or count mismatches).
 */

error_reporting(E_ALL & ~E_DEPRECATED);
ini_set('display_errors', 0); // Suppress output to console
ini_set('log_errors', 1); // But log them if needed
ini_set('memory_limit', '1024M');

require __DIR__ . '/../config.php';

if (php_sapi_name() === 'cli' && $argc < 2) {
    die("Usage: php verify_attendance_data.php <path_to_csv>\n");
}

$csvFile = $argv[1];
if (!file_exists($csvFile)) {
    die("Error: File not found: $csvFile\n");
}

echo "Analyzing CSV: $csvFile\n";
echo "----------------------------------------\n";

$rows = [];
$minDate = null;
$maxDate = null;

if (($handle = @fopen($csvFile, 'r')) !== false) {
    $header = @fgetcsv($handle); // Assuming standard export header
    // Header usually: USER_ID, NAME, CHECK_TIME, DEVICE_NO, DEVICE_NAME
    
    // Auto-detect columns similarly to import script
    $uidIdx = 0; $nameIdx = 1; $timeIdx = 2; $devIdx = 3; $devNameIdx = 4;
    
    while (($data = @fgetcsv($handle)) !== false) {
        if (count($data) < 3) continue; // Skip empty/invalid
        
        $uid = trim($data[$uidIdx]);
        $checkTimeStr = trim($data[$timeIdx]);
        $device = trim($data[$devIdx]);
        
        if (empty($uid) || empty($checkTimeStr)) continue;
        
        // Convert time to standard Y-m-d H:i:s for comparison
        $ts = strtotime($checkTimeStr);
        if (!$ts) continue;
        
        $cTime = date('Y-m-d H:i:s', $ts);
        
        // Update Range
        if ($minDate === null || $ts < $minDate) $minDate = $ts;
        if ($maxDate === null || $ts > $maxDate) $maxDate = $ts;
        
        $key = "$uid|$cTime|$device";
        
        if (!isset($rows[$key])) {
            $rows[$key] = 0;
        }
        $rows[$key]++;
    }
    fclose($handle);
}

if (empty($rows)) {
    die("No valid data found in CSV.\n");
}

$startStr = date('Y-m-d H:i:s', $minDate);
$endStr = date('Y-m-d H:i:s', $maxDate);

echo "Date Range: $startStr to $endStr\n";
echo "Unique Record Combinations in CSV: " . count($rows) . "\n";
echo "Total Rows in CSV: " . array_sum($rows) . "\n";
echo "----------------------------------------\n";

echo "Connecting to Oracle (" . ORACLE_HOST . ")...\n";
$conn = oci_connect(ORACLE_USERNAME, ORACLE_PASSWORD, ORACLE_CONNECTION_STRING);
if (!$conn) die("Connection failed: " . oci_error()['message'] . "\n");

// Fetch DB Records for this range
// Note: We deliberately fetch ALL records in this time range.
// Logic: If the DB has MORE records (from other uploads), that's fine, but we care if it matches OUR CSV.
// Actually, to be distinct verification, checking exact matches is best.

echo "Querying Database...\n";

// Use TO_DATE for Oracle range query
$sql = "SELECT USER_ID, TO_CHAR(CHECK_TIME, 'YYYY-MM-DD HH24:MI:SS') as CTIME, DEVICE_NO 
        FROM " . ORACLE_TABLE . " 
        WHERE CHECK_TIME BETWEEN TO_DATE(:sdate, 'YYYY-MM-DD HH24:MI:SS') 
                             AND TO_DATE(:edate, 'YYYY-MM-DD HH24:MI:SS')";

$stmt = oci_parse($conn, $sql);
oci_bind_by_name($stmt, ':sdate', $startStr);
oci_bind_by_name($stmt, ':edate', $endStr);

if (!oci_execute($stmt)) {
    die("Query failed: " . oci_error($stmt)['message'] . "\n");
}

$dbCounts = [];
$totalDbRows = 0;

while ($row = oci_fetch_assoc($stmt)) {
    $uid = trim($row['USER_ID']);
    $cTime = $row['CTIME'];
    $device = trim($row['DEVICE_NO']);
    
    $key = "$uid|$cTime|$device";
    
    if (!isset($dbCounts[$key])) {
        $dbCounts[$key] = 0;
    }
    $dbCounts[$key]++;
    $totalDbRows++;
}

oci_close($conn);

echo "Database returned $totalDbRows records in this date range.\n";
echo "----------------------------------------\n";
echo "COMPARISON RESULTS:\n";

$matchCount = 0;
$mismatchCount = 0;
$missingCount = 0;

foreach ($rows as $key => $csvCount) {
    if (!isset($dbCounts[$key])) {
        // Missing completely
        echo "[MISSING] Record not found in DB: $key (Expected $csvCount)\n";
        $missingCount += $csvCount;
    } else {
        $dbCount = $dbCounts[$key];
        if ($dbCount == $csvCount) {
            $matchCount += $csvCount;
        } elseif ($dbCount > $csvCount) {
            // DB has MORE? Might be okay if other duplicate files were uploaded.
            // But if user expects exact match..
             echo "[INFO] DB has MORE copies: $key (CSV: $csvCount, DB: $dbCount)\n";
             $matchCount += $csvCount; // We found the ones we looked for
        } else {
            // DB has FEWER
            echo "[MISMATCH] DB has FEWER copies: $key (CSV: $csvCount, DB: $dbCount)\n";
            $mismatchCount += ($csvCount - $dbCount);
            $matchCount += $dbCount;
        }
    }
}

echo "----------------------------------------\n";
echo "Summary:\n";
echo "Matched Records: $matchCount\n";
echo "Missing Records: $missingCount\n";
echo "Mismatch (Count diff): $mismatchCount\n";

if ($missingCount == 0 && $mismatchCount == 0) {
    echo "\n[SUCCESS] The database contains all data from the CSV!\n";
} else {
    echo "\n[WARNING] Discrepancies found.\n";
}

?>
