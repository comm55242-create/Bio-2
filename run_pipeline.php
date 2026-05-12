<?php
/**
 * Attendance Pipeline 
 * 
 * Main entry point for the automated attendance data pipeline.
 *  sync, export, and Oracle import.
 * 
 */


require_once __DIR__ . '/config.php';
// require_once __DIR__ . '/export_excel.php'; // Legacy - No longer used
require_once __DIR__ . '/oracle_sync.php';
// Local SQL Sync removed entirely.

// Lock file to prevent concurrent execution
define('LOCK_FILE', AUTOMATION_DIR . DIRECTORY_SEPARATOR . '.pipeline.lock');

/**
 * Acquire exclusive lock
 * 
 * @return resource|false Lock file handle or false if already locked
 */
function acquireLock() {
    $fp = @fopen(LOCK_FILE, 'w');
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
 * 
 * @param resource $fp Lock file handle
 */
function releaseLock($fp) {
    flock($fp, LOCK_UN);
    fclose($fp);
    @unlink(LOCK_FILE);
}

/**
 * Write summary log to Desktop/Logs folder as CSV
 * Contains device list with name, IP, and status
 * 
 * @param array $summary Pipeline execution summary
 * @param string $pythonOutput Output from Python script with device stats
 */
/**
 * Write summary log to Desktop/Logs folder as CSV
 * Contains device list with name, IP, and status
 * 
 * @param array $summary Pipeline execution summary
 * @param string $pythonOutput Output from Python script with device stats (Optional now)
 */
function writeSummaryLog($summary, $pythonOutput = '') {
    $timestamp = date('Y-m-d_His');
    // We now overwrite the SAME file to keep it simple as per user request
    // Fix: This file is in the "exports" folder relative to the script, NOT the Desktop/Attendance folder
    $csvFile = __DIR__ . DIRECTORY_SEPARATOR . 'exports' . DIRECTORY_SEPARATOR . "device_status.csv";
    
    // 1. Load the Python-generated status file (source of truth for DaysOffline)
    $deviceStats = [];
    if (file_exists($csvFile)) {
        if (($handle = fopen($csvFile, "r")) !== FALSE) {
            $headers = fgetcsv($handle); // Skip Header
            while (($data = fgetcsv($handle)) !== FALSE) {
                // Initial CSV format: DeviceIP, DeviceName, Status, Ping, LastSuccess, DaysOffline
                if (count($data) >= 6) {
                     $ip = $data[0];
                     $deviceStats[$ip] = [
                         'ip' => $data[0],
                         'name' => $data[1],
                         'status' => $data[2],
                         'ping' => $data[3],
                         'last_success' => $data[4],
                         'days_offline' => $data[5]
                     ];
                }
            }
            fclose($handle);
        }
    }

    // 2. Calculate Counts
    $onlineCount = 0;
    $offlineCount = 0;
    foreach ($deviceStats as $d) {
        if ($d['status'] == 'Online') $onlineCount++;
        else $offlineCount++;
    }
    
    // 3. Write "Nice" Report with Summary Header
    $fp = fopen($csvFile, 'w');
    if ($fp) {
        // Header row with sync info
        fputcsv($fp, ['Sync Time', date('Y-m-d H:i:s')], ',', '"', "");
        fputcsv($fp, ['Total Devices', count($deviceStats)], ',', '"', "");
        fputcsv($fp, ['Online', $onlineCount], ',', '"', "");
        fputcsv($fp, ['Offline', $offlineCount], ',', '"', "");
        fputcsv($fp, ['Duration (seconds)', $summary['duration_seconds'] ?? 0], ',', '"', "");
        fputcsv($fp, ['Status', ($summary['success'] ?? false) ? 'SUCCESS' : 'FAILED'], ',', '"', "");
        fputcsv($fp, [], ',', '"', ""); // Empty row separator
        
        // Device list header
        fputcsv($fp, ['Device Name', 'IP Address', 'Ping', 'Status', 'Last Success', 'Days Offline'], ',', '"', "");
        
        // Sort by status (Online first, then Offline)
        uasort($deviceStats, function($a, $b) {
            $order = ['Online' => 1, 'No Logs' => 2, 'Offline' => 3, 'Unknown' => 4];
            return ($order[$a['status']] ?? 9) - ($order[$b['status']] ?? 9);
        });
        
        // Write device rows
        foreach ($deviceStats as $device) {
            fputcsv($fp, [
                $device['name'], 
                $device['ip'], 
                $device['ping'], 
                $device['status'],
                $device['last_success'],
                $device['days_offline']
            ], ',', '"', "");
        }
        
        fclose($fp);
    } else {
        error_log("Warning: Could not open $csvFile for writing. Is it open in Excel?");
    }
}

/**
 * Run the complete pipeline
 * 
 * @return array Pipeline execution summary
 */
function runPipeline() {
    $startTime = microtime(true);
    $summary = [
        'success' => false,
        'start_time' => date('Y-m-d H:i:s'),
        'end_time' => null,
        'duration_seconds' => 0,
        'steps' => [],
        'errors' => [],
        'target_date' => date('Y-m-d') // NEW: Unified date for the entire pipeline
    ];
    $targetDate = $summary['target_date'];
    
    writeLog("========================================", 'INFO');
    writeLog("Starting attendance pipeline (v3 - Direct Mapping)", 'INFO');
    writeLog("========================================", 'INFO');
    
    try {
        // Step 1: Pre-flight Integrity Check & Environment Verify
        writeLog("[Step 1/6] Verifying Database Connection & Environment...", 'INFO');
        $stepStart = microtime(true);
        $ora = getOracleConnection();
        $isLocked = false;
        if ($ora) {
            $idxCheck = oci_parse($ora, "SELECT count(*) FROM user_indexes WHERE index_name = 'UQ_ATTENDANCE_CHECKSUM'");
            oci_execute($idxCheck);
            $fetch = oci_fetch_array($idxCheck);
            $isLocked = ($fetch && $fetch[0] > 0);
            oci_close($ora);
            writeLog("  Database Status: " . ($isLocked ? "PROTECTED" : "UNPROTECTED"), 'INFO');
        } else {
            writeLog("  CRITICAL: Oracle extension could not be loaded. Check php.ini or Instant Client path.", 'ERROR');
            $summary['errors'][] = "Oracle Environment Error";
        }
        $summary['steps']['integrity_check'] = ['success' => ($ora !== false), 'duration' => round(microtime(true) - $stepStart, 2)];

        if (!$ora) throw new Exception("Pipeline aborted: Oracle environment not ready.");

        // Step 2: Sync Device List (Server 23 -> Oracle DEVICES)
        writeLog("[Step 2/6] Syncing Device List (S23 -> Oracle)...", 'INFO');
        $stepStart = microtime(true);
        $syncDevScript = __DIR__ . DIRECTORY_SEPARATOR . 'sync_devices_to_oracle.php';
        $phpExe = PHP_EXECUTABLE;
        
        $cmd = "\"$phpExe\" \"$syncDevScript\" 2>&1";
        exec($cmd, $o, $r);
        foreach ($o as $line) writeLog("  [SyncDev] $line", 'DEBUG');
        
        if ($r !== 0) {
            writeLog("Device Sync failed with code $r", 'WARNING');
        } else {
            writeLog("Device Sync (Oracle) complete.", 'INFO');
        }
        $summary['steps']['device_list_sync'] = ['success' => $r === 0, 'duration' => round(microtime(true) - $stepStart, 2)];

        // Step 3: Sync Employee Names (S23 -> Oracle EMPLOYEES)
        writeLog("[Step 3/6] Syncing Employee Names (S23 -> Oracle)...", 'INFO');
        $stepStart = microtime(true);
        $syncEmpScript = __DIR__ . DIRECTORY_SEPARATOR . 'sync_employees_to_oracle.php';
        
        $o2 = [];
        $cmd = "\"$phpExe\" \"$syncEmpScript\" 2>&1";
        exec($cmd, $o2, $r2);
        foreach ($o2 as $line) writeLog("  [SyncEmp] $line", 'DEBUG');
        
        if ($r2 !== 0) {
            writeLog("Employee Sync failed with code $r2", 'WARNING');
        } else {
            writeLog("Employee Sync (Oracle) complete.", 'INFO');
        }
        $summary['steps']['employee_sync'] = ['success' => $r2 === 0, 'duration' => round(microtime(true) - $stepStart, 2)];

        // Step 4: Sync from Hardware Devices (Direct -> Oracle)
        writeLog("[Step 4/6] Syncing from Hardware Devices (Direct -> Oracle)...", 'INFO');
        $stepStart = microtime(true);
        
        $pythonExe = PYTHON_EXECUTABLE;
        $syncScript = __DIR__ . DIRECTORY_SEPARATOR . 'export_device_data_to_oracle.py'; 
        $cmdSync = "\"$pythonExe\" \"$syncScript\" 2>&1";
        
        $handle = popen($cmdSync, 'r');
        $syncReturn = -1;
        if ($handle) {
            while (!feof($handle)) {
                $line = fgets($handle);
                if ($line !== false) writeLog("  [Hardware] " . trim($line), 'DEBUG');
            }
            $syncReturn = pclose($handle);
        }
        $summary['steps']['hardware_sync'] = ['success' => $syncReturn === 0, 'duration' => round(microtime(true) - $stepStart, 2)];

        // Step 5: Generate Standardized Report (Direct from Oracle)
        writeLog("[Step 5/6] Generating Standardized Report (from Oracle)...", 'INFO');
            $stepStart = microtime(true);
            
            $startDate = date('Y-m-21', strtotime('first day of last month'));
            $endDate = date('Y-m-d', strtotime('-1 day')); 
            
            $exportBadgeScript = __DIR__ . DIRECTORY_SEPARATOR . 'export_range_with_badges_v2.php';
            $cmdExport = "\"$phpExe\" \"$exportBadgeScript\" \"$startDate\" \"$endDate\" 2>&1";
            
            $exportOutput = [];
            $exportRet = 0;
            exec($cmdExport, $exportOutput, $exportRet);
            foreach ($exportOutput as $line) writeLog("  [Export] " . trim($line), 'DEBUG');
            
            if ($exportRet !== 0) {
                writeLog("[Step 5/6] Export Failed (Code $exportRet)", 'ERROR');
                $summary['errors'][] = "Standardized Export Failed";
            } else {
                // Find file in output
                $finalFile = null;
                foreach ($exportOutput as $line) {
                    if (preg_match('/File:\s+(.*\.csv)/i', $line, $matches)) {
                        $finalFile = trim($matches[1]);
                        break;
                    }
                }
                
                if ($finalFile) {
                    writeLog("[Step 5/6] Success. Report: $finalFile", 'INFO');
                    $summary['steps']['verified_export'] = ['success' => true, 'file' => $finalFile];
                } else {
                    writeLog("[Step 5/6] Completed, but could not detect filename.", 'WARNING');
                }
            }
            $summary['steps']['verified_export']['duration'] = round(microtime(true) - $stepStart, 2);

        // Step 6: Final Integrity Verification
        writeLog("[Step 6/6] Performing Final Integrity Check...", 'INFO');
        if (isset($finalFile) && file_exists($finalFile)) {
             $verifyScript = __DIR__ . DIRECTORY_SEPARATOR . 'verify_full_integrity.php';
             $cmdVerifyFinal = "\"$phpExe\" \"$verifyScript\" \"$finalFile\" 2>&1";
             $vOut = [];
             exec($cmdVerifyFinal, $vOut, $vRet);
             foreach ($vOut as $l) writeLog("  [Verify] " . trim($l), 'INFO');
             $summary['steps']['integrity_verify'] = ['success' => $vRet === 0];
        }
            
        $summary['success'] = empty($summary['errors']);
        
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
    // Try to acquire lock
    $lock = acquireLock();
    if ($lock === false) {
        echo "Another instance is already running. Exiting.\n";
        writeLog("Pipeline skipped - another instance is running", 'WARNING');
        exit(0);
    }
    
    try {
        $summary = runPipeline();
        
        // Print summary
        echo "\n=== Pipeline Execution Summary ===\n";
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
        
        // Exit with appropriate code
        exit($summary['success'] ? 0 : 1);
        
    } finally {
        releaseLock($lock);
    }
} else {
    // Not running from CLI - just output JSON
    header('Content-Type: application/json');
    $summary = runPipeline();
    echo json_encode($summary, JSON_PRETTY_PRINT);
}
?>
