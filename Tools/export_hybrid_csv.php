<?php
/**
 * Hybrid CSV Export from ZKTime Server (Option A)
 * 
 * Sources data directly from ZKTime Server database instead of device polling.
 * This matches the manager's data source.
 * 
 * 1. Truncates ATTENDANCE_LOG_UPDATED
 * 2. Queries ZKTime Server for attendance data
 * 3. Writes to CSV and populates ATTENDANCE_LOG_UPDATED
 */

ini_set('memory_limit', '2G');
set_time_limit(0);

require_once __DIR__ . '/../config.php';

// ZKTime Server connection details
define('ZKTIME_SERVER', '192.168.0.23');
define('ZKTIME_DATABASE', 'att2000SQL23');
define('ZKTIME_UID', 'sa');
define('ZKTIME_PWD', 'sa');

$outputDir = "C:\\Users\\USER\\Desktop\\Attendance";

// CHECK FOR IMPORT MODE AND DATE RANGE
$importCsvFile = null;
$startDate = date('Y-m-01');
$endDate = date('Y-m-d', strtotime('+1 day'));

// Parse arguments manually
for ($i = 1; $i < count($argv); $i++) {
    if ($argv[$i] === '--import-csv') {
        $importCsvFile = $argv[$i+1];
        $i++;
    } elseif (preg_match('/^\d{4}-\d{2}-\d{2}$/', $argv[$i])) {
        // Assume first date is start, second is end
        if ($startDate == date('Y-m-01') && $i==1) $startDate = $argv[$i];
        else $endDate = $argv[$i];
    }
}

echo "=== Hybrid Export from ZKTime Server ===\n";
echo "Target Table: ATTENDANCE_LOG_UPDATED\n";
echo "Date Range: $startDate to $endDate\n\n";

// Connect to ZKTime Server (ONLY if not importing)
$zktime = null;
if (!$importCsvFile) {
    echo "Connecting to ZKTime Server (" . ZKTIME_SERVER . ")...\n";
    try {
        $connStr = "odbc:Driver={ODBC Driver 17 for SQL Server};Server=" . ZKTIME_SERVER . ";Database=" . ZKTIME_DATABASE . ";UID=" . ZKTIME_UID . ";PWD=" . ZKTIME_PWD . ";";
        $zktime = new PDO($connStr);
        $zktime->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        echo "Connected to ZKTime Server.\n";
    } catch (Exception $e) {
        die("Failed to connect to ZKTime Server: " . $e->getMessage() . "\n");
    }
    
    // 2. Get Machine alias mapping from Machines table
    echo "Loading machine alias mapping...\n";
    $machineMap = [];
    try {
        $stmt = $zktime->query("SELECT MachineNumber, MachineAlias FROM Machines WHERE MachineAlias IS NOT NULL");
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $machineMap[$row['MachineNumber']] = $row['MachineAlias'];
        }
        echo "Loaded " . count($machineMap) . " machine mappings.\n";
    } catch (Exception $e) {
        echo "Warning: Could not load machine mapping: " . $e->getMessage() . "\n";
    }
}

// Connect to Oracle
$oracle = getOracleConnection();
if (!$oracle) die("Failed to connect to Oracle\n");
echo "Connected to Oracle.\n";

// 1. Truncate Updated Table
$truncateSql = "TRUNCATE TABLE ATTENDANCE_LOG_UPDATED";
$stmt = oci_parse($oracle, $truncateSql);
oci_execute($stmt);
echo "Truncated ATTENDANCE_LOG_UPDATED table.\n\n";

// Output CSV
// Output CSV
$dateStr = date('d,m,y'); 
$baseName = "Attendance Data {$dateStr}";
$outputFile = $outputDir . "\\" . $baseName . ".csv";

$fpOut = false;
$attempts = 0;
while ($fpOut === false && $attempts < 10) {
    // Suppress warning for check
    $fpOut = @fopen($outputFile, 'w');
    if ($fpOut === false) {
        $attempts++;
        $outputFile = $outputDir . "\\" . $baseName . "_v{$attempts}.csv";
    }
}

if ($fpOut === false) {
    die("Could not open output file after multiple attempts. Is it locked?");
}

echo "Output CSV: " . $outputFile . "\n";
fputcsv($fpOut, ['USER ID', 'Name', 'Date/Time', 'Machine Number', 'Device Name'], ',', '"', '\\');

// Prepare Oracle Insert Statement
$insertSql = "INSERT INTO ATTENDANCE_LOG_UPDATED (USER_ID, NAME, CHECK_TIME, DEVICE_NO, DEVICE_NAME, SYNC_TIME, CHECKSUM) 
              VALUES (:p_uid, :p_nm, TO_DATE(:p_ct, 'YYYY-MM-DD HH24:MI:SS'), :p_dno, :p_dnm, SYSDATE, :p_chk)";
$insertStmt = oci_parse($oracle, $insertSql);

// Machine mapping logic moved up or skipped in import mode

$count = 0;
$batchCount = 0;

if ($importCsvFile) {
    // --- IMPORT MODE ---
    echo "Importing from CSV: $importCsvFile\n";
    
    // Load Device Alias Mapping from Oracle DEVICES table
    echo "Loading device map from Oracle DEVICES table...\n";
    $deviceMap = [];
    $mapSql = "SELECT DEVICE_NO, DEVICE_NAME FROM DEVICES";
    $mapStmt = oci_parse($oracle, $mapSql);
    if (oci_execute($mapStmt)) {
        while ($row = oci_fetch_array($mapStmt, OCI_ASSOC)) {
            $deviceMap[$row['DEVICE_NO']] = $row['DEVICE_NAME'];
        }
    }
    echo "Loaded " . count($deviceMap) . " device mappings from Oracle.\n";
    
    if (($handle = fopen($importCsvFile, 'r')) !== FALSE) {
        // Skip header
        fgetcsv($handle, 1000, ",", "\"", "\\");
        
        while (($data = fgetcsv($handle, 1000, ",", "\"", "\\")) !== FALSE) {
            // Expected Input CSV Check: USER ID, Name, Date/Time, Machine Number, Device Name
            if (count($data) < 5) continue;
            
            $userId = $data[0];
            $name = $data[1];
            $csvDateTime = $data[2]; // m/d/y h:i A
            $sensorId = $data[3];
            
            // Override device name from Oracle DEVICES table if exists (Source of Truth)
            // Otherwise use what's in CSV
            $deviceName = isset($deviceMap[$sensorId]) ? $deviceMap[$sensorId] : $data[4];
            
            // Format for Oracle: YYYY-MM-DD HH24:MI:SS
            // Input is m/d/y h:i A (e.g. 01/13/26 03:00 PM)
            $dt = DateTime::createFromFormat('m/d/y h:i A', $csvDateTime);
            $oracleDateTime = $dt ? $dt->format('Y-m-d H:i:s') : date('Y-m-d H:i:s');
            
            // CSV output (Pass-through)
            fputcsv($fpOut, [$userId, $name, $csvDateTime, $sensorId, $deviceName], ',', '"', '\\');
            
            // Generate checksum
            $checksum = md5($userId . '|' . $oracleDateTime . '|' . $sensorId);
            
            // Insert
            oci_bind_by_name($insertStmt, ':p_uid', $userId);
            oci_bind_by_name($insertStmt, ':p_nm', $name);
            oci_bind_by_name($insertStmt, ':p_ct', $oracleDateTime);
            oci_bind_by_name($insertStmt, ':p_dno', $sensorId);
            oci_bind_by_name($insertStmt, ':p_dnm', $deviceName);
            oci_bind_by_name($insertStmt, ':p_chk', $checksum);
            oci_execute($insertStmt, OCI_DEFAULT);
            
            $count++;
            $batchCount++;
            if ($batchCount >= 5000) { oci_commit($oracle); echo "  Processed $count...\n"; $batchCount = 0; }
        }
        fclose($handle);
    } else {
        die("Could not open input CSV: $importCsvFile\n");
    }

} else {
    // --- DIRECT QUERY MODE (ODBC) ---
    // Use proper 3-way JOIN to ensure only records with valid names AND machine aliases
    echo "Querying attendance data from ZKTime Server...\n";
    $sql = "SELECT 
                u.USERID, 
                u.Name, 
                c.checktime, 
                m.MachineNumber, 
                m.MachineAlias
            FROM userinfo u, checkinout c, Machines m 
            WHERE u.USERID = c.USERID 
              AND c.SENSORID = m.MachineNumber 
              AND c.CheckTime >= ? 
              AND c.CheckTime < ?
            ORDER BY u.Name, c.checktime";
    
    $stmt = $zktime->prepare($sql);
    $stmt->execute([$startDate, $endDate]);
    
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $userId = $row['USERID'];
        $name = $row['Name'];
        $checkTime = new DateTime($row['checktime']);
        $sensorId = $row['MachineNumber'];
        $deviceName = $row['MachineAlias'];
        
        // Format for CSV: m/d/y h:i A
        $csvDateTime = $checkTime->format('m/d/y h:i A');
        // Format for Oracle: YYYY-MM-DD HH24:MI:SS
        $oracleDateTime = $checkTime->format('Y-m-d H:i:s');
        
        // CSV output
        fputcsv($fpOut, [$userId, $name, $csvDateTime, $sensorId, $deviceName], ',', '"', '\\');
        
        // Generate checksum for duplicate prevention
        $checksum = md5($userId . '|' . $oracleDateTime . '|' . $sensorId);
        
        // Oracle insert
        oci_bind_by_name($insertStmt, ':p_uid', $userId);
        oci_bind_by_name($insertStmt, ':p_nm', $name);
        oci_bind_by_name($insertStmt, ':p_ct', $oracleDateTime);
        oci_bind_by_name($insertStmt, ':p_dno', $sensorId);
        oci_bind_by_name($insertStmt, ':p_dnm', $deviceName);
        oci_bind_by_name($insertStmt, ':p_chk', $checksum);
        oci_execute($insertStmt, OCI_DEFAULT);
        
        $count++;
        $batchCount++;
        
        if ($batchCount >= 5000) {
            oci_commit($oracle);
            echo "  Processed $count records...\n";
            $batchCount = 0;
        }
    }
}

oci_commit($oracle);
fclose($fpOut);
oci_close($oracle);

echo "\n=== Complete ===\n";
echo "Total Records: " . number_format($count) . "\n";
echo "Output CSV: $outputFile\n";
echo "Updated Table: ATTENDANCE_LOG_UPDATED populated.\n";
?>
