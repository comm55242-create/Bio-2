<?php
/**
 * Export attendance data for specific dates with proper time format
 * Device names looked up from Machines table in SQL Server (att2000SQL1)
 */

require_once __DIR__ . '/../config.php';

echo "=== Generating Manager Reports (Enhanced) ===\n";

// Get Oracle connection
$oracle = getOracleConnection();
if (!$oracle) {
    die("Failed to connect to Oracle\n");
}

// Get SQL Server connection for machine lookup
$sqlServer = getSqlServerConnection();
if (!$sqlServer) {
    die("Failed to connect to SQL Server\n");
}

// Load machine aliases from SQL Server Machines table (using MachineNumber as key)
echo "Loading machine names from SQL Server (att2000SQL1.Machines, keyed by MachineNumber)...\n";
$machineNames = [];
$machineNumbers = [];  // Map ID to MachineNumber
$stmt = $sqlServer->query("SELECT ID, MachineAlias, MachineNumber FROM Machines WHERE MachineAlias IS NOT NULL");
while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    // Key by ID (which matches DEVICE_NO), store both alias and MachineNumber
    $machineNames[$row['ID']] = $row['MachineAlias'];
    $machineNumbers[$row['ID']] = $row['MachineNumber'];
}
echo "  Loaded " . count($machineNames) . " machines\n";

$outputDir = "C:\\Users\\USER\\Desktop\\Attendance\\Manager_Reports";
if (!is_dir($outputDir)) {
    mkdir($outputDir, 0777, true);
}

// Export function
function exportDate($oracle, $date, $outputFile, $machineNames, $machineNumbers) {
    echo "\nExporting data for $date...\n";
    
    // Format: 07-JAN-26 for Oracle
    $dateObj = DateTime::createFromFormat('Y-m-d', $date);
    $oracleDateStart = $dateObj->format('d-M-y') . ' 00:00:00';
    $oracleDateEnd = $dateObj->format('d-M-y') . ' 23:59:59';
    
    $sql = "SELECT USER_ID, NAME, CHECK_TIME, DEVICE_NO, DEVICE_NAME 
            FROM " . ORACLE_TABLE . "
            WHERE CHECK_TIME >= TO_DATE(:start_date, 'DD-MON-YY HH24:MI:SS')
            AND CHECK_TIME <= TO_DATE(:end_date, 'DD-MON-YY HH24:MI:SS')
            ORDER BY CHECK_TIME DESC";
    
    $stmt = oci_parse($oracle, $sql);
    oci_bind_by_name($stmt, ':start_date', $oracleDateStart);
    oci_bind_by_name($stmt, ':end_date', $oracleDateEnd);
    oci_execute($stmt);
    
    $fp = fopen($outputFile, 'w');
    fputcsv($fp, ['USER ID', 'Name', 'Date', 'Time', 'Machine Number', 'Device Name'], ',', '"', "");
    
    $count = 0;
    while ($row = oci_fetch_assoc($stmt)) {
        // Parse CHECK_TIME and split into Date and Time
        $checkTime = $row['CHECK_TIME'];
        $dateTime = DateTime::createFromFormat('d-M-y h.i.s.u A', $checkTime);
        if (!$dateTime) {
            $dateTime = DateTime::createFromFormat('d-M-y H.i.s.u', $checkTime);
        }
        if (!$dateTime) {
            $dateTime = DateTime::createFromFormat('d-M-y', $checkTime);
        }
        
        $dateStr = $dateTime ? $dateTime->format('Y-m-d') : $checkTime;
        $timeStr = $dateTime ? $dateTime->format('h:i:s A') : '';
        
        // Look up machine name and number from SQL Server
        $deviceId = $row['DEVICE_NO'];
        $deviceName = isset($machineNames[$deviceId]) ? $machineNames[$deviceId] : $row['DEVICE_NAME'];
        $machineNumber = isset($machineNumbers[$deviceId]) ? $machineNumbers[$deviceId] : $deviceId;
        
        fputcsv($fp, [
            $row['USER_ID'],
            $row['NAME'],
            $dateStr,
            $timeStr,
            $machineNumber,
            $deviceName
        ], ',', '"', "");
        $count++;
    }
    
    fclose($fp);
    echo "  Exported $count records to: " . basename($outputFile) . "\n";
    
    return $count;
}

// Export January 7th, 2026
$timestamp = date('His');
$jan7File = $outputDir . "\\attendance_2026-01-07_$timestamp.csv";
$jan7Count = exportDate($oracle, '2026-01-07', $jan7File, $machineNames, $machineNumbers);

// Export January 10th, 2026
$jan10File = $outputDir . "\\attendance_2026-01-10_$timestamp.csv";
$jan10Count = exportDate($oracle, '2026-01-10', $jan10File, $machineNames, $machineNumbers);

oci_close($oracle);

echo "\n=== Reports Generated (Enhanced) ===\n";
echo "Database used for machines: SQL Server (att2000SQL1.Machines table)\n";
echo "Output folder: $outputDir\n";
echo "  - attendance_2026-01-07.csv: $jan7Count records\n";
echo "  - attendance_2026-01-10.csv: $jan10Count records\n";
echo "\nCSV columns: USER ID, Name, Date, Time, Device No., Device Name\n";
?>
