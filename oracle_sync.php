<?php
/**
 * Imports attendance data from CSV exports into Oracle database.
 * Implements duplicate prevention and maintains integrity.
 */

ini_set('memory_limit', '2G');
require_once __DIR__ . '/config.php';

/**
 * Read CSV file and return records
 */
function readCSVFile($filepath) {
    if (!file_exists($filepath)) {
        writeLog("CSV file not found: $filepath", 'ERROR');
        return [];
    }
    
    $records = [];
    $header = null;
    
    if (($handle = fopen($filepath, 'r')) !== false) {
        while (($row = fgetcsv($handle)) !== false) {
            if ($header === null) {
                $header = $row;
                continue;
            }
            
            if (count($row) >= 5) {
                $records[] = [
                    'USER_ID' => trim($row[0]),
                    'NAME' => trim($row[1]),
                    'CHECK_TIME' => trim($row[2]),
                    'DEVICE_NO' => trim($row[3]),
                    'DEVICE_NAME' => trim($row[4])
                ];
            }
        }
        fclose($handle);
    }
    
    return $records;
}

// Redundant checksum helper removed. Using config.php version.

/**
 * Sync CSV data to Oracle database
 */
function syncToOracle($csvFilepath) {
    $summary = [
        'success' => false,
        'total_records' => 0,
        'inserted' => 0,
        'skipped' => 0,
        'errors' => 0,
        'message' => ''
    ];
    
    $records = readCSVFile($csvFilepath);
    $summary['total_records'] = count($records);
    
    if (count($records) === 0) {
        $summary['message'] = "No records to sync";
        return $summary;
    }
    
    $conn = getOracleConnection();
    if (!$conn) {
        $summary['message'] = "Oracle connection failed";
        return $summary;
    }

    // Load checksum counts for occurrence-based de-duplication
    $checksumCounts = [];
    $sql = "SELECT CHECKSUM, COUNT(*) as CNT FROM " . ORACLE_TABLE . " GROUP BY CHECKSUM";
    $stmt = oci_parse($conn, $sql);
    if (@oci_execute($stmt)) {
        while ($row = oci_fetch_assoc($stmt)) {
            $checksumCounts[$row['CHECKSUM']] = (int)$row['CNT'];
        }
    }
    oci_free_statement($stmt);

    // Prepare insert
    $insertSql = "INSERT INTO " . ORACLE_TABLE . " 
                  (BADGENUMBER, NAME, CHECKTIME, MACHINENUMBER, MACHINEALIAS, SYNC_TIME, CHECKSUM) 
                  VALUES 
                  (:badgenum, :name, TO_DATE(:check_time, 'YYYY-MM-DD HH24:MI:SS'), :machinenum, :machinealias, SYSDATE, :checksum)";
    
    $stmt = oci_parse($conn, $insertSql);
    
    foreach ($records as $record) {
        $checksum = generateRecordChecksum(
            $record['USER_ID'], 
            $record['NAME'], 
            $record['CHECK_TIME'], 
            $record['DEVICE_NO'], 
            $record['DEVICE_NAME']
        );
        
        if (isset($checksumCounts[$checksum]) && $checksumCounts[$checksum] > 0) {
            $checksumCounts[$checksum]--; 
            $summary['skipped']++;
            continue;
        }
        
        $normalizedTime = normalizeAttendanceDate($record['CHECK_TIME']);
        
        oci_bind_by_name($stmt, ':badgenum', $record['USER_ID']);
        oci_bind_by_name($stmt, ':name', $record['NAME']);
        oci_bind_by_name($stmt, ':check_time', $normalizedTime);
        oci_bind_by_name($stmt, ':machinenum', $record['DEVICE_NO']);
        oci_bind_by_name($stmt, ':machinealias', $record['DEVICE_NAME']);
        oci_bind_by_name($stmt, ':checksum', $checksum);
        
        if (@oci_execute($stmt, OCI_NO_AUTO_COMMIT)) {
            $summary['inserted']++;
        } else {
            $summary['errors']++;
        }
    }
    
    oci_commit($conn);
    oci_free_statement($stmt);
    oci_close($conn);
    
    $summary['success'] = true;
    $summary['message'] = "Sync complete. Inserted: {$summary['inserted']}";
    return $summary;
}

// Run logic
if (basename(__FILE__) === basename($_SERVER['PHP_SELF'] ?? $_SERVER['SCRIPT_FILENAME'] ?? '')) {
    if (php_sapi_name() !== 'cli') header('Content-Type: application/json');
    
    $csvFile = $_GET['file'] ?? ($argv[1] ?? null);
    if (!$csvFile || !file_exists($csvFile)) {
        if (php_sapi_name() === 'cli') die("Usage: php oracle_sync.php [path/to/file.csv]\n");
        else die(json_encode(['success' => false, 'error' => 'CSV file not found']));
    }
    
    $res = syncToOracle($csvFile);
    
    if (php_sapi_name() === 'cli') {
        echo "[" . date('Y-m-d H:i:s') . "] " . $res['message'] . "\n";
    } else {
        echo json_encode($res, JSON_PRETTY_PRINT);
    }
}
?>
