<?php
/**
 * Export Manager Reports from ZKTime Server (192.168.0.23)
 * Database: att2000SQL23 - CHECKINOUT table
 * 
 * READ-ONLY - Only SELECT queries, no modifications
 */

echo "=== Manager Reports from ZKTime Server (READ-ONLY) ===\n";
echo "Start time: " . date('Y-m-d H:i:s') . "\n\n";

// ZKTime Server connection
$server = "192.168.0.23";
$database = "att2000SQL23";
$uid = "sa";
$pwd = "sa";

try {
    $connStr = "odbc:Driver={ODBC Driver 17 for SQL Server};Server=$server;Database=$database;UID=$uid;PWD=$pwd;";
    $conn = new PDO($connStr);
    $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $conn->setAttribute(PDO::ATTR_TIMEOUT, 300);  // 5 minute timeout
    echo "Connected to $server/$database\n";
} catch (Exception $e) {
    die("Connection failed: " . $e->getMessage() . "\n");
}

// Load machine aliases (MachineNumber -> Alias) from local database
require_once __DIR__ . '/../config.php';
$localDb = getSqlServerConnection();
$machineAliases = [];
$stmt = $localDb->query("SELECT MachineNumber, MachineAlias FROM Machines WHERE MachineNumber IS NOT NULL");
while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    $machineAliases[$row['MachineNumber']] = $row['MachineAlias'];
}
echo "Loaded " . count($machineAliases) . " machine aliases from local DB\n";

// Load user names from local database
$userNames = [];
$stmt = $localDb->query("SELECT USERID, Name FROM USERINFO WHERE Name IS NOT NULL");
while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    $userNames[$row['USERID']] = $row['Name'];
}
echo "Loaded " . count($userNames) . " user names from local DB\n";

$outputDir = "C:\\Users\\USER\\Desktop\\Attendance\\Manager_Reports";
if (!is_dir($outputDir)) {
    mkdir($outputDir, 0777, true);
}

// Export function (READ-ONLY)
function exportDate($conn, $date, $outputFile, $machineAliases, $userNames) {
    echo "\nExporting $date...\n";
    
    // READ-ONLY query - direct query since ODBC prepared statements can be problematic
    $sql = "SELECT USERID, CHECKTIME, SENSORID FROM CHECKINOUT 
            WHERE CHECKTIME >= '$date' AND CHECKTIME < DATEADD(day, 1, '$date')
            ORDER BY CHECKTIME DESC";
    
    $stmt = $conn->query($sql);
    
    $fp = fopen($outputFile, 'w');
    fputcsv($fp, ['USER ID', 'Name', 'Date/Time', 'Device No.', 'Device Name'], ',', '"', "");
    
    $count = 0;
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $userId = $row['USERID'];
        $sensorId = $row['SENSORID'];
        
        // Get name
        $name = isset($userNames[$userId]) ? $userNames[$userId] : '';
        
        // Get device alias
        $deviceAlias = isset($machineAliases[$sensorId]) ? $machineAliases[$sensorId] : '';
        
        // Format date/time
        $dt = new DateTime($row['CHECKTIME']);
        $formattedTime = $dt->format('m/d/y H:i');
        
        fputcsv($fp, [
            $userId,
            $name,
            $formattedTime,
            $sensorId,
            $deviceAlias
        ], ',', '"', "");
        $count++;
    }
    
    fclose($fp);
    echo "  Exported $count records\n";
    return $count;
}

// Export January 7th and 10th
$timestamp = date('His');

$jan7File = $outputDir . "\\attendance_2026-01-07_zktime_$timestamp.csv";
$jan7Count = exportDate($conn, '2026-01-07', $jan7File, $machineAliases, $userNames);

$jan10File = $outputDir . "\\attendance_2026-01-10_zktime_$timestamp.csv";
$jan10Count = exportDate($conn, '2026-01-10', $jan10File, $machineAliases, $userNames);

echo "\n=== Export Complete ===\n";
echo "Source: $server/$database.CHECKINOUT\n";
echo "Output: $outputDir\n";
echo "  Jan 7: $jan7Count records\n";
echo "  Jan 10: $jan10Count records\n";
echo "End time: " . date('Y-m-d H:i:s') . "\n";
?>
