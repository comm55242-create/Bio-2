<?php
/**
 * Export Device Master List to CSV
 * Columns: DEVICE_NAME, IP, LOCATION
 * Source: Remote SQL Server (192.168.0.23) -> Machines Table
 */

error_reporting(E_ALL);
ini_set('display_errors', 1);

// Directory for exports
$exportDir = __DIR__ . '/exports';
if (!is_dir($exportDir)) {
    mkdir($exportDir, 0777, true);
}
$csvFile = $exportDir . '/device_master_list.csv';

// Remote Server Details
define('ZKTIME_SERVER_REMOTE', '192.168.0.23');
define('ZKTIME_DATABASE_REMOTE', 'att2000SQL23');
define('ZKTIME_UID_REMOTE', 'sa');
define('ZKTIME_PWD_REMOTE', 'sa');

echo "Connecting to ZKTime Server (" . ZKTIME_SERVER_REMOTE . ")...\n";

try {
    $connStr = "odbc:Driver={ODBC Driver 17 for SQL Server};Server=" . ZKTIME_SERVER_REMOTE . ";Database=" . ZKTIME_DATABASE_REMOTE . ";UID=" . ZKTIME_UID_REMOTE . ";PWD=" . ZKTIME_PWD_REMOTE . ";";
    $conn = new PDO($connStr);
    $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    echo "Connected successfully.\n";

    echo "Querying device data...\n";
    // We prefer MachineAlias as the Name, fallback to MachineAlias
    $sql = "SELECT MachineAlias, IP FROM Machines ORDER BY MachineAlias";
    $stmt = $conn->query($sql);
    $devices = $stmt->fetchAll(PDO::FETCH_ASSOC);

    echo "Found " . count($devices) . " devices.\n";

    echo "Writing to CSV: $csvFile\n";
    $fp = fopen($csvFile, 'w');
    
    // Header
    fputcsv($fp, ['DEVICE_NAME', 'IP', 'LOCATION']);

    $count = 0;
    foreach ($devices as $device) {
        $name = trim($device['MachineAlias']);
        $ip = trim($device['IP']);
        
        // Skip empty names/IPs if desired, but user said "all"
        // Some devices might have empty IPs if they are not networked
        
        fputcsv($fp, [
            $name,
            $ip,
            '' // Location left empty as requested
        ]);
        $count++;
    }

    fclose($fp);
    echo "Done! Exported $count devices.\n";

} catch (PDOException $e) {
    die("Error: " . $e->getMessage() . "\n");
}
?>
