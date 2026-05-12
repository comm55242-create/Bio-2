<?php
/**
 * Attendance Data Sync Script
 * 
 * Fetches attendance records from SQL Server databases.
 */

require_once __DIR__ . '/config.php';

/**
 * Sync attendance data from the primary SQL Server database
 * 
 * @param string|null $fromTimestamp Start timestamp (null for last sync time)
 * @param string|null $toTimestamp End timestamp (null for current time)
 * @return array Array of attendance records
 */
function syncAttendanceData($fromTimestamp = null, $toTimestamp = null) {
    writeLog("Starting attendance data sync", 'INFO');
    
    // Use last sync timestamp if not specified
    if ($fromTimestamp === null) {
        $fromTimestamp = getLastSyncTimestamp();
    }
    
    // Use current timestamp if not specified
    if ($toTimestamp === null) {
        $toTimestamp = date('Y-m-d H:i:s');
    }
    
    writeLog("Syncing records from $fromTimestamp to $toTimestamp", 'INFO');
    
    try {
        $conn = getSqlServerConnection();
        
        // Build the query - READ ONLY SELECT
        $sql = "SELECT 
                    u.USERID,
                    u.Name,
                    u.street,
                    c.CheckTime,
                    c.SENSORID,
                    m.MachineNumber,
                    m.MachineAlias
                FROM userinfo u
                INNER JOIN checkinout c ON u.USERID = c.USERID
                -- Prioritised match: MachineNumber (Priority 1) then ID (Priority 2)
                LEFT JOIN Machines m_num ON c.SENSORID = CAST(m_num.MachineNumber AS VARCHAR)
                LEFT JOIN Machines m_id ON c.SENSORID = CAST(m_id.ID AS VARCHAR)
                WHERE c.CheckTime > :fromTime
                  AND c.CheckTime <= :toTime
                  AND (m_num.ID IS NOT NULL OR m_id.ID IS NOT NULL)
                ORDER BY c.CheckTime ASC";
        
        $stmt = $conn->prepare($sql);
        $stmt->bindParam(':fromTime', $fromTimestamp);
        $stmt->bindParam(':toTime', $toTimestamp);
        $stmt->execute();
        
        $records = [];
        while ($row = $stmt->fetch()) {
            // Add checksum for duplicate detection
            $row['checksum'] = generateRecordChecksum($row);
            $records[] = $row;
        }
        
        $count = count($records);
        writeLog("Retrieved $count attendance records", 'INFO');
        
        // Update last sync timestamp
        getLastSyncTimestamp($toTimestamp);
        
        return $records;
        
    } catch (PDOException $e) {
        writeLog("Database error during sync: " . $e->getMessage(), 'ERROR');
        throw $e;
    }
}

/**
 * Get all machines list from database
 * 
 * @return array Array of machine aliases
 */
function getMachinesList() {
    try {
        $conn = getCrossChexConnection();
        
        $sql = "SELECT DISTINCT MachineAlias 
                FROM Machines 
                WHERE MachineAlias IS NOT NULL 
                  AND MachineAlias != 'EXTRAMAILS'
                ORDER BY MachineAlias";
        
        $stmt = $conn->query($sql);
        $machines = [];
        
        while ($row = $stmt->fetch()) {
            $machines[] = $row['MachineAlias'];
        }
        
        writeLog("Found " . count($machines) . " machines", 'DEBUG');
        return $machines;
        
    } catch (PDOException $e) {
        writeLog("Error fetching machines list: " . $e->getMessage(), 'ERROR');
        return [];
    }
}

/**
 * Sync all attendance data for a specific date range (used for full export)
 * 
 * @param string $fromDate Start date (Y-m-d format)
 * @param string $toDate End date (Y-m-d format)
 * @param string|null $machineAlias Filter by specific machine (null for all)
 * @return array Array of attendance records
 */
function syncAttendanceByDateRange($fromDate, $toDate, $machineAlias = null) {
    writeLog("Syncing attendance for date range: $fromDate to $toDate" . 
             ($machineAlias ? " (Machine: $machineAlias)" : " (All machines)"), 'INFO');
    
    try {
        $conn = getCrossChexConnection();
        
        // Add one day to toDate for inclusive range
        $toDatePlusOne = date('Y-m-d', strtotime($toDate . ' +1 day'));
        
        $sql = "SELECT 
                    u.USERID,
                    u.Name,
                    u.street,
                    c.CheckTime,
                    c.SENSORID,
                    m.MachineNumber,
                    m.MachineAlias
                FROM userinfo u
                INNER JOIN checkinout c ON u.USERID = c.USERID
                INNER JOIN Machines m ON c.SENSORID = m.MachineNumber
                WHERE c.CheckTime >= :fromDate
                  AND c.CheckTime < :toDate";
        
        if ($machineAlias !== null) {
            $sql .= " AND m.MachineAlias = :machine";
        }
        
        $sql .= " ORDER BY u.Name, c.CheckTime";
        
        $stmt = $conn->prepare($sql);
        $stmt->bindParam(':fromDate', $fromDate);
        $stmt->bindParam(':toDate', $toDatePlusOne);
        
        if ($machineAlias !== null) {
            $stmt->bindParam(':machine', $machineAlias);
        }
        
        $stmt->execute();
        
        $records = [];
        while ($row = $stmt->fetch()) {
            $row['checksum'] = generateRecordChecksum($row);
            $records[] = $row;
        }
        
        $count = count($records);
        writeLog("Retrieved $count records for date range", 'INFO');
        
        return $records;
        
    } catch (PDOException $e) {
        writeLog("Database error during date range sync: " . $e->getMessage(), 'ERROR');
        throw $e;
    }
}

// If run directly, perform a test sync
if (php_sapi_name() === 'cli' && basename(__FILE__) === basename($_SERVER['PHP_SELF'])) {
    echo "Testing attendance data sync...\n";
    
    try {
        $records = syncAttendanceData();
        echo "Sync complete. Retrieved " . count($records) . " records.\n";
        
        if (count($records) > 0) {
            echo "\nSample record:\n";
            print_r($records[0]);
        }
    } catch (Exception $e) {
        echo "Error: " . $e->getMessage() . "\n";
        exit(1);
    }
}
?>
