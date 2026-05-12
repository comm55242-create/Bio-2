<?php
/**
 * Export attendance data to CSV
 * Uses existing data from SQL Server
 */

require_once __DIR__ . '/../config.php';

echo "=== Exporting Attendance Data ===\n\n";

// Set date range - last 7 days
$fromDate = date('Y-m-d', strtotime('-7 days'));
$toDate = date('Y-m-d 23:59:59');

echo "Date range: $fromDate to $toDate\n\n";

try {
    $conn = getSqlServerConnection();
    
    // Query attendance data - same structure as payroll_backup.php
    $sql = $conn->prepare("
        SELECT u.USERID, u.Name, c.checktime, m.MachineNumber, m.MachineAlias 
        FROM userinfo u
        INNER JOIN checkinout c ON u.USERID = c.USERID
        INNER JOIN Machines m ON c.SENSORID = m.MachineNumber
        WHERE c.CheckTime >= :fromDate AND c.CheckTime <= :toDate
        ORDER BY u.Name, c.checktime
    ");
    
    $sql->execute([':fromDate' => $fromDate, ':toDate' => $toDate]);
    
    $records = [];
    while ($row = $sql->fetch(PDO::FETCH_ASSOC)) {
        $d = new DateTime($row['checktime']);
        $records[] = [
            'USER_ID' => strtoupper($row['USERID']),
            'Name' => strtoupper($row['Name']),
            'DateTime' => $d->format('m/d/y H:i'),
            'DeviceNo' => $row['MachineNumber'],
            'DeviceName' => $row['MachineAlias']
        ];
    }
    
    echo "Found " . count($records) . " records.\n\n";
    
    if (count($records) > 0) {
        // Create CSV file
        $timestamp = date('Y-m-d_H-i-s');
        $filename = "ATTENDANCE_EXPORT_$timestamp.csv";
        $filepath = EXPORT_DIR . DIRECTORY_SEPARATOR . $filename;
        
        $fp = fopen($filepath, 'wb');
        
        // Header matching payroll_backup.php format
        $header = ['USER ID', 'Name', 'Date/Time', 'Device No.', 'Device Name'];
        fputcsv($fp, $header);
        
        // Write data
        foreach ($records as $record) {
            fputcsv($fp, $record);
        }
        
        fclose($fp);
        
        echo "✓ Exported to: $filepath\n";
        echo "\nFirst 5 records:\n";
        foreach (array_slice($records, 0, 5) as $r) {
            echo "  {$r['USER_ID']} | {$r['Name']} | {$r['DateTime']} | {$r['DeviceNo']} | {$r['DeviceName']}\n";
        }
    } else {
        echo "No records found for this date range.\n";
        echo "Trying last 30 days...\n";
        
        $fromDate30 = date('Y-m-d', strtotime('-30 days'));
        $sql->execute([':fromDate' => $fromDate30, ':toDate' => $toDate]);
        $count = 0;
        while ($sql->fetch()) $count++;
        echo "Records in last 30 days: $count\n";
    }
    
} catch (Exception $e) {
    echo "Error: " . $e->getMessage() . "\n";
}
?>
