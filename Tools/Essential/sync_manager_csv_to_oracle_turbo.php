<?php
// sync_manager_csv_to_oracle_turbo.php
// Purpose: FAST sync of Manager's CSV (ALL.csv) to Oracle.
// Optimizations:
// 1. Loads CURRENT YEAR's attendance log into memory to skip DB checks.
// 2. Uses prepared insert only for truly missing records.

require_once __DIR__ . '/../../config.php'; 

// Usage: php sync_manager_csv_to_oracle_turbo.php "path/to/ALL.csv"

// 0. Configuration
ini_set('memory_limit', '1024M'); // Allow 1GB RAM for the cache

$csvFile = isset($argv[1]) ? $argv[1] : '';

if (empty($csvFile)) {
    die("Usage: php sync_manager_csv_to_oracle_turbo.php \"path/to/ALL.csv\"\n");
}

if (!file_exists($csvFile)) {
    die("Error: File not found: $csvFile\n");
}

echo "========== SYNC MANAGER TURBO ==========\n";
echo "File: $csvFile\n";
echo "Mode: High Speed (In-Memory Check)\n";

// 1. Connect to Oracle
$conn = getOracleConnection();
if (!$conn) die("❌ Connect Failed.\n");

// 1.5 Count Lines for Progress Bar
echo "Counting total lines in CSV for progress bar...\n";
$totalLines = 0;
$fp = fopen($csvFile, 'r');
if ($fp) {
    while (!feof($fp)) {
        $chunk = fread($fp, 1024*1024); // Read 1MB chunks
        $totalLines += substr_count($chunk, "\n");
    }
    fclose($fp);
}
echo "✅ Total Rows: " . number_format($totalLines) . "\n";
if ($totalLines == 0) $totalLines = 1; // Prevent div by zero

// 2. Build Name -> UserID Map
echo "Building Name -> UserID Map...\n";
$nameMap = []; // 'NAME' -> 'USER_ID'
$sqlMap = "SELECT DISTINCT NAME, USER_ID FROM ATTENDANCE_LOG WHERE NAME IS NOT NULL";
$stmtMap = oci_parse($conn, $sqlMap);
oci_execute($stmtMap);
while ($row = oci_fetch_assoc($stmtMap)) {
    $name = strtoupper(trim($row['NAME']));
    $uid = $row['USER_ID'];
    $nameMap[$name] = $uid; 
}
oci_free_statement($stmtMap);
echo "✅ User Map: " . count($nameMap) . " entries.\n";

// 3. Load EXISTING Attendance into Memory (Cache) 
echo "Loading Existing Attendance (2025+) into Memory...\n";
$existingLog = []; // 'USER_ID|YYYY-MM-DD HH:MM:SS' => true

// Use TO_CHAR to format specifically so we match PHP format exactly
$sqlLoad = "SELECT USER_ID, TO_CHAR(CHECK_TIME, 'YYYY-MM-DD HH24:MI:SS') as CTIME FROM ATTENDANCE_LOG WHERE CHECK_TIME >= TO_DATE('2025-01-01', 'YYYY-MM-DD')";
$stmtLoad = oci_parse($conn, $sqlLoad);
oci_execute($stmtLoad);

$countLoaded = 0;
while ($row = oci_fetch_assoc($stmtLoad)) {
    // Key: 123|2026-02-19 13:00:00
    $key = $row['USER_ID'] . '|' . $row['CTIME'];
    $existingLog[$key] = true;
    $countLoaded++;
    if ($countLoaded % 50000 == 0) echo ".";
}
oci_free_statement($stmtLoad);
echo "\n✅ Pre-Loaded " . number_format($countLoaded) . " existing records into RAM.\n";

// 4. Prepare Insert Statement ONCE
$sqlInsert = "INSERT INTO ATTENDANCE_LOG (USER_ID, CHECK_TIME, DEVICE_NO, DEVICE_NAME, NAME, SYNC_TIME, ATT_DATE, ATT_TIME) 
              VALUES (:b_uid, TO_DATE(:b_ctime, 'YYYY-MM-DD HH24:MI:SS'), :b_dno, :b_dev, :b_name, SYSDATE, TO_DATE(:b_adate, 'YYYY-MM-DD'), :b_atime)";
$stmtInsert = oci_parse($conn, $sqlInsert);

// Bind variables (by reference)
$b_uid = '';
$b_ctime = '';
$b_dev = '';
$b_name = '';
$b_adate = '';
$b_atime = '';

// Specify length 100 for dates/names to be safe (default -1 uses current length which is 0)
oci_bind_by_name($stmtInsert, ":b_uid", $b_uid, 50);
oci_bind_by_name($stmtInsert, ":b_ctime", $b_ctime, 30);
oci_bind_by_name($stmtInsert, ":b_dno", $b_dno, 50);
oci_bind_by_name($stmtInsert, ":b_dev", $b_dev, 50);
oci_bind_by_name($stmtInsert, ":b_name", $b_name, 100);
oci_bind_by_name($stmtInsert, ":b_adate", $b_adate, 30);
oci_bind_by_name($stmtInsert, ":b_atime", $b_atime, 30);

// 5. Stream CSV
$handle = fopen($csvFile, "r");
$header = fgetcsv($handle); // Skip Header

$stats = ['processed' => 0, 'inserted' => 0, 'exists' => 0, 'unknown' => 0, 'invalid_date' => 0, 'errors' => 0];

echo "Processing CSV...\n";
$startTime = microtime(true);

// Date formats to try
$formatCandidates = [
    'm/d/Y h:i:s A', // US 4-digit Year + AM/PM
    'm/d/y H:i',     // US 2-digit Year + 24hr ('02/06/26 18:13')
    'm/d/Y H:i',     // US 4-digit Year + 24hr
    'Y-m-d H:i:s',   // ISO
    'd/m/Y H:i',     // UK/Global
];

while (($data = fgetcsv($handle)) !== false) {
    if (empty($data)) continue;
    
    $stats['processed']++;

    // Update Progress Bar every 2000 rows
    if ($stats['processed'] % 2000 == 0) {
        $pct = round(($stats['processed'] / $totalLines) * 100, 1);
        $elapsed = microtime(true) - $startTime;
        $rate = ($elapsed > 0) ? round($stats['processed'] / $elapsed) : 0;
        
        // Bar: [██████----]
        $barLen = 20;
        $filled = round(($pct / 100) * $barLen);
        $bar = str_repeat("█", $filled) . str_repeat("-", $barLen - $filled);
        
        // Print on same line (\r)
        echo "\r[$bar] $pct% | Rows: " . number_format($stats['processed']) . " | Ins: " . number_format($stats['inserted']) . " | Skip: " . number_format($stats['exists']) . " | Rate: " . number_format($rate) . "/s   ";
    }

    // Adjust indices based on typical Manager CSV
    // 0=ID(Ignore), 1=Name, 2=Date, 3=Time, 4=Device
    $rawName = isset($data[1]) ? trim($data[1]) : '';
    $rawDate = isset($data[2]) ? trim($data[2]) : '';
    $rawTime = isset($data[3]) ? trim($data[3]) : '';
    $rawDev  = isset($data[4]) ? trim($data[4]) : 'MANUAL_IMPORT';

    if (empty($rawName) || empty($rawDate)) continue;

    $cleanName = strtoupper($rawName);
    
    // User Lookup
    if (!isset($nameMap[$cleanName])) {
        $stats['unknown']++;
        continue;
    }
    $userId = $nameMap[$cleanName];

    // Date Parse logic
    $dtObj = false;

    // Check if $rawDate already includes Time (has ':')
    if (strpos($rawDate, ':') !== false) {
        $dateTimeStr = $rawDate; // Use as is
    } else {
        // Fallback: If Date and Time are separate columns
        // Clean just in case
        $dPart = explode(' ', $rawDate)[0]; 
        $tPart = explode(' ', $rawTime)[0]; 
        $dateTimeStr = "$dPart $tPart";
    }

    foreach ($formatCandidates as $fmt) {
        $d = DateTime::createFromFormat($fmt, $dateTimeStr);
        if ($d && $d->format($fmt) == $dateTimeStr) {
            $dtObj = $d;
            break; 
        }
         if ($d) $dtObj = $d;
    }
    
    // Fallback: strtotime (handles "1/21/2026 12:07")
    if (!$dtObj) {
        $ts = strtotime($dateTimeStr);
        if ($ts) $dtObj = new DateTime("@$ts");
    }

    if (!$dtObj) {
        $stats['invalid_date']++;
        continue;
    }
    
    if ((int)$dtObj->format('Y') < 2000) {
        $y = (int)$dtObj->format('Y');
        $dtObj->setDate($y + 2000, $dtObj->format('m'), $dtObj->format('d')); 
    }

    $strCheckTime = $dtObj->format('Y-m-d H:i:s');
    
    // TURBO CHECK
    $key = $userId . '|' . $strCheckTime;
    if (isset($existingLog[$key])) {
        $stats['exists']++;
        continue; // SKIP DB QUERY
    }

    // Insert
    $b_uid   = $userId;
    $b_ctime = $strCheckTime;
    
    // Attempt to map Device No correctly depending on layout
    // If $data[3] is numerical, it's likely Device No
    $b_dno = (is_numeric($rawTime) && strlen($rawTime) < 10) ? $rawTime : '0';
    $b_dev   = $rawDev;
    $b_name  = $cleanName;
    $b_adate = $dtObj->format('Y-m-d');
    $b_atime = $dtObj->format('h:i A'); // 12-hour format with AM/PM

    if (@oci_execute($stmtInsert)) {
        $stats['inserted']++;
        $existingLog[$key] = true;
    } else {
        // Log Error (limit to 10 lines to avoid spam)
        if ($stats['errors'] < 10) {
            $e = oci_error($stmtInsert);
            echo "\nError: " . $e['message'] . " (UID: $userId, Time: $strCheckTime)\n";
        }
        $stats['errors']++;
    }
}

fclose($handle);
echo "\n\rRows: " . number_format($stats['processed']) . " | Ins: " . number_format($stats['inserted']) . " | Skip: " . number_format($stats['exists']) . " | Errs: " . number_format($stats['errors']) . "\n";
echo "========== DONE ==========\n";
echo "Processed: " . number_format($stats['processed']) . "\n";
echo "Inserted:  " . number_format($stats['inserted']) . " (New Records)\n";
echo "Exists:    " . number_format($stats['exists']) . " (Skipped in RAM)\n";
echo "Errors:    " . number_format($stats['errors']) . " (Likely duplicates outside RAM range)\n";
echo "Unknown:   " . number_format($stats['unknown']) . "\n";
echo "Bad Date:  " . number_format($stats['invalid_date']) . "\n";

oci_close($conn);
