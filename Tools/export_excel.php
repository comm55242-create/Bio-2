<?php
/**
 * Excel/CSV Export Script
 * 
 * Generates Excel/CSV files from attendance data.
 * Creates both per-machine and combined exports.
 */

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/sync_attendance.php';

/**
 * Export attendance data to CSV file
 * 
 * @param array $records Attendance records to export
 * @param string $filename Output filename (without path)
 * @param bool $includeHeader Include header row
 * @return string Full path to the created file
 */
function exportToCSV($records, $filename, $includeHeader = true) {
    $filepath = EXPORT_DIR . DIRECTORY_SEPARATOR . $filename;
    
    $fp = fopen($filepath, 'wb');
    if ($fp === false) {
        writeLog("Failed to create export file: $filepath", 'ERROR');
        throw new Exception("Cannot create file: $filepath");
    }
    
    // Write header
    if ($includeHeader) {
        $header = ['USER ID', 'Name', 'Date/Time', 'Device No.', 'Device Name'];
        fputcsv($fp, $header);
    }
    
    // Write data rows
    foreach ($records as $record) {
        $checkTime = $record['CheckTime'] ?? $record['checktime'] ?? '';
        if ($checkTime) {
            $dt = new DateTime($checkTime);
            $checkTime = $dt->format('m/d/y H:i');
        }
        
        $row = [
            strtoupper($record['USERID'] ?? ''),
            strtoupper($record['Name'] ?? ''),
            $checkTime,
            $record['MachineNumber'] ?? '',
            $record['MachineAlias'] ?? ''
        ];
        fputcsv($fp, $row);
    }
    
    fclose($fp);
    writeLog("Exported " . count($records) . " records to $filename", 'INFO');
    
    return $filepath;
}

/**
 * Generate all exports (per-machine and combined)
 * 
 * @param string|null $fromDate Start date (null for last sync)
 * @param string|null $toDate End date (null for today)
 * @return array Array of created file paths
 */
function generateAllExports($fromDate = null, $toDate = null) {
    writeLog("Starting export generation", 'INFO');
    
    // Default date range
    if ($fromDate === null) {
        $fromDate = date('Y-m-d', strtotime('-1 day'));
    }
    if ($toDate === null) {
        $toDate = date('Y-m-d');
    }
    
    $timestamp = date('Y-m-d_H-i-s');
    $exportedFiles = [];
    
    // Get all machines
    $machines = getMachinesList();
    
    // Export per machine
    foreach ($machines as $machine) {
        try {
            $records = syncAttendanceByDateRange($fromDate, $toDate, $machine);
            if (count($records) > 0) {
                $filename = $machine . '_' . $timestamp . '.csv';
                $filepath = exportToCSV($records, $filename);
                $exportedFiles[] = $filepath;
            }
        } catch (Exception $e) {
            writeLog("Error exporting machine $machine: " . $e->getMessage(), 'ERROR');
        }
    }
    
    // Export combined (ALL machines)
    try {
        $allRecords = syncAttendanceByDateRange($fromDate, $toDate, null);
        if (count($allRecords) > 0) {
            $filename = 'ALL_MACHINES_' . $timestamp . '.csv';
            $filepath = exportToCSV($allRecords, $filename);
            $exportedFiles[] = $filepath;
        }
    } catch (Exception $e) {
        writeLog("Error exporting combined data: " . $e->getMessage(), 'ERROR');
    }
    
    writeLog("Export complete. Created " . count($exportedFiles) . " files", 'INFO');
    
    return $exportedFiles;
}

/**
 * Generate incremental export (new records since last sync)
 * 
 * @return array Array containing filepath and record count
 */
function generateIncrementalExport() {
    writeLog("Starting incremental export", 'INFO');
    
    try {
        // Get new records since last sync
        $records = syncAttendanceData();
        
        if (count($records) === 0) {
            writeLog("No new records to export", 'INFO');
            return ['filepath' => null, 'count' => 0];
        }
        
        $timestamp = date('Y-m-d_H-i-s');
        $filename = 'INCREMENTAL_' . $timestamp . '.csv';
        $filepath = exportToCSV($records, $filename);
        
        return [
            'filepath' => $filepath,
            'count' => count($records)
        ];
        
    } catch (Exception $e) {
        writeLog("Error during incremental export: " . $e->getMessage(), 'ERROR');
        throw $e;
    }
}

/**
 * Get the latest export file (for Oracle sync)
 * 
 * @return string|null Path to latest export file or null if none
 */
function getLatestExportFile() {
    $files = glob(EXPORT_DIR . DIRECTORY_SEPARATOR . '*.csv');
    if (empty($files)) {
        return null;
    }
    
    // Sort by modification time (newest first)
    usort($files, function($a, $b) {
        return filemtime($b) - filemtime($a);
    });
    
    return $files[0];
}

/**
 * Clean up old export files (keep last N files)
 * 
 * @param int $keepCount Number of files to keep
 */
function cleanupOldExports($keepCount = 100) {
    $files = glob(EXPORT_DIR . DIRECTORY_SEPARATOR . '*.csv');
    
    if (count($files) <= $keepCount) {
        return;
    }
    
    // Sort by modification time (oldest first)
    usort($files, function($a, $b) {
        return filemtime($a) - filemtime($b);
    });
    
    // Delete oldest files
    $deleteCount = count($files) - $keepCount;
    for ($i = 0; $i < $deleteCount; $i++) {
        unlink($files[$i]);
        writeLog("Deleted old export file: " . basename($files[$i]), 'DEBUG');
    }
    
    writeLog("Cleaned up $deleteCount old export files", 'INFO');
}

// If run directly, perform a test export
if (php_sapi_name() === 'cli' && basename(__FILE__) === basename($_SERVER['PHP_SELF'])) {
    echo "Testing Excel/CSV export...\n";
    
    try {
        $result = generateIncrementalExport();
        
        if ($result['filepath']) {
            echo "Export complete.\n";
            echo "File: " . $result['filepath'] . "\n";
            echo "Records: " . $result['count'] . "\n";
        } else {
            echo "No new records to export.\n";
        }
    } catch (Exception $e) {
        echo "Error: " . $e->getMessage() . "\n";
        exit(1);
    }
}
?>
