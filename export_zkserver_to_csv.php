<?php
/**
 * Export ZKTime Server Data to CSV (Hybrid Source)
 * 
 * Strategy: Dual-Source Fetching to ensure data integrity + real-time updates.
 * 1. Source A (Primary): Remote Server (192.168.0.23)
 *    - Provides historical truth and correct Machine Aliases (e.g. "gf" vs "cp").
 *    - Matches the Manager's report exactly.
 * 2. Source B (Secondary): Local Database
 *    - Provides real-time logs recently synced from devices via Python.
 * 
 * Merge Strategy:
 * - Load all Remote records first.
 * - Append Local records ONLY if they don't exist in Remote set (deduplicated by UserID + Time).
 */

ini_set('memory_limit', '4G');
set_time_limit(0);

require_once __DIR__ . '/config.php';

// --- CONFIGURATION ---
define('REMOTE_SERVER', '192.168.0.23\\SQLEXPRESS');
define('REMOTE_DB', 'att2000SQL23');
define('REMOTE_USER', 'sa');
define('REMOTE_PASS', 'sa');

// Parse Arguments
//Jan 27, 2026): Always pull from 21st of Previous Month up to Yesterday
// Example: If today is Jan 27, Start = Dec 21, End = Jan 27 (Fetch up to Jan 26)

// 1. Calculate Start Date (Use wide buffer to catch ALL synced data)
// Previously filtered at ingestion, now we ingest everything (-30 days) and filter at REPORTING stage.
$startDate = isset($argv[1]) ? $argv[1] : date('Y-m-d', strtotime('-30 days'));

// 2. Calculate End Date (+1 day - captures fully up to today 23:59:59)
$endDate = isset($argv[2]) ? $argv[2] : date('Y-m-d', strtotime('+1 day'));

// Output File
// Requested Format: ATT_DATA_[starting date - ending date].csv
$outputFile = EXPORT_DIR . DIRECTORY_SEPARATOR . "ATT_DATA_{$startDate} - {$endDate}.csv";

echo "=== Hybrid Export: Server + Local ===\n";
echo "Range: $startDate to $endDate\n";
echo "Target: $outputFile\n\n";

// --- STEP 1: CONNECT TO DATABASES ---

// 1. Remote (Primary) - NAME LOOKUP ONLY
echo "1. Connecting to Remote Server (" . REMOTE_SERVER . ") for User Mapping... ";
$userMap = [];          
try {
    $connStrRemote = "odbc:Driver={ODBC Driver 17 for SQL Server};Server=" . REMOTE_SERVER . ";Database=" . REMOTE_DB . ";UID=" . REMOTE_USER . ";PWD=" . REMOTE_PASS . ";";
    $remoteDb = new PDO($connStrRemote);
    $remoteDb->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $remoteDb->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    
    // Fetch Name and Badgenumber (Ignore USERID as requested)
    echo "\n   [DEBUG] Loading BADGE-ONLY Mapping Logic (Fix v3)...\n";
    $sql = "SELECT Name, Badgenumber FROM userinfo";
    $stmt = $remoteDb->query($sql);
    while($row = $stmt->fetch()) {
        $name = trim($row['Name']);
        $badge = isset($row['Badgenumber']) ? trim($row['Badgenumber']) : '';
        
        // Map ONLY by Badge Number
        if ($badge) {
            $userMap[$badge] = $name;
        }
    }
    echo "OK (Loaded " . count($userMap) . " badges from Server 23).\n";
    
} catch (Exception $e) {
    echo "\nWarning: Failed to connect for Name Lookup: " . $e->getMessage() . "\n";
    die("❌ Error: Mandatory Server 23 connection failed. Aborting to prevent wrong data.\n");
}

// --- STEP 2: PROCESS DEVICE CSV (PRIMARY SOURCE) ---

$records = [];
// This is now the ONLY source of attendance data
$deviceCsv = __DIR__ . DIRECTORY_SEPARATOR . 'exports' . DIRECTORY_SEPARATOR . 'device_attendance_' . date('Y-m-d') . '.csv';

if (file_exists($deviceCsv)) {
    echo "Fetching from Local Device CSV ($deviceCsv)... ";
    $handle = fopen($deviceCsv, 'r');
    fgetcsv($handle); // Skip header
    
    $count = 0;
    $skippedCount = 0;
    while (($row = fgetcsv($handle)) !== false) {
        // CSV: 0=Did, 1=DName, 2=Uid, 3=Time, 4=Stat, 5=Punch
        $did = trim($row[0]);
        $dname = trim($row[1]);
        $uid = trim($row[2]); // Device UserID
        $time = trim($row[3]);
        
        // 1. Check Date Range (RE-ENABLED)
        if ($time < $startDate || $time >= $endDate) {
           continue; 
        }

        // 2. Strict Mapping Logic: Device ID must exist in Server 23 Badgenumber
        if (isset($userMap[$uid])) {
            $name = $userMap[$uid];
        } else {
            // User requested no wrong data. If not found on Server 23, we skip.
            $skippedCount++;
            continue;
        }
        
        $records[] = [
            'USERID' => $uid, // Device ID (Badge)
            'Name' => $name,
            'CheckTime' => date('Y-m-d H:i:s', strtotime($time)),
            'MachineNumber' => $did,
            'MachineAlias' => $dname
        ];
        $count++;
    }
    fclose($handle);
    echo "Processed $count records. (Skipped $skippedCount records not found on Server 23).\n";
} else {
    die("❌ Error: Device CSV not found ($deviceCsv). Step 1 failed or no data.\n");
}

// --- STEP 3: SORT & EXPORT ---

echo "\nSorting dataset (" . count($records) . " records)...\n";

// Sort by Name, then Time
usort($records, function($a, $b) {
    $c1 = strcasecmp($a['Name'], $b['Name']);
    if ($c1 !== 0) return $c1;
    return strcmp($a['CheckTime'], $b['CheckTime']);
});

echo "Writing to CSV...\n";

$fp = fopen($outputFile, 'w');
if ($fp === false) {
    die("❌ Error: Could not open $outputFile for writing. Is it open in Excel?\n");
}
// Header
fputcsv($fp, ['USER ID', 'Name', 'Date/Time', 'Machine Number', 'Device Name'], ',', '"', '\\');

foreach ($records as $row) {
    fputcsv($fp, [
        $row['USERID'],
        $row['Name'],
        $row['CheckTime'],
        $row['MachineNumber'],
        $row['MachineAlias']
    ], ',', '"', '\\');
}

fclose($fp);

echo "Export Complete.\n";
echo "Total Records: " . count($records) . "\n";
echo "Exported to: $outputFile\n";
?>
