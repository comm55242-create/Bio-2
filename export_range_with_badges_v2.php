<?php
/**
 * Export Attendance Range from Oracle (v2 - Local ATTENDANCE_DATA Source)
 * 
 * Logic:
 * 1. Pull RAW Attendance Logs from local Oracle table 'ATTENDANCE_DATA'.
 * 2. Data already contains mapped Badgenumbers and Names from Server 23 dump.
 * 3. Format to match Manager's specs (Uppercase, m/d/y H:i).
 */

require_once __DIR__ . '/config.php';
ini_set('memory_limit', '2G');

// 1. Parse Dates (Support CLI and Web)
$startDate = $_GET['start'] ?? (isset($argv[1]) ? $argv[1] : date('Y-m-21', strtotime('first day of last month')));
$endDate = $_GET['end'] ?? (isset($argv[2]) ? $argv[2] : date('Y-m-d', strtotime('-1 day')));

if (!strtotime($startDate) || !strtotime($endDate)) {
    if (php_sapi_name() === 'cli') {
        die("❌ Error: Invalid date format. Use YYYY-MM-DD.\n");
    } else {
        header('Content-Type: application/json');
        die(json_encode(['success' => false, 'error' => 'Invalid date format. Use YYYY-MM-DD.']));
    }
}

$exportDir = EXPORT_ATT_DIR;
if (!is_dir($exportDir)) {
    mkdir($exportDir, 0777, true);  
}
$filename = "ATTENDANCE_DATA_{$startDate} - {$endDate}.csv";
$filepath = $exportDir . DIRECTORY_SEPARATOR . $filename;

if (php_sapi_name() === 'cli') {
    echo "============================================\n";
    echo " ORACLE REPORT EXPORT V2 (STANDARDIZED)\n";
    echo " Range: $startDate to $endDate\n";
    echo " Source Table: ATTENDANCE_DATA\n";
    echo "============================================\n\n";
}

// --- STEP 1: CONNECT TO ORACLE ---
if (php_sapi_name() === 'cli') echo "1. Connecting to Oracle... ";
$conn = getOracleConnection();
if (!$conn) {
    if (php_sapi_name() === 'cli') die("Failed.\n");
    else die(json_encode(['success' => false, 'error' => 'Oracle connection failed']));
}
if (php_sapi_name() === 'cli') echo "OK.\n";

// --- STEP 2: FETCH RAW DATA FROM ATTENDANCE_DATA ---
if (php_sapi_name() === 'cli') echo "2. Querying ATTENDANCE_DATA for logs... ";
$sql = "
    SELECT 
        BADGENUMBER, 
        NAME, 
        TO_CHAR(CHECKTIME, 'YYYY-MM-DD HH24:MI:SS') as FORMATTED_DATE,
        MACHINENUMBER, 
        MACHINEALIAS
    FROM ATTENDANCE_DATA 
    WHERE CHECKTIME >= TO_DATE(:StartDate, 'YYYY-MM-DD') 
      AND CHECKTIME < TO_DATE(:EndDate, 'YYYY-MM-DD') + 1
    ORDER BY NAME ASC, CHECKTIME ASC
";

$stmtOracle = oci_parse($conn, $sql);
oci_bind_by_name($stmtOracle, ":StartDate", $startDate);
oci_bind_by_name($stmtOracle, ":EndDate", $endDate);
oci_execute($stmtOracle);
if (php_sapi_name() === 'cli') echo "OK.\n";

// --- STEP 3: WRITE CSV ---
if (php_sapi_name() === 'cli') echo "3. Writing to CSV: " . basename($filepath) . "\n";
$fp = fopen($filepath, 'w');
if (!$fp) {
    if (php_sapi_name() === 'cli') die("❌ Error: Cannot write to $filepath.\n");
    else die(json_encode(['success' => false, 'error' => 'Cannot write to file']));
}

// Literal Header to match all.csv exactly
// Format: "USER ID",Name,Date/Time,"Device No.","Device Name"
fwrite($fp, '"USER ID",Name,Date/Time,"Device No.","Device Name"' . "\r\n");

$count = 0;
while ($row = oci_fetch_assoc($stmtOracle)) {
    // 1. Get Badge and Name (Safe strings)
    $badge = strtoupper(trim($row['BADGENUMBER']));
    $name  = strtoupper(trim($row['NAME']));
    
    // 2. Format Date to match User Sample: 3/21/2026 7:59 (no leading zeros)
    // PHP format 'n/j/Y G:i'
    $dateTs = strtotime($row['FORMATTED_DATE']);
    $dateStr = date('n/j/Y G:i', $dateTs);
    
    // 3. Compose Row with precise quoting
    // Only Date/Time is quoted in the manager's data rows
    $line = sprintf(
        "%s,%s,\"%s\",%s,%s\r\n",
        $badge,
        $name,
        $dateStr,
        $row['MACHINENUMBER'],
        $row['MACHINEALIAS']
    );
    
    fwrite($fp, $line);
    
    $count++;
    if (php_sapi_name() === 'cli' && $count % 5000 == 0) echo ".";
}

fclose($fp);
oci_free_statement($stmtOracle);
oci_close($conn);

if (php_sapi_name() === 'cli') {
    echo "\n\n✅ Export Complete!\n";
    echo "   Total Records: " . number_format($count) . "\n";
    echo "   File: $filepath\n";
} else {
    header('Content-Type: application/json');
    echo json_encode([
        'success' => true,
        'records' => $count,
        'file' => $filename,
        'path' => $filepath,
        'range' => "$startDate - $endDate"
    ]);
}
?>
