<?php
/**
 * Nightly ZKTime Server -> Oracle Sync
 * 
 * Designed to run as a scheduled task at 11 PM daily
 * Syncs today's attendance data from ZKTime server to Oracle
 * 
 * ⚠️ ZKTime Server (192.168.0.23) is READ-ONLY - no modifications!
 */

ini_set('memory_limit', '2G');
set_time_limit(0);
error_reporting(E_ALL & ~E_DEPRECATED);

// Log file for scheduled runs
$logFile = __DIR__ . '/logs/nightly_sync_' . date('Y-m-d') . '.log';

function logMsg($msg) {
    global $logFile;
    $timestamp = date('Y-m-d H:i:s');
    $line = "[$timestamp] $msg\n";
    file_put_contents($logFile, $line, FILE_APPEND);
    echo $line;
}

logMsg("=== Nightly ZKTime -> Oracle Sync ===");
logMsg("ZKTime Server: READ-ONLY (no modifications)");

require_once __DIR__ . '/../config.php';

// Sync window: Last 7 days (to catch any missed records)
$startDate = date('Y-m-d', strtotime('-7 days'));
$endDate = date('Y-m-d', strtotime('+1 day'));
logMsg("Date range: $startDate to $endDate");

// =====================================================
// 1. Connect to ZKTime Server (READ-ONLY)
// =====================================================
$zktimeServer = "192.168.0.23";
$zktimeDb = "att2000SQL23";
$uid = "sa";
$pwd = "sa";

try {
    $connStr = "odbc:Driver={ODBC Driver 17 for SQL Server};Server=$zktimeServer;Database=$zktimeDb;UID=$uid;PWD=$pwd;";
    $zktime = new PDO($connStr);
    $zktime->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    logMsg("Connected to ZKTime Server (READ-ONLY)");
} catch (Exception $e) {
    logMsg("ERROR: ZKTime connection failed: " . $e->getMessage());
    exit(1);
}

// =====================================================
// 2. Connect to Oracle
// =====================================================
$oracle = getOracleConnection();
if (!$oracle) {
    logMsg("ERROR: Failed to connect to Oracle");
    exit(1);
}
logMsg("Connected to Oracle");

// =====================================================
// 3. Load Helper Data
// =====================================================
$localDb = getSqlServerConnection();
$userNames = [];
$stmt = $localDb->query("SELECT USERID, Name FROM USERINFO WHERE Name IS NOT NULL");
while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    $userNames[$row['USERID']] = $row['Name'];
}
logMsg("Loaded " . count($userNames) . " user names");

$machineAliases = [];
// Load both ID and MachineNumber as keys. Priority: MachineNumber first, then ID.
// We'll load them into separate maps to handle them with priority in the loop.
$idToAlias = [];
$numToAlias = [];
$stmt = $localDb->query("SELECT ID, MachineNumber, MachineAlias FROM Machines WHERE MachineAlias IS NOT NULL");
while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    $idToAlias[$row['ID']] = $row['MachineAlias'];
    if ($row['MachineNumber'] !== null) {
        $numToAlias[$row['MachineNumber']] = $row['MachineAlias'];
    }
}
logMsg("Loaded " . count($idToAlias) . " machine IDs and " . count($numToAlias) . " machine numbers");

// =====================================================
// 4. Load Existing Checksums for this period
// =====================================================
logMsg("Loading existing checksums from Oracle...");
$existingChecksums = [];
$sql = "SELECT CHECKSUM FROM " . ORACLE_TABLE . " WHERE CHECK_TIME >= TO_DATE('$startDate', 'YYYY-MM-DD')";
$stmt = oci_parse($oracle, $sql);
oci_execute($stmt);
while ($row = oci_fetch_assoc($stmt)) {
    $existingChecksums[$row['CHECKSUM']] = true;
}
logMsg("Found " . number_format(count($existingChecksums)) . " existing records for this period");

// =====================================================
// 5. Get Count from ZKTime for this period
// =====================================================
$sql = "SELECT COUNT(*) as cnt FROM CHECKINOUT 
        WHERE CHECKTIME >= '$startDate' AND CHECKTIME < '$endDate'";
$stmt = $zktime->query($sql);
$totalRecords = $stmt->fetch()['cnt'];
logMsg("Records in ZKTime for this period: " . number_format($totalRecords));

// =====================================================
// 6. Sync Data
// =====================================================
logMsg("Starting sync...");

$inserted = 0;
$skipped = 0;
$errors = 0;
$total = 0;
$commitBatch = 1000;

$sql = "SELECT USERID, CHECKTIME, SENSORID FROM CHECKINOUT 
        WHERE CHECKTIME >= '$startDate' AND CHECKTIME < '$endDate'
        ORDER BY CHECKTIME DESC";
$stmt = $zktime->query($sql);

while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    $total++;
    
    $userId = $row['USERID'];
    $checkTime = $row['CHECKTIME'];
    $sensorId = $row['SENSORID'];
    
    $checksum = md5($userId . '|' . $checkTime . '|' . $sensorId);
    
    if (isset($existingChecksums[$checksum])) {
        $skipped++;
        continue;
    }
    
    $name = isset($userNames[$userId]) ? $userNames[$userId] : '';
    
    // Prioritised mapping: Check MachineNumber first, then ID
    $deviceName = '';
    if (isset($numToAlias[$sensorId])) {
        $deviceName = $numToAlias[$sensorId];
    } elseif (isset($idToAlias[$sensorId])) {
        $deviceName = $idToAlias[$sensorId];
    }
    
    try {
        $dt = new DateTime($checkTime);
        $oracleDate = $dt->format('Y-m-d H:i:s');
    } catch (Exception $e) {
        $errors++;
        continue;
    }
    
    try {
        $insertSql = "INSERT INTO " . ORACLE_TABLE . " 
            (USER_ID, NAME, CHECK_TIME, DEVICE_NO, DEVICE_NAME, SYNC_TIME, CHECKSUM) 
            VALUES (:user_id, :name, TO_TIMESTAMP(:check_time, 'YYYY-MM-DD HH24:MI:SS'), :device_no, :device_name, SYSDATE, :checksum)";
        $stmtInsert = oci_parse($oracle, $insertSql);
        
        oci_bind_by_name($stmtInsert, ':user_id', $userId);
        oci_bind_by_name($stmtInsert, ':name', $name);
        oci_bind_by_name($stmtInsert, ':check_time', $oracleDate);
        oci_bind_by_name($stmtInsert, ':device_no', $sensorId);
        oci_bind_by_name($stmtInsert, ':device_name', $deviceName);
        oci_bind_by_name($stmtInsert, ':checksum', $checksum);
        
        if (oci_execute($stmtInsert, OCI_NO_AUTO_COMMIT)) {
            $inserted++;
            $existingChecksums[$checksum] = true;
        } else {
            $errors++;
        }
        oci_free_statement($stmtInsert);
    } catch (Exception $e) {
        $errors++;
    }
    
    if ($inserted > 0 && $inserted % $commitBatch == 0) {
        oci_commit($oracle);
    }
}

oci_commit($oracle);
oci_close($oracle);

logMsg("=== Sync Complete ===");
logMsg("Processed: " . number_format($total));
logMsg("Inserted: " . number_format($inserted));
logMsg("Skipped: " . number_format($skipped));
logMsg("Errors: " . number_format($errors));
logMsg("ZKTime Server was READ-ONLY - no modifications made.");
?>
