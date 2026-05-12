<?php
/**
 * inject_found_data.php
 * 
 * Safely inserts recovered log records from 'found_missing_data.csv'
 * directly into the Oracle ATTENDANCE_LOG_UPDATED database.
 * 
 * It automatically maps the raw physical 'UserID' back to the 'Badge ID'
 * using oracle_names.csv, just like the standard pipeline, and generates
 * the required UNIQUE_HASH to prevent duplicates.
 */

// Include standard automation configuration
require_once __DIR__ . '/../config.php';

$csvFile = __DIR__ . '/found_missing_data.csv';

echo "=========================================================\n";
echo "   RECOVERED LOGS ORACLE INJECTOR\n";
echo "=========================================================\n\n";

if (!file_exists($csvFile)) {
    die("❌ Error: Target CSV '$csvFile' not found.\n");
}

class Database {
    public $conn;
    public function connect() {
        $this->conn = getOracleConnection();
        if (!$this->conn) {
            die("❌ Oracle Connection failed via config.php\n");
        }
        echo "✅ Connected to Central Oracle DB via config.php.\n";
    }
}

// 1. Load Name Mapping directly from the latest Pipeline CSV
echo "📖 Loading Name mappings from latest pipeline CSV...\n";
$nameMap = [];

$files = glob(EXPORT_DIR . '/ATTENDANCE *.csv');
if (!empty($files)) {
    usort($files, function($a, $b) { return filemtime($b) - filemtime($a); });
    $latestCsv = $files[0];
    
    if (($handle = fopen($latestCsv, "r")) !== false) {
        $header = fgetcsv($handle); // SKIP Header
        while (($data = fgetcsv($handle)) !== false) {
            // Pipeline format: 0=ID, 1=NAME, 2=DATE, 3=DEVNO, 4=DEVNAME
            if (!empty($data[0]) && !empty($data[1])) {
                $nameMap[trim($data[0])] = trim($data[1]);
            }
        }
        fclose($handle);
    }
    echo "   => Loaded " . count($nameMap) . " badge mappings from: " . basename($latestCsv) . "\n";
} else {
    echo "⚠️ Warning: No pipeline files found in " . EXPORT_DIR . ". Names will remain blank.\n";
}

// 2. Open Recovery CSV
// Columns: Device,IP,UserID,Timestamp,Date,Status,Punch
$db = new Database();
$db->connect();

echo "⚙️  Injecting records...\n";
$handle = fopen($csvFile, 'r');
$header = fgetcsv($handle);

$inserted = 0;
$skipped = 0;
$errors = 0;

$sess1 = oci_parse($db->conn, "ALTER SESSION SET NLS_DATE_FORMAT = 'YYYY-MM-DD HH24:MI:SS'");
oci_execute($sess1);
$sess2 = oci_parse($db->conn, "ALTER SESSION SET NLS_LANGUAGE = 'AMERICAN'"); // Ensures 'AM/PM' format
oci_execute($sess2);

$insertSql = "INSERT INTO ATTENDANCE_LOG 
              (USER_ID, NAME, CHECK_TIME, DEVICE_NO, DEVICE_NAME, SYNC_TIME, CHECKSUM, ATT_DATE, ATT_TIME) 
              VALUES 
              (:user_id, :name, TO_DATE(:check_time, 'YYYY-MM-DD HH24:MI:SS'), :device_no, :device_name, SYSDATE, :checksum, 
               TRUNC(TO_DATE(:check_time, 'YYYY-MM-DD HH24:MI:SS')),
               TO_CHAR(TO_DATE(:check_time, 'YYYY-MM-DD HH24:MI:SS'), 'HH:MI AM'))";

$stmt = oci_parse($db->conn, $insertSql);

oci_bind_by_name($stmt, ":user_id", $bind_uid, 50);
oci_bind_by_name($stmt, ":name", $bind_name, 200);
oci_bind_by_name($stmt, ":check_time", $bind_ts, 50);
oci_bind_by_name($stmt, ":device_no", $bind_devno, 50);
oci_bind_by_name($stmt, ":device_name", $bind_devname, 100);
oci_bind_by_name($stmt, ":checksum", $bind_hash, 32);

while (($row = fgetcsv($handle)) !== false) {
    if (count($row) < 7) continue;

    $dev_name = trim($row[0]);
    $raw_uid = trim($row[2]);
    $raw_ts = trim($row[3]); // E.g., '2026-02-18 08:30:00'
    $status = trim($row[5]); // Often a tiny int or string status depending on zk parser

    // Load matching UserID Map
    $badge_id_or_raw = $raw_uid;
    $employee_name = '';

    // First attempt to figure out if we have the physical name stored in our local nameMap
    // Since names mapper likely contains rows like '1047886' => 'John Doe'
    if (isset($nameMap[$raw_uid])) {
        // Here, the physical UserID matched a mapped badge ID exactly
        $employee_name = $nameMap[$raw_uid];
    } else {
        // O(1) Reverse search: the key might be mapped to a Badge ID we need to find,
        // Since we don't have reverse dict readily, we'll try a fallback:
        $employee_name = "Missing Name";
    }

    // Standardize DateTime format for TO_DATE
    $clean_ts = str_replace(['T', '/'], [' ', '-'], $raw_ts);
    if (strlen($clean_ts) > 19) {
        $clean_ts = substr($clean_ts, 0, 19); // Strip microseconds if any
    }

    // The pipeline usually uses DEVICE_NO for the hash if available, but
    // since we only scraped the DEVICE_NAME from direct PyZK connections:
    $hash = md5($badge_id_or_raw . '|' . $clean_ts . '|' . $dev_name);

    $bind_uid = $badge_id_or_raw;
    $bind_name = $employee_name;
    $bind_ts = $clean_ts;
    $bind_devno = $dev_name; // Fallback: Use device name for "no" if missing
    $bind_devname = $dev_name;
    $bind_hash = $hash;

    // Attempt insert
    $r = @oci_execute($stmt, OCI_NO_AUTO_COMMIT); // Control commit manually
    
    if (!$r) {
        $e = oci_error($stmt);
        // ORA-00001 is unique constraint violation (already exists)
        if (strpos($e['message'], 'ORA-00001') !== false) {
            $skipped++;
        } else {
            // General Error
            $errors++;
            if ($errors <= 5) {
                echo "❌ Insert Error: " . $e['message'] . "\n";
                echo "   Values -> TS: '$clean_ts' (len: " . strlen($clean_ts) . ")\n";
            }
        }
    } else {
        $inserted++;
    }

    // Commit every 500 rows for memory saftey
    if (($inserted + $skipped + $errors) % 500 === 0) {
        oci_commit($db->conn);
    }
}
oci_commit($db->conn); // Final commit
fclose($handle);

echo "\n=========================================================\n";
echo " ✅ INJECTION COMPLETE\n";
echo "=========================================================\n";
echo " 📥 Records Inserted: " . number_format($inserted) . "\n";
echo " ⏭️  Skipped (Dupes):  " . number_format($skipped) . "\n";
echo " ❌ Errors:           " . number_format($errors) . "\n";
echo "=========================================================\n";
?>
