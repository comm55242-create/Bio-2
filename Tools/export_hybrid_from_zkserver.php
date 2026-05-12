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
// Default to Current Month (Start of Month to Today)
$startDate = isset($argv[1]) ? $argv[1] : date('Y-m-01'); 
$endDate = isset($argv[2]) ? $argv[2] : date('Y-m-d', strtotime('+1 day')); // Include today

echo "=== Hybrid Export from ZKTime Server ===\n";
echo "Target Table: ATTENDANCE_LOG_UPDATED\n";
echo "Date Range: $startDate to $endDate\n\n";

// Connect to ZKTime Server
echo "Connecting to ZKTime Server (" . ZKTIME_SERVER . ")...\n";
try {
    $connStr = "odbc:Driver={ODBC Driver 17 for SQL Server};Server=" . ZKTIME_SERVER . ";Database=" . ZKTIME_DATABASE . ";UID=" . ZKTIME_UID . ";PWD=" . ZKTIME_PWD . ";";
    $zktime = new PDO($connStr);
    $zktime->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    echo "Connected to ZKTime Server.\n";
} catch (Exception $e) {
    die("Failed to connect to ZKTime Server: " . $e->getMessage() . "\n");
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
$dateStr = date('d,m,y'); 
$outputFile = $outputDir . "\\Attendance Data {$dateStr}.csv";
$fpOut = fopen($outputFile, 'w');
fputcsv($fpOut, ['USER ID', 'Name', 'Date/Time', 'Machine Number', 'Device Name']);

// Prepare Oracle Insert Statement
$insertSql = "INSERT INTO ATTENDANCE_LOG_UPDATED (USER_ID, NAME, CHECK_TIME, DEVICE_NO, DEVICE_NAME, SYNC_TIME, CHECKSUM) 
              VALUES (:p_uid, :p_nm, TO_DATE(:p_ct, 'YYYY-MM-DD HH24:MI:SS'), :p_dno, :p_dnm, SYSDATE, :p_chk)";
$insertStmt = oci_parse($oracle, $insertSql);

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

// 3. Query ZKTime Server for attendance data with USERINFO join for names
echo "Querying attendance data from ZKTime Server...\n";
$sql = "SELECT 
            c.USERID,
            ISNULL(u.Name, '') as Name,
            c.CHECKTIME,
            c.SENSORID
        FROM CHECKINOUT c
        LEFT JOIN USERINFO u ON c.USERID = u.USERID
        WHERE c.CHECKTIME >= ? AND c.CHECKTIME < ?
        ORDER BY c.CHECKTIME";

$stmt = $zktime->prepare($sql);
$stmt->execute([$startDate, $endDate]);

$count = 0;
$batchCount = 0;

while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    $userId = $row['USERID'];
    $name = $row['Name'];
    $checkTime = new DateTime($row['CHECKTIME']);
    $sensorId = $row['SENSORID'];
    $deviceName = isset($machineMap[$sensorId]) ? $machineMap[$sensorId] : "DEV{$sensorId}";
    
    // Format for CSV: m/d/y h:i A
    $csvDateTime = $checkTime->format('m/d/y h:i A');
    // Format for Oracle: YYYY-MM-DD HH24:MI:SS
    $oracleDateTime = $checkTime->format('Y-m-d H:i:s');
    
    // CSV output
    fputcsv($fpOut, [$userId, $name, $csvDateTime, $sensorId, $deviceName]);
    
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

oci_commit($oracle);
fclose($fpOut);
oci_close($oracle);

echo "\n=== Complete ===\n";
echo "Total Records: " . number_format($count) . "\n";
echo "Output CSV: $outputFile\n";
echo "Updated Table: ATTENDANCE_LOG_UPDATED populated.\n";
?>
