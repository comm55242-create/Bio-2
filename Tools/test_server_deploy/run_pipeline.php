<?php
/**
 * Attendance Pipeline - TEST SERVER VERSION
 * 
 * Modified for test server 192.168.0.20
 * SQL Server sync is DISABLED (Step 4 skipped)
 * 
 * Schedule this script to run every 5 minutes via Windows Task Scheduler.
 */

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/oracle_sync.php';

// Lock file to prevent concurrent execution
define('LOCK_FILE', AUTOMATION_DIR . DIRECTORY_SEPARATOR . '.pipeline.lock');

/**
 * Acquire exclusive lock
 */
function acquireLock() {
    $fp = fopen(LOCK_FILE, 'w');
    if ($fp === false) {
        return false;
    }
    
    if (!flock($fp, LOCK_EX | LOCK_NB)) {
        fclose($fp);
        return false;
    }
    
    fwrite($fp, getmypid());
    return $fp;
}

/**
 * Release lock
 */
function releaseLock($fp) {
    flock($fp, LOCK_UN);
    fclose($fp);
    @unlink(LOCK_FILE);
}

/**
 * Write summary log to Desktop/Logs folder as CSV
 * Uses check_device_status.php to get device status from ZKTime Server
 */
function writeSummaryLog($summary, $pythonOutput = '') {
    // Include device status check script
    $deviceStatusScript = __DIR__ . DIRECTORY_SEPARATOR . 'check_device_status.php';
    
    if (file_exists($deviceStatusScript)) {
        require_once $deviceStatusScript;
        
        // Get device status by pinging devices
        $statusData = checkDeviceStatus();
        
        if (!empty($statusData)) {
            // Use the function from check_device_status.php to write the log
            writeDeviceStatusLog($statusData);
            return;
        }
    }
    
    // Fallback: Write empty log if device status check fails
    $timestamp = date('Y-m-d_His');
    $csvFile = SUMMARY_LOG_DIR . DIRECTORY_SEPARATOR . "device_status_{$timestamp}.csv";
    
    $fp = fopen($csvFile, 'w');
    fputcsv($fp, ['Sync Time', date('Y-m-d H:i:s')]);
    fputcsv($fp, ['Total Devices', 0]);
    fputcsv($fp, ['Online', 0]);
    fputcsv($fp, ['Offline', 0]);
    fputcsv($fp, ['Duration (seconds)', $summary['duration_seconds'] ?? 0]);
    fputcsv($fp, ['Status', ($summary['success'] ?? false) ? 'SUCCESS' : 'FAILED']);
    fputcsv($fp, []);
    fputcsv($fp, ['Device Name', 'IP Address', 'Ping', 'Status']);
    fputcsv($fp, ['Note: Device status check failed or not available']);
    fclose($fp);
    
    writeLog("Summary log written to: $csvFile", 'INFO');
}


/**
 * Run the complete pipeline - TEST SERVER VERSION
 * SQL Server sync is DISABLED
 */
function runPipeline() {
    $startTime = microtime(true);
    $summary = [
        'success' => false,
        'start_time' => date('Y-m-d H:i:s'),
        'end_time' => null,
        'duration_seconds' => 0,
        'steps' => [],
        'errors' => []
    ];
    
    writeLog("========================================", 'INFO');
    writeLog("Starting attendance pipeline (TEST SERVER)", 'INFO');
    writeLog("========================================", 'INFO');
    
    try {
        // Step 1: Sync from Devices (Real-time -> Local) using Python
        writeLog("[Step 1/4] Syncing from Devices via Python...", 'INFO');
        $stepStart = microtime(true);
        
        $pythonExe = PYTHON_EXECUTABLE;
        // Use the new Device-Centric script
        $syncScript = __DIR__ . DIRECTORY_SEPARATOR . 'export_device_data_to_csv.py';
        
        // Check if Python and script exist
        if (!file_exists($pythonExe)) {
            writeLog("Python not found at: $pythonExe", 'ERROR');
            $summary['errors'][] = "Python not found";
        } else if (!file_exists($syncScript)) {
            writeLog("Sync script not found at: $syncScript", 'ERROR');
            $summary['errors'][] = "Sync script not found";
        } else {
            $cmdSync = "\"$pythonExe\" \"$syncScript\" 2>&1";
            writeLog("Executing: $cmdSync", 'DEBUG');
            
            $syncOutput = [];
            $syncReturn = 0;
            exec($cmdSync, $syncOutput, $syncReturn);
            
            $summary['python_output'] = implode("\n", $syncOutput);
            
            if ($syncReturn !== 0) {
                writeLog("Device Sync returned error code: $syncReturn", 'WARNING');
                $summary['errors'][] = "Device Sync failed with code $syncReturn";
            } else {
                writeLog("Device Sync completed successfully.", 'INFO');
            }
        }
        
        $summary['steps']['device_sync'] = [
            'success' => ($syncReturn ?? 1) === 0,
            'duration' => round(microtime(true) - $stepStart, 2)
        ];
        writeLog("[Step 1/4] Complete.", 'INFO');

        // Step 2: Export from ZKTime Server (Remote -> CSV)
        writeLog("[Step 2/4] Exporting from ZKTime Server...", 'INFO');
        $stepStart = microtime(true);
        
        // Use XAMPP PHP for this step
        $phpExe = 'C:\\xampp\\php\\php.exe';
        $exportScript = __DIR__ . DIRECTORY_SEPARATOR . 'export_zkserver_to_csv.php';
        
        if (!file_exists($exportScript)) {
            writeLog("Export script not found: $exportScript", 'ERROR');
            $summary['errors'][] = "Export script not found";
            $exportFile = null;
        } else {
            $cmd = "\"$phpExe\" \"$exportScript\" 2>&1";
            writeLog("Executing: $cmd", 'DEBUG');
            
            $outputLines = [];
            $returnCode = 0;
            exec($cmd, $outputLines, $returnCode);
            $output = implode("\n", $outputLines);
            
            writeLog("Export exit code: $returnCode", 'DEBUG');
            
            // Find the exported file
            $exportFile = null;
            if (preg_match('/Exported to: (.*\.csv)/i', $output, $matches)) {
                $exportFile = trim($matches[1]);
                writeLog("Found export file: $exportFile", 'INFO');
            }
            
            // Fallback: Find most recent CSV
            if (!$exportFile || !file_exists($exportFile)) {
                $csvFiles = glob(EXPORT_DIR . DIRECTORY_SEPARATOR . 'zktime_attendance_*.csv');
                if (!empty($csvFiles)) {
                    usort($csvFiles, function($a, $b) {
                        return filemtime($b) - filemtime($a);
                    });
                    $mostRecent = $csvFiles[0];
                    if (filemtime($mostRecent) > time() - 600) {
                        $exportFile = $mostRecent;
                        writeLog("Using recent file: $exportFile", 'INFO');
                    }
                }
            }
        }
        
        $summary['steps']['zk_export'] = [
            'success' => ($exportFile && file_exists($exportFile)),
            'file' => $exportFile,
            'duration' => round(microtime(true) - $stepStart, 2)
        ];
        writeLog("[Step 2/4] Complete. Export: " . ($exportFile ?: "NONE"), 'INFO');

        // Step 3: Sync to Oracle (from CSV)
        writeLog("[Step 3/4] Syncing to Oracle database...", 'INFO');
        $stepStart = microtime(true);
        
        if ($exportFile && file_exists($exportFile)) {
            $oracleResult = syncToOracle($exportFile);
            $summary['steps']['oracle'] = [
                'success' => $oracleResult['errors'] === 0,
                'inserted' => $oracleResult['inserted'],
                'skipped' => $oracleResult['skipped'],
                'errors' => $oracleResult['errors'],
                'duration' => round(microtime(true) - $stepStart, 2)
            ];
            
            if ($oracleResult['errors'] > 0) {
                $summary['errors'][] = "Oracle sync had {$oracleResult['errors']} errors";
            }
            writeLog("[Step 3/4] Complete. Inserted: {$oracleResult['inserted']}, Skipped: {$oracleResult['skipped']}", 'INFO');
        } else {
            writeLog("[Step 3/4] Skipped - No export file available", 'WARNING');
            $summary['steps']['oracle'] = ['success' => false, 'reason' => 'No export file'];
        }
        
        // Step 4: SQL Server Sync - DISABLED ON TEST SERVER
        writeLog("[Step 4/5] SQL Server Sync - SKIPPED (not available on test server)", 'INFO');
        $summary['steps']['sqlserver'] = [
            'success' => true,
            'skipped' => true,
            'reason' => 'No local SQL Server on test server'
        ];
        
        // Step 5: Export Excel by Device
        writeLog("[Step 5/5] Exporting Excel file by device...", 'INFO');
        $stepStart = microtime(true);
        
        $excelScript = __DIR__ . DIRECTORY_SEPARATOR . 'export_excel_by_device.php';
        if (file_exists($excelScript)) {
            require_once $excelScript;
            $excelFile = exportExcelByDevice();
            
            $summary['steps']['excel_export'] = [
                'success' => ($excelFile !== null),
                'file' => $excelFile,
                'duration' => round(microtime(true) - $stepStart, 2)
            ];
            
            if ($excelFile) {
                writeLog("[Step 5/5] Complete. Excel: $excelFile", 'INFO');
            } else {
                writeLog("[Step 5/5] Excel export failed", 'WARNING');
                $summary['errors'][] = "Excel export failed";
            }
        } else {
            writeLog("[Step 5/5] Excel export script not found", 'WARNING');
            $summary['steps']['excel_export'] = [
                'success' => false,
                'reason' => 'Script not found'
            ];
        }
        
        // Determine overall success
        $summary['success'] = empty($summary['errors']) || 
            ($summary['steps']['oracle']['success'] ?? false);
        
    } catch (Exception $e) {
        $summary['errors'][] = $e->getMessage();
        writeLog("Pipeline error: " . $e->getMessage(), 'ERROR');
    }
    
    $summary['end_time'] = date('Y-m-d H:i:s');
    $summary['duration_seconds'] = round(microtime(true) - $startTime, 2);
    
    writeLog("========================================", 'INFO');
    writeLog("Pipeline complete. Duration: {$summary['duration_seconds']}s. Success: " . ($summary['success'] ? 'YES' : 'NO'), 'INFO');
    writeLog("========================================", 'INFO');
    
    // Write summary log to Desktop/Logs
    writeSummaryLog($summary, $summary['python_output'] ?? '');
    
    return $summary;
}

// Main execution
if (php_sapi_name() === 'cli') {
    $lock = acquireLock();
    if ($lock === false) {
        echo "Another instance is already running. Exiting.\n";
        writeLog("Pipeline skipped - another instance is running", 'WARNING');
        exit(0);
    }
    
    try {
        $summary = runPipeline();
        
        echo "\n=== Pipeline Execution Summary (TEST SERVER) ===\n";
        echo "Start Time: " . $summary['start_time'] . "\n";
        echo "End Time: " . $summary['end_time'] . "\n";
        echo "Duration: " . $summary['duration_seconds'] . " seconds\n";
        echo "Success: " . ($summary['success'] ? 'YES' : 'NO') . "\n";
        
        if (!empty($summary['errors'])) {
            echo "\nErrors:\n";
            foreach ($summary['errors'] as $error) {
                echo "  - $error\n";
            }
        }
        
        echo "\nStep Results:\n";
        foreach ($summary['steps'] as $step => $info) {
            echo "  $step: " . json_encode($info) . "\n";
        }
        
        exit($summary['success'] ? 0 : 1);
        
    } finally {
        releaseLock($lock);
    }
} else {
    header('Content-Type: application/json');
    $summary = runPipeline();
    echo json_encode($summary, JSON_PRETTY_PRINT);
}
?>
