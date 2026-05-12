<?php
/**
 * Sync Manager CSV to Oracle (Backfill Tool)
 * 
 * Purpose:
 * Reads a Manager's CSV (Name, Date, Time, Device) and inserts missing records into Oracle.
 * 
 * Key Logic:
 * 1. Ignores Manager's ID (which is often Badge No).
 * 2. Maps Manager's NAME -> Oracle USER_ID.
 * 3. Checks if (USER_ID + CHECK_TIME) exists.
 * 4. If missing, INSERT.
 */

require_once __DIR__ . '/config.php';
// require_once __DIR__ . '/utils_oracle.php'; // REMOVED (Not needed, config.php provides DB access)

// Increase memory/time for large CSVs
ini_set('memory_limit', '1G');
set_time_limit(0);

if ($argc < 2) {
    die("Usage: php sync_manager_csv_to_oracle.php <path_to_manager_csv>\n");
}

$csvFile = $argv[1];
if (!file_exists($csvFile)) {
    die("❌ Error: File not found: $csvFile\n");
}

echo "========== SYNC MANAGER CSV TO ORACLE ==========\n";
echo "File: $csvFile\n";

// 1. Connect to Oracle
$conn = getOracleConnection();
if (!$conn) die("❌ Connect Failed.\n");

// 2. Build Name -> UserID Map
echo "Building Name -> UserID Map from Oracle history...\n";
$nameMap = []; // 'NAME' -> 'USER_ID'
$sqlMap = "SELECT DISTINCT NAME, USER_ID FROM ATTENDANCE_LOG WHERE NAME IS NOT NULL";
$stmtMap = oci_parse($conn, $sqlMap);
oci_execute($stmtMap);
while ($row = oci_fetch_assoc($stmtMap)) {
    $name = strtoupper(trim($row['NAME']));
    $uid = $row['USER_ID'];
    // Prefer the latest mapping if duplicates (simple overwrite)
    $nameMap[$name] = $uid; 
}
echo "✅ Loaded " . count($nameMap) . " user mappings.\n";

// 3. Prepare Statements
// (Statements are now prepared inside the loop for better resource management with oci_free_statement)

// 4. Scan CSV
$handle = fopen($csvFile, "r");
$header = fgetcsv($handle); // Skip Header

$stats = ['processed' => 0, 'inserted' => 0, 'skipped_exists' => 0, 'skipped_unknown' => 0];

echo "Scanning CSV and Syncing...\n";

while (($data = fgetcsv($handle)) !== false) {
    $stats['processed']++;
    
    // CSV Format: ID, Name, Date, Time, Device, Status (Example from previous logs)
    // Adjust indices based on typical Manager CSV
    // Usually: 0=ID, 1=Name, 2=Date, 3=Time, 4=Device
    
    $rawName = isset($data[1]) ? trim($data[1]) : '';
    $rawDate = isset($data[2]) ? trim($data[2]) : '';
    $rawTime = isset($data[3]) ? trim($data[3]) : '';
    $rawDev  = isset($data[4]) ? trim($data[4]) : 'MANUAL_IMPORT';

    if (empty($rawName) || empty($rawDate)) continue;

    // Normalization
    $cleanName = strtoupper($rawName);
    
    // User Lookup
    if (!isset($nameMap[$cleanName])) {
        $stats['skipped_unknown']++;
        // Optional: Log unknown names
        // echo "Unknown User: $cleanName\n";
        continue;
    }
    $userId = $nameMap[$cleanName];

    // Date/Time Parsing
    // Try multiple formats
    $formats = [
        'm/d/Y h:i:s A', // US 4-digit Year + AM/PM
        'm/d/y H:i',     // US 2-digit Year + 24hr (Appears to be checking '02/06/26 18:13')
        'm/d/Y H:i',     // US 4-digit Year + 24hr
        'Y-m-d H:i:s',   // ISO
        'd/m/Y H:i',     // UK/Global
    ];
    
    $dtObj = false;
    
    // Fix: Dynamically determine if Date & Time are merged into rawDate
    if (strpos($rawDate, ':') !== false) {
        $dateTimeStr = $rawDate; // Time is already inside
    } else {
        $rawDate = explode(' ', trim($rawDate))[0]; 
        $rawTime = explode(' ', trim($rawTime))[0]; 
        $dateTimeStr = "$rawDate $rawTime";
    }
    
    foreach ($formats as $fmt) {
        $d = DateTime::createFromFormat($fmt, $dateTimeStr);
        if ($d && $d->format($fmt) == $dateTimeStr) {
            $dtObj = $d;
            break;
        }
        // Loose check
        if ($d) $dtObj = $d; 
    }
    
    if (!$dtObj) {
        // Last resort: strtotime
        $ts = strtotime($dateTimeStr);
        if ($ts) $dtObj = new DateTime("@$ts");
    }

    if (!$dtObj) {
        // Silent fail or minimal log to avoid spam
        // echo "❌ Invalid Date: $rawDate $rawTime\n";
        continue;
    }
    // Fix Year if 2-digit (check if < 2000)
    if ($dtObj->format('Y') < 2000) {
        // Add 2000? No, DateTime handles 'y' correctly (2026).
        // Check if it parsed as year 0026?
        // If year is 0026, add 2000.
        // But 'y' should default to 20xx.
    }

    $checkTime = $dtObj->format('Y-m-d H:i:s');
    $attDate = $dtObj->format('Y-m-d');
    $attTime = $dtObj->format('h:i A'); // 12-hour format with AM/PM

    // Check if exists
    // Fix ORA-24374: define before fetch? No, just use fetch_all or count.
    // Better: Select count(*)
    $sqlCheck = "SELECT COUNT(*) AS CNT FROM ATTENDANCE_LOG WHERE USER_ID = :b_uid AND CHECK_TIME = TO_DATE(:b_ctime, 'YYYY-MM-DD HH24:MI:SS')";
    $stmtCheck = oci_parse($conn, $sqlCheck);
    
    oci_bind_by_name($stmtCheck, ":b_uid", $userId);
    oci_bind_by_name($stmtCheck, ":b_ctime", $checkTime);
    
    oci_execute($stmtCheck);
    $rowCheck = oci_fetch_assoc($stmtCheck);
    
    if ($rowCheck && $rowCheck['CNT'] > 0) {
        $stats['skipped_exists']++;
        oci_free_statement($stmtCheck);
    } else {
        oci_free_statement($stmtCheck);
        
        // INSERT
        // Fix ORA-01745: Rename binds
        $sqlInsert = "INSERT INTO ATTENDANCE_LOG (USER_ID, CHECK_TIME, DEVICE_NAME, NAME, SYNC_TIME, ATT_DATE, ATT_TIME) 
                      VALUES (:b_uid_ins, TO_DATE(:b_ctime_ins, 'YYYY-MM-DD HH24:MI:SS'), :b_dev, :b_name, SYSDATE, TO_DATE(:b_adate, 'YYYY-MM-DD'), :b_atime)";
        $stmtInsert = oci_parse($conn, $sqlInsert);
        
        oci_bind_by_name($stmtInsert, ":b_uid_ins", $userId);
        oci_bind_by_name($stmtInsert, ":b_ctime_ins", $checkTime);
        oci_bind_by_name($stmtInsert, ":b_dev", $rawDev);
        oci_bind_by_name($stmtInsert, ":b_name", $cleanName); // Use Name from CSV
        oci_bind_by_name($stmtInsert, ":b_adate", $attDate);
        oci_bind_by_name($stmtInsert, ":b_atime", $attTime);
        
        $res = @oci_execute($stmtInsert);
        if ($res) {
            $stats['inserted']++;
            if ($stats['inserted'] % 100 == 0) echo ".";
        } else {
            $e = oci_error($stmtInsert);
            // echo "!"; // Insert Failed
        }
        oci_free_statement($stmtInsert);
    }
}

fclose($handle);
oci_commit($conn);
oci_close($conn);

echo "\n========== DONE ==========\n";
echo "Processed: " . number_format($stats['processed']) . "\n";
echo "Inserted:  " . number_format($stats['inserted']) . " (New Records)\n";
echo "Skipped:   " . number_format($stats['skipped_exists']) . " (Already Existed)\n";
echo "Unknown:   " . number_format($stats['skipped_unknown']) . " (Name not in DB)\n";
?>
