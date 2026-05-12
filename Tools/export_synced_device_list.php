<?php
/**
 * Export Synced Device List (Standalone)
 * 
 * Purpose: Connects to Remote SQL Server and exports the official device list.
 * Output: exports/device_master_list_synced.csv
 * Used By: config.py (to ensure we use the Real Device IDs)
 * 
 * NO ORACLE DEPENDENCY. Safe to run even if Oracle is broken.
 */

require_once __DIR__ . '/../config.php';

// ZKTime Server connection details (Remote)
define('ZKTIME_SERVER_REMOTE', '192.168.0.23');
define('ZKTIME_DATABASE_REMOTE', 'att2000SQL23');
define('ZKTIME_UID_REMOTE', 'sa');
define('ZKTIME_PWD_REMOTE', 'sa');

function getRemoteConnection() {
    try {
        $connStr = "odbc:Driver={ODBC Driver 17 for SQL Server};Server=" . ZKTIME_SERVER_REMOTE . ";Database=" . ZKTIME_DATABASE_REMOTE . ";UID=" . ZKTIME_UID_REMOTE . ";PWD=" . ZKTIME_PWD_REMOTE . ";";
        $conn = new PDO($connStr);
        $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        return $conn;
    } catch (Exception $e) {
        die("❌ Failed to connect to Remote Server: " . $e->getMessage() . "\n");
    }
}

echo "Connecting to Remote SQL Server (" . ZKTIME_SERVER_REMOTE . ")... ";
$remote = getRemoteConnection();
echo "Connected.\n";

echo "Fetching Machine List... ";
try {
    $sql = "SELECT MachineNumber, MachineAlias, IP FROM Machines ORDER BY MachineNumber";
    $stmt = $remote->query($sql);
    $devices = $stmt->fetchAll(PDO::FETCH_ASSOC);
    echo "Found " . count($devices) . " devices.\n";
    
    // DEBUG: Show MSS Details
    foreach ($devices as $d) {
        if (trim($d['MachineAlias']) === 'MSS') {
            echo "\n🔍 DEBUG: Found MSS -> ID: " . $d['MachineNumber'] . " | IP: " . $d['IP'] . "\n";
        }
    }
} catch (Exception $e) {
    die("❌ Query Failed: " . $e->getMessage() . "\n");
}

// Export to CSV
$exportDir = __DIR__ . DIRECTORY_SEPARATOR . 'exports';
if (!file_exists($exportDir)) mkdir($exportDir, 0777, true);

$csvFile = $exportDir . DIRECTORY_SEPARATOR . 'device_master_list_synced.csv';

$fp = fopen($csvFile, 'w');
if ($fp) {
    fputcsv($fp, ['DEVICE_ID', 'DEVICE_NAME', 'IP', 'LOCATION']);
    
    foreach ($devices as $d) {
        // Fallback for missing IP
        $ip = $d['IP'] ?? '';
        $name = $d['MachineAlias'] ?? 'Unknown';
        $id = $d['MachineNumber'];
        
        fputcsv($fp, [$id, $name, $ip, 'Unknown']);
    }
    fclose($fp);
    echo "✅ Success! Exported synced list to:\n   $csvFile\n";
    echo "   (Step 1 will now use these official IDs)\n";
} else {
    echo "❌ Failed to open CSV file for writing.\n";
}

?>
