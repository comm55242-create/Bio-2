<?php
/**
 * Export Device Sync Data
 * 
 * Queries the ZKTime Server database to get the last sync time for each device
 * and outputs to a CSV file.
 * 
 * Output: device_sync_data_YYYY-MM-DD_HHMMSS.csv
 */

require_once __DIR__ . '/../config.php';

// ZKTime Server connection (only define if not already defined in config.php)
if (!defined('ZKTIME_SERVER')) {
    define('ZKTIME_SERVER', '192.168.0.23\\SQLEXPRESS');
}
if (!defined('ZKTIME_DB')) {
    define('ZKTIME_DB', 'att2000SQL23');
}
if (!defined('ZKTIME_USER')) {
    define('ZKTIME_USER', 'sa');
}
if (!defined('ZKTIME_PASS')) {
    define('ZKTIME_PASS', 'sa');
}

/**
 * Get device sync data from ZKTime Server
 * @param string|null $date Filter date (Y-m-d)
 */
function getDeviceSyncData($date = null) {
    try {
        $connStr = "odbc:Driver={ODBC Driver 17 for SQL Server};Server=" . ZKTIME_SERVER . 
                   ";Database=" . ZKTIME_DB . ";UID=" . ZKTIME_USER . ";PWD=" . ZKTIME_PASS . ";";
        
        $db = new PDO($connStr);
        $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        
        // Query to get last sync time for each device
        // We only want devices that synced on the specific date (or "today" by default), unless 'all' is specified
        $filterDate = $date ?? date('Y-m-d');
        if (strtolower($filterDate) === 'all') {
            writeLog("Exporting ALL devices (No date filter)", 'INFO');
            $filterDate = 'all';
        } else {
            writeLog("Filtering for devices synced on: $filterDate", 'INFO');
        }

        // OPTIMIZED: Use LEFT JOIN with pre-aggregated data instead of correlated subqueries
        // This scans the checkinout table ONCE instead of TWICE per device (98 devices = 196 scans before!)
        $sql = "SELECT 
                    m.MachineNumber AS DeviceID,
                    m.MachineAlias AS DeviceName,
                    m.IP AS DeviceIP,
                    m.Port AS DevicePort,
                    CASE WHEN m.Enabled = 1 THEN 'Enabled' ELSE 'Disabled' END AS Status,
                    stats.LastSyncTime,
                    ISNULL(stats.TotalRecords, 0) AS TotalRecords
                FROM Machines m
                LEFT JOIN (
                    SELECT SENSORID, MAX(CheckTime) AS LastSyncTime, COUNT(*) AS TotalRecords
                    FROM checkinout
                    GROUP BY SENSORID
                ) stats ON stats.SENSORID = m.MachineNumber
                WHERE m.Enabled = 1
                ORDER BY m.MachineAlias";
        
        $stmt = $db->query($sql);
        $devices = [];
        $totalFound = 0;
        
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $lastSync = $row['LastSyncTime'];
            $totalFound++;
            
            // Filter: Only include if Last Sync Date matches the filter date
            // This handles the 'wired data' (future dates) by excluding them unless searched for
            $include = false;
            
            if ($filterDate === 'all') {
                $include = true;
            } elseif ($lastSync) {
                $syncDate = date('Y-m-d', strtotime($lastSync));
                if ($syncDate === $filterDate) {
                    $include = true;
                }
            }
            
            if ($include) {
                $devices[] = [
                    'DeviceID' => $row['DeviceID'],
                    'DeviceName' => $row['DeviceName'] ?: 'Device ' . $row['DeviceID'],
                    'DeviceIP' => $row['DeviceIP'] ?: 'N/A',
                    'DevicePort' => $row['DevicePort'] ?: 4370,
                    'Status' => $row['Status'],
                    'LastSyncTime' => $lastSync ?: 'Never',
                    'TotalRecords' => $row['TotalRecords'] ?: 0
                ];
            }
        }
        
        writeLog("Found $totalFound total devices. Matched filter: " . count($devices), 'INFO');
        
        return $devices;
        
    } catch (Exception $e) {
        writeLog("Failed to get device sync data: " . $e->getMessage(), 'ERROR');
        return [];
    }
}

/**
 * Export device sync data to CSV
 */
function exportDeviceSyncData($date = null) {
    writeLog("Starting device sync data export...", 'INFO');
    
    $devices = getDeviceSyncData($date);
    
    if (empty($devices)) {
        writeLog("No devices found matching filter", 'WARNING');
        return null;
    }
    
    writeLog("Found " . count($devices) . " devices", 'INFO');
    
    // Create output file - use dedicated folder on test server
    $timestamp = date('Y-m-d_His');
    $outputDir = 'C:\Users\Administrator\Desktop\Devices sync time';
    
    // Fallback to logs folder if desktop folder doesn't exist
    if (!is_dir($outputDir)) {
        $outputDir = defined('LOG_DIR') ? LOG_DIR : (defined('EXPORT_DIR') ? EXPORT_DIR : __DIR__);
    }
    
    $outputFile = $outputDir . DIRECTORY_SEPARATOR . "device_sync_data_{$timestamp}.csv";
    
    // Write CSV
    $fp = fopen($outputFile, 'w');
    
    // Header
    fputcsv($fp, ['Device ID', 'Device Name', 'IP Address', 'Port', 'Status', 'Last Sync Time', 'Total Records']);
    
    // Data rows
    foreach ($devices as $device) {
        fputcsv($fp, [
            $device['DeviceID'],
            $device['DeviceName'],
            $device['DeviceIP'],
            $device['DevicePort'],
            $device['Status'],
            $device['LastSyncTime'],
            $device['TotalRecords']
        ]);
    }
    
    fclose($fp);
    
    writeLog("Device sync data exported to: $outputFile", 'INFO');
    
    return $outputFile;
}

// CLI execution
if (php_sapi_name() === 'cli' && basename(__FILE__) === basename($_SERVER['PHP_SELF'])) {
    echo "=== Device Sync Data Export ===\n\n";
    
    $dateArg = isset($argv[1]) ? $argv[1] : null;
    $result = exportDeviceSyncData($dateArg);
    
    if ($result) {
        echo "Export complete: $result\n";
    } else {
        echo "Export failed - check logs\n";
        exit(1);
    }
}
?>
