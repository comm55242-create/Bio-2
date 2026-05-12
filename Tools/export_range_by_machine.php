<?php
/**
 * Export Attendance Range from Oracle (Separated Files for ALL Machines)
 * 
 * Usage: 
 *   php export_range_by_machine.php [StartDate] [EndDate]
 *   Default: Current month to date.
 */

require_once __DIR__ . '/../config.php';
ini_set('memory_limit', '1G');

// 1. Parse Arguments (Identical to export_range_with_badges_v2.php)
$startDate = isset($argv[1]) ? $argv[1] : date('Y-m-01');
$endDate = isset($argv[2]) ? $argv[2] : date('Y-m-d');

if (!strtotime($startDate) || !strtotime($endDate)) {
    die("❌ Error: Invalid date format. Use YYYY-MM-DD.\n");
}

echo "============================================\n";
echo " ORACLE MACHINE EXPORT (ALL SEPARATED) \n";
echo " Range: $startDate to $endDate\n";
echo "============================================\n\n";

// --- STEP 1: CONNECT TO ORACLE ---
echo "1. Connecting to Oracle... ";
$conn = getOracleConnection();
if (!$conn) die("Failed.\n");
echo "OK.\n";

// --- STEP 2: FETCH ALL DATA ---
echo "2. Fetching records... \n";

$sql = "
    SELECT 
        BADGENUMBER as USER_ID, 
        NAME, 
        TO_CHAR(CHECKTIME, 'YYYY-MM-DD HH24:MI:SS') as CTIME, 
        MACHINENUMBER as DEVICE_NO, 
        MACHINEALIAS as DEVICE_NAME 
    FROM ATTENDANCE_DATA 
    WHERE CHECKTIME >= TO_DATE(:StartDate, 'YYYY-MM-DD') 
      AND CHECKTIME < TO_DATE(:EndDate, 'YYYY-MM-DD') + 1
    ORDER BY CHECKTIME ASC
";

$stmtOracle = oci_parse($conn, $sql);
oci_bind_by_name($stmtOracle, ":StartDate", $startDate);
oci_bind_by_name($stmtOracle, ":EndDate", $endDate);

if (!@oci_execute($stmtOracle)) {
    $e = oci_error($stmtOracle);
    die("❌ Error in Query: " . ($e['message'] ?? 'Unknown Error') . "\n");
}

// --- STEP 3: PREPARE FOLDERS & HANDLES ---
$machinesDir = EXPORT_ATT_DIR . DIRECTORY_SEPARATOR . 'MACHINES';
if (!is_dir($machinesDir)) {
    mkdir($machinesDir, 0777, true);
}

echo "   Saving files to: $machinesDir\n";

$handles = [];
$count = 0;
$countsPerMachine = [];

while ($row = oci_fetch_assoc($stmtOracle)) {
    $devName = strtoupper(trim($row['DEVICE_NAME'] ?: 'Unknown'));
    
    // Create handle dynamically for any machine alias that surfaces
    if (!isset($handles[$devName])) {
        $fSafe = preg_replace('/[^a-zA-Z0-9_\-]/', '_', $devName);
        $fpath = $machinesDir . DIRECTORY_SEPARATOR . "ATTENDANCE_{$fSafe}_{$startDate}_to_{$endDate}.csv";
        $handles[$devName] = fopen($fpath, 'w');
        // NO HEADER AS REQUESTED BY MANUAL EDITS
        $countsPerMachine[$devName] = 0;
    }
    
    if ($handles[$devName]) {
         $formattedTime = date('d/m/Y h:i A', strtotime($row['CTIME']));
         
         // Custom Semicolon Layout: NAME ; DD/MM/YYYY hh:mm AM/PM
         fwrite($handles[$devName], $row['NAME'] . ';' . $formattedTime . "\n");
         
         $countsPerMachine[$devName]++;
         $count++;
    }
    if ($count % 10000 == 0) echo ".";
}

// Close all handles
foreach ($handles as $h) {
    if ($h) fclose($h);
}

oci_free_statement($stmtOracle);
oci_close($conn);

echo "\n\n✅ Export Complete.\n";
echo "   Total Records Processed: " . number_format($count) . "\n";
echo "   Files created per machine in: $machinesDir\n";
?>
