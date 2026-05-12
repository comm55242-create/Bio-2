<?php
/**
 * Hybrid Sync Report Generator
 * 
 * Flow:
 * 1. Pull 30 days from SERVER database (192.168.0.23)
 * 2. Pull real-time from DEVICES (via Python script)
 * 3. Merge into Oracle ATTENDANCE_LOG_UPDATED
 * 4. Generate XLS Report using Device Names from Server
 */

ini_set('memory_limit', '2G');
set_time_limit(0);

require_once __DIR__ . '/config.php';

// REMOTE SERVER (Source of Truth for History + Device Names)
define('REMOTE_SERVER', '192.168.0.23');
define('REMOTE_DB', 'att2000SQL23');
define('REMOTE_USER', 'sa');
define('REMOTE_PASS', 'sa');

$outputDir = "C:\\Users\\USER\\Desktop\\Attendance";

function logHybrid($msg) {
    echo "[" . date('Y-m-d H:i:s') . "] $msg\n";
}

logHybrid("=== Hybrid Sync Report Generator ===");

// 1. Connect to Remote Server
logHybrid("Connecting to Remote Server (" . REMOTE_SERVER . ")...");
try {
    $connStr = "odbc:Driver={ODBC Driver 17 for SQL Server};Server=" . REMOTE_SERVER . ";Database=" . REMOTE_DB . ";UID=" . REMOTE_USER . ";PWD=" . REMOTE_PASS . ";";
    $remoteDb = new PDO($connStr);
    $remoteDb->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $remoteDb->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    logHybrid("Connected to Remote DB: " . REMOTE_DB);
} catch (Exception $e) {
    die("Remote Connection Failed: " . $e->getMessage() . "\n");
}

// 2. Connect to Oracle
$oracle = getOracleConnection();
if (!$oracle) die("Failed to connect to Oracle\n");
logHybrid("Connected to Oracle.");

// 3. Truncate Oracle Updated Table
$truncateSql = "TRUNCATE TABLE ATTENDANCE_LOG_UPDATED";
$stmt = oci_parse($oracle, $truncateSql);
oci_execute($stmt);
logHybrid("Truncated ATTENDANCE_LOG_UPDATED.");

// 4. Load Machine Aliases from Remote Server
logHybrid("Loading Machine Aliases from Remote Server...");
$idMap = [];
$numMap = [];
$stmt = $remoteDb->query("SELECT ID, MachineNumber, MachineAlias FROM Machines WHERE MachineAlias IS NOT NULL");
while ($row = $stmt->fetch()) {
    $idMap[$row['ID']] = $row['MachineAlias'];
    if ($row['MachineNumber'] !== null) {
        $numMap[$row['MachineNumber']] = $row['MachineAlias'];
    }
}
logHybrid("Loaded machine IDs and machine numbers.");

// 5. Fetch 30 Days of History from Remote Server
$startDate = date('Y-m-d', strtotime('-30 days'));
$endDate = date('Y-m-d', strtotime('+1 day'));
logHybrid("Fetching Server Data from $startDate to $endDate...");

// Use proper 3-way JOIN to ensure only records with valid names AND machine aliases are returned
$sql = "SELECT 
            u.USERID, 
            u.Name, 
            c.checktime, 
            COALESCE(m_num.MachineNumber, m_id.MachineNumber) as MachineNumber,
            COALESCE(m_num.MachineAlias, m_id.MachineAlias) as MachineAlias
        FROM userinfo u
        INNER JOIN checkinout c ON u.USERID = c.USERID
        -- Priority 1: match MachineNumber
        LEFT JOIN Machines m_num ON c.SENSORID = CAST(m_num.MachineNumber AS NVARCHAR(50))
        -- Priority 2: match ID
        LEFT JOIN Machines m_id ON c.SENSORID = CAST(m_id.ID AS NVARCHAR(50))
        WHERE c.CheckTime >= ? 
          AND c.CheckTime < ?
          AND (m_num.ID IS NOT NULL OR m_id.ID IS NOT NULL)
        ORDER BY u.Name, c.checktime";
$stmt = $remoteDb->prepare($sql);
$stmt->execute([$startDate, $endDate]);

// Prepare Oracle Insert
$insertSql = "INSERT INTO ATTENDANCE_LOG_UPDATED (USER_ID, NAME, CHECK_TIME, DEVICE_NO, DEVICE_NAME, SYNC_TIME, CHECKSUM) 
              VALUES (:p_uid, :p_nm, TO_DATE(:p_ct, 'YYYY-MM-DD HH24:MI:SS'), :p_dno, :p_dnm, SYSDATE, :p_chk)";
$insertStmt = oci_parse($oracle, $insertSql);

// Prepare CSV Output with locking fallback
$dateStr = date('d,m,y');
$baseName = "Attendance Data {$dateStr}";
$outputFile = $outputDir . "\\" . $baseName . ".csv";

// Try to open file, use version suffix if locked
$fpOut = @fopen($outputFile, 'w');
$attempts = 0;
while ($fpOut === false && $attempts < 10) {
    $attempts++;
    $outputFile = $outputDir . "\\" . $baseName . "_v{$attempts}.csv";
    $fpOut = @fopen($outputFile, 'w');
}
if ($fpOut === false) {
    die("ERROR: Could not open output file. Is it locked?\n");
}
logHybrid("Output File: $outputFile");
fputcsv($fpOut, ['USER ID', 'Name', 'Date/Time', 'Machine Number', 'Device Name'], ',', '"', '\\');

$count = 0;
$checksums = []; // For duplicate prevention

while ($row = $stmt->fetch()) {
    $userId = $row['USERID'];
    $name = $row['Name'];
    $checkTime = new DateTime($row['checktime']);
    $sensorId = $row['MachineNumber'];
    $deviceName = $row['MachineAlias'];
    
    $csvDateTime = $checkTime->format('m/d/y h:i A');
    $oracleDateTime = $checkTime->format('Y-m-d H:i:s');
    $checksum = md5($userId . '|' . $oracleDateTime . '|' . $sensorId);
    
    if (isset($checksums[$checksum])) continue;
    $checksums[$checksum] = true;
    
    // CSV
    fputcsv($fpOut, [$userId, $name, $csvDateTime, $sensorId, $deviceName], ',', '"', '\\');
    
    // Oracle
    oci_bind_by_name($insertStmt, ':p_uid', $userId);
    oci_bind_by_name($insertStmt, ':p_nm', $name);
    oci_bind_by_name($insertStmt, ':p_ct', $oracleDateTime);
    oci_bind_by_name($insertStmt, ':p_dno', $sensorId);
    oci_bind_by_name($insertStmt, ':p_dnm', $deviceName);
    oci_bind_by_name($insertStmt, ':p_chk', $checksum);
    oci_execute($insertStmt, OCI_DEFAULT);
    
    $count++;
    if ($count % 5000 == 0) {
        oci_commit($oracle);
        logHybrid("  Processed $count records...");
    }
}
oci_commit($oracle);
logHybrid("Server Data Complete: $count records.");

// 6. NOW Pull Real-Time Device Data
logHybrid("Pulling Real-time Device Logs (Today only)...");
$pythonExe = PYTHON_EXECUTABLE;
$syncScript = __DIR__ . DIRECTORY_SEPARATOR . 'zk_sync_fixed.py';
$cmd = "\"$pythonExe\" \"$syncScript\" --pull-logs 2>&1";
exec($cmd, $pythonOutput, $pythonReturn);
logHybrid("Device Sync returned code: $pythonReturn");

// 7. Query Local DB for Device-only data (Today)
// These are records that are on the devices but may not be on the server yet
logHybrid("Checking Local DB for Device-only records (Today)...");
$localDb = getSqlServerConnection();
$today = date('Y-m-d');
$tomorrow = date('Y-m-d', strtotime('+1 day'));
$sql = "SELECT 
            c.USERID,
            ISNULL(u.Name, '') as Name,
            c.CHECKTIME,
            c.SENSORID
        FROM CHECKINOUT c WITH (NOLOCK)
        LEFT JOIN USERINFO u ON c.USERID = u.USERID
        WHERE c.CHECKTIME >= ? AND c.CHECKTIME < ?";
$stmt = $localDb->prepare($sql);
$stmt->execute([$today, $tomorrow]);

$deviceOnlyCount = 0;
while ($row = $stmt->fetch()) {
    $userId = $row['USERID'];
    $name = $row['Name'];
    $checkTime = new DateTime($row['CHECKTIME']);
    $sensorId = $row['SENSORID'];
    
    // Prioritized mapping for device-only records
    $deviceName = "DEV{$sensorId}";
    if (isset($numMap[$sensorId])) {
        $deviceName = $numMap[$sensorId];
    } elseif (isset($idMap[$sensorId])) {
        $deviceName = $idMap[$sensorId];
    }
    
    $csvDateTime = $checkTime->format('m/d/y h:i A');
    $oracleDateTime = $checkTime->format('Y-m-d H:i:s');
    $checksum = md5($userId . '|' . $oracleDateTime . '|' . $sensorId);
    
    if (isset($checksums[$checksum])) continue; // Skip if already from server
    $checksums[$checksum] = true;
    
    // CSV
    fputcsv($fpOut, [$userId, $name, $csvDateTime, $sensorId, $deviceName], ',', '"', '\\');
    
    // Oracle
    oci_bind_by_name($insertStmt, ':p_uid', $userId);
    oci_bind_by_name($insertStmt, ':p_nm', $name);
    oci_bind_by_name($insertStmt, ':p_ct', $oracleDateTime);
    oci_bind_by_name($insertStmt, ':p_dno', $sensorId);
    oci_bind_by_name($insertStmt, ':p_dnm', $deviceName);
    oci_bind_by_name($insertStmt, ':p_chk', $checksum);
    oci_execute($insertStmt, OCI_DEFAULT);
    
    $deviceOnlyCount++;
}
oci_commit($oracle);
fclose($fpOut);
logHybrid("Device-only Records Added: $deviceOnlyCount");

// 8. Generate Multi-Sheet XLS
logHybrid("Generating Multi-Sheet XLS Report...");
$phpExe = __DIR__ . DIRECTORY_SEPARATOR . 'php_runtime' . DIRECTORY_SEPARATOR . 'php.exe';
$xmlScript = __DIR__ . DIRECTORY_SEPARATOR . 'export_multisheet_xml.php';
$cmdXml = "\"$phpExe\" \"$xmlScript\" --import-csv \"$outputFile\" 2>&1";
exec($cmdXml, $xlsOutput, $xlsReturn);
logHybrid("XLS Generation returned code: $xlsReturn");

// Done
$totalRecords = $count + $deviceOnlyCount;
logHybrid("=== Complete ===");
logHybrid("Total Records: " . number_format($totalRecords));
logHybrid("  Server (30 Days): " . number_format($count));
logHybrid("  Device (Real-time): " . number_format($deviceOnlyCount));
logHybrid("Output CSV: $outputFile");
logHybrid("Oracle Table: ATTENDANCE_LOG_UPDATED populated.");

oci_close($oracle);
?>
