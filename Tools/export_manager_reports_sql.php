<?php
/**
 * Export Manager Reports from att2000SQL1.CHECKINOUT
 * 
 * This script pulls data directly from the complete CHECKINOUT table
 * which matches the manager's data source exactly.
 * 
 * Uses SENSORID = MachineNumber (not ID) for device matching.
 */

require_once __DIR__ . '/../config.php';

echo "=== Manager Reports from att2000SQL1.CHECKINOUT ===\n";
echo "Start time: " . date('Y-m-d H:i:s') . "\n\n";

$sqlServer = getSqlServerConnection();
if (!$sqlServer) {
    die("Failed to connect to SQL Server\n");
}

// Build machine lookup (ID -> MachineNumber and MachineAlias)
echo "Loading machine data...\n";
$machineAliases = [];  // MachineNumber -> Alias
$stmt = $sqlServer->query("SELECT ID, MachineAlias, MachineNumber FROM Machines WHERE MachineNumber IS NOT NULL");
while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    $machineAliases[$row['MachineNumber']] = $row['MachineAlias'];
}
echo "  Loaded " . count($machineAliases) . " machines\n";

// Build user name lookup (USERID -> Name)
echo "Loading user names...\n";
$userNames = [];
$stmt = $sqlServer->query("SELECT USERID, Name FROM USERINFO WHERE Name IS NOT NULL");
while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    $userNames[$row['USERID']] = $row['Name'];
}
echo "  Loaded " . count($userNames) . " user names\n";

$outputDir = "C:\\Users\\USER\\Desktop\\Attendance\\Manager_Reports";
if (!is_dir($outputDir)) {
    mkdir($outputDir, 0777, true);
}

// Export function
function exportDateFromCheckinout($sqlServer, $date, $outputFile, $machineAliases, $userNames) {
    echo "\nExporting data for $date from CHECKINOUT...\n";
    
    $sql = "SELECT USERID, CHECKTIME, SENSORID 
            FROM CHECKINOUT 
            WHERE CHECKTIME >= ? AND CHECKTIME < DATEADD(day, 1, ?)
            ORDER BY CHECKTIME DESC";
    
    $stmt = $sqlServer->prepare($sql);
    $stmt->execute([$date, $date]);
    
    $fp = fopen($outputFile, 'w');
    // Match manager's exact format: "USER ID",Name,Date/Time,"Device No.","Device Name"
    fputcsv($fp, ['USER ID', 'Name', 'Date/Time', 'Device No.', 'Device Name'], ',', '"', "");
    
    $count = 0;
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $userId = $row['USERID'];
        $checkTime = $row['CHECKTIME'];
        $sensorId = $row['SENSORID'];  // This IS the MachineNumber
        
        // Get user name
        $name = isset($userNames[$userId]) ? $userNames[$userId] : '';
        
        // Get device alias
        $deviceAlias = isset($machineAliases[$sensorId]) ? $machineAliases[$sensorId] : '';
        
        // Format datetime like manager's: "01/07/26 09:23"
        $dt = new DateTime($checkTime);
        $formattedTime = $dt->format('m/d/y H:i');
        
        fputcsv($fp, [
            $userId,
            $name,
            $formattedTime,
            $sensorId,  // MachineNumber (matches manager's Device No.)
            $deviceAlias
        ], ',', '"', "");
        $count++;
    }
    
    fclose($fp);
    echo "  Exported $count records to: " . basename($outputFile) . "\n";
    
    return $count;
}

// Export January 7th, 2026
$timestamp = date('His');
$jan7File = $outputDir . "\\attendance_2026-01-07_sql_$timestamp.csv";
$jan7Count = exportDateFromCheckinout($sqlServer, '2026-01-07', $jan7File, $machineAliases, $userNames);

// Export January 10th, 2026
$jan10File = $outputDir . "\\attendance_2026-01-10_sql_$timestamp.csv";
$jan10Count = exportDateFromCheckinout($sqlServer, '2026-01-10', $jan10File, $machineAliases, $userNames);

echo "\n=== Reports Generated from att2000SQL1.CHECKINOUT ===\n";
echo "Output folder: $outputDir\n";
echo "  - attendance_2026-01-07_sql_$timestamp.csv: $jan7Count records\n";
echo "  - attendance_2026-01-10_sql_$timestamp.csv: $jan10Count records\n";
echo "\nCSV columns: USER ID, Name, Date/Time, Device No. (MachineNumber), Device Name\n";
echo "End time: " . date('Y-m-d H:i:s') . "\n";
?>
