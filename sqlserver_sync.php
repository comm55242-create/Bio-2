<?php
/**
 * SQL Server Sync Module
 * 
 * Syncs attendance data from CSV exports to SQL Server database (att2000SQL1).
 * Mirrors the same functionality as oracle_sync.php but for SQL Server.
 */

require_once __DIR__ . '/config.php';

// Track synced checksums to prevent duplicates
define('SQL_SYNCED_CHECKSUMS_FILE', AUTOMATION_DIR . DIRECTORY_SEPARATOR . '.synced_checksums_sql');

/**
 * Load previously synced checksums for SQL Server
 */
function loadSqlSyncedChecksums() {
    if (!file_exists(SQL_SYNCED_CHECKSUMS_FILE)) {
        return [];
    }
    
    $content = file_get_contents(SQL_SYNCED_CHECKSUMS_FILE);
    return array_map('trim', array_filter(explode("\n", $content)));
}

/**
 * Save synced checksums for SQL Server
 */
function saveSqlSyncedChecksums($checksums) {
    $fp = fopen(SQL_SYNCED_CHECKSUMS_FILE, 'w');
    if ($fp) {
        foreach ($checksums as $checksum) {
            fwrite($fp, $checksum . "\n");
        }
        fclose($fp);
    } else {
        writeLog("Failed to write checksums to " . SQL_SYNCED_CHECKSUMS_FILE, 'ERROR');
    }
}

// Note: getSqlServerConnection() is already defined in config.php (returns PDO)

/**
 * Generate checksum for SQL Server record
 */
function generateSqlChecksum($record) {
    $key = $record['USER_ID'] . '|' . $record['CHECK_TIME'] . '|' . $record['DEVICE_NO'];
    return md5($key);
}

/**
 * Create SQL Server table if not exists (PDO version)
 */
function createSqlServerTable($conn) {
    $createSql = "
    IF NOT EXISTS (SELECT * FROM sysobjects WHERE name='ATTENDANCE_LOG' AND xtype='U')
    BEGIN
        CREATE TABLE ATTENDANCE_LOG (
            ID INT IDENTITY(1,1) PRIMARY KEY,
            USER_ID VARCHAR(50),
            NAME VARCHAR(200),
            CHECK_TIME DATETIME,
            DEVICE_NO VARCHAR(50),
            DEVICE_NAME VARCHAR(100),
            SYNC_TIME DATETIME DEFAULT GETDATE(),
            CHECKSUM VARCHAR(32) UNIQUE
        )
    END
    ";
    
    try {
        $conn->exec($createSql);
        return true;
    } catch (PDOException $e) {
        writeLog("Failed to create SQL Server table: " . $e->getMessage(), 'ERROR');
        return false;
    }
}

/**
 * Sync attendance data to SQL Server (PDO version)
 * 
 * @param string $csvFile Path to CSV file
 * @return array Sync summary
 */
function syncToSqlServer($csvFile) {
    $summary = [
        'total' => 0,
        'inserted' => 0,
        'skipped' => 0,
        'errors' => 0
    ];
    
    // Load existing checksums
    $existingChecksums = loadSqlSyncedChecksums();
    $checksumSet = array_flip($existingChecksums);
    
    // Read CSV
    $records = readCSVFile($csvFile);
    $summary['total'] = count($records);
    
    writeLog("Read " . count($records) . " records from CSV for SQL Server", 'DEBUG');
    
    if (empty($records)) {
        return $summary;
    }
    
    // Connect to SQL Server
    try {
        $conn = getSqlServerConnection();
    } catch (Exception $e) {
        writeLog("Cannot connect to SQL Server - skipping SQL Server sync: " . $e->getMessage(), 'WARNING');
        return $summary;
    }
    
    // Check if connection is null (disabled on test server)
    if ($conn === null) {
        writeLog("SQL Server connection is null/disabled - skipping sync", 'INFO');
        return $summary;
    }
    
    // Create table if needed
    createSqlServerTable($conn);
    
    // Prepare insert statement
    $insertSql = "INSERT INTO ATTENDANCE_LOG (USER_ID, NAME, CHECK_TIME, DEVICE_NO, DEVICE_NAME, CHECKSUM) 
                  VALUES (:user_id, :name, :check_time, :device_no, :device_name, :checksum)";
    $stmt = $conn->prepare($insertSql);
    
    $newChecksums = [];
    
    foreach ($records as $record) {
        $checksum = generateSqlChecksum($record);
        
        // Skip if already synced
        if (isset($checksumSet[$checksum])) {
            $summary['skipped']++;
            continue;
        }
        
        try {
            // Parse the date for SQL Server format (MM/DD/YY HH:MI AM -> YYYY-MM-DD HH:MM:SS)
            $checkTime = date('Y-m-d H:i:s', strtotime($record['CHECK_TIME']));
            
            $stmt->execute([
                ':user_id' => $record['USER_ID'],
                ':name' => $record['NAME'],
                ':check_time' => $checkTime,
                ':device_no' => $record['DEVICE_NO'],
                ':device_name' => $record['DEVICE_NAME'],
                ':checksum' => $checksum
            ]);
            
            $summary['inserted']++;
            $newChecksums[] = $checksum;
            
        } catch (PDOException $e) {
            $error = $e->getMessage();
            // Check if it's a duplicate key error (error 2627)
            if (strpos($error, '2627') !== false || strpos($error, 'duplicate') !== false || strpos($error, 'UNIQUE') !== false) {
                $summary['skipped']++;
            } else {
                writeLog("SQL Server insert error: " . $error, 'ERROR');
                $summary['errors']++;
            }
        }
    }
    
    // Save new checksums
    if (!empty($newChecksums)) {
        $allChecksums = array_merge($existingChecksums, $newChecksums);
        saveSqlSyncedChecksums($allChecksums);
    }
    
    writeLog("SQL Server sync complete. Inserted: {$summary['inserted']}, Skipped: {$summary['skipped']}", 'INFO');
    
    return $summary;
}

/**
 * Check SQL Server connection status
 */
function checkSqlServerStatus() {
    $status = [
        'connected' => false,
        'error' => null,
        'server_version' => null
    ];
    
    try {
        $conn = getSqlServerConnection();
        $status['connected'] = true;
        
        // Get version
        $stmt = $conn->query("SELECT @@VERSION AS version");
        if ($row = $stmt->fetch()) {
            $status['server_version'] = substr($row['version'], 0, 100);
        }
    } catch (Exception $e) {
        $status['error'] = $e->getMessage();
    }
    
    return $status;
}
?>
