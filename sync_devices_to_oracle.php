<?php
/**
 * Sync Devices to Oracle
 * 
 * Sources: Remote Server (192.168.0.23) -> Machines table
 * Destination: Oracle -> DEVICES table
 * 
 * Purpose: Centralize device aliases (e.g., 'CP', 'GF') in Oracle for consistent reporting.
 */

require_once __DIR__ . '/config.php';

// ZKTime Server connection details (Remote)
// ZKTime Server connection details (Remote) - Using Centralized Config
// Constants S23_SERVER, S23_DB, S23_USER, S23_PASS are defined in config.php

// Oracle Table Name
define('ORACLE_DEVICES_TABLE', 'DEVICES');

/**
 * Get connection to Remote SQL Server
 */
function getRemoteConnection() {
    try {
        $connStr = "odbc:Driver={ODBC Driver 17 for SQL Server};Server=" . S23_SERVER . ";Database=" . S23_DB . ";UID=" . S23_USER . ";PWD=" . S23_PASS . ";";
        $conn = new PDO($connStr);
        $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        return $conn;
    } catch (Exception $e) {
        writeLog("Failed to connect to Remote Server: " . $e->getMessage(), 'ERROR');
        return false;
    }
}

/**
 * Create Oracle DEVICES table if it doesn't exist
 */
function createOracleDevicesTable($conn) {
    // Check if table exists
    $checkSql = "SELECT COUNT(*) FROM user_tables WHERE table_name = '" . ORACLE_DEVICES_TABLE . "'";
    $stmt = oci_parse($conn, $checkSql);
    oci_execute($stmt);
    $row = oci_fetch_array($stmt, OCI_NUM);
    
    if ($row[0] > 0) {
        // Table exists
        return true;
    }
    
    writeLog("Creating Oracle table " . ORACLE_DEVICES_TABLE . "...", 'INFO');
    
    // Create Table
    $createSql = "
        CREATE TABLE " . ORACLE_DEVICES_TABLE . " (
            DEVICE_NO VARCHAR2(50) PRIMARY KEY,
            NAME VARCHAR2(100),
            IP_ADDRESS VARCHAR2(50),
            PORT NUMBER DEFAULT 4370,
            STATUS VARCHAR2(50) DEFAULT 'Online',
            SYNC_TIME DATE DEFAULT SYSDATE
        )
    ";
    
    $stmt = oci_parse($conn, $createSql);
    if (!oci_execute($stmt)) {
        $e = oci_error($stmt);
        writeLog("Failed to create table: " . $e['message'], 'ERROR');
        return false;
    }
    
    writeLog("Oracle table " . ORACLE_DEVICES_TABLE . " created successfully.", 'INFO');
    return true;
}

/**
 * Main Sync Function
 */
function syncDevicesToOracle() {
    // Connect to Remote
    $remote = getRemoteConnection();
    if (!$remote) {
        writeLog("Aborting sync: Cannot connect to source.", 'ERROR');
        return false;
    }
    
    // Connect to Oracle
    $oracle = getOracleConnection();
    if (!$oracle) {
        writeLog("Aborting sync: Cannot connect to destination (Oracle).", 'ERROR');
        return false;
    }
    
    // Ensure table exists
    if (!createOracleDevicesTable($oracle)) {
        return false;
    }
    
    // Fetch from Remote
    try {
        // Logically, ZK logs use MachineNumber (SENSORID) for identity.
        $sql = "SELECT ID, MachineNumber, MachineAlias, IP, Port FROM Machines ORDER BY MachineNumber";
        $stmt = $remote->query($sql);
        $devices = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Exception $e) {
        writeLog("Error querying remote devices: " . $e->getMessage(), 'ERROR');
        return false;
    }
    
    // Phase 1: Sync to Oracle using MERGE (Inserts and Updates)
    $count = 0;
    $sourceIds = [];
    
    $mergeSql = "
        MERGE INTO " . ORACLE_DEVICES_TABLE . " d
        USING (SELECT :dno AS DEVICE_NO, :dname AS NAME, :ip AS IP_ADDRESS, :port AS PORT FROM DUAL) s
        ON (d.DEVICE_NO = s.DEVICE_NO)
        WHEN MATCHED THEN
            UPDATE SET d.NAME = s.NAME, d.IP_ADDRESS = s.IP_ADDRESS, d.PORT = s.PORT, d.SYNC_TIME = SYSDATE
        WHEN NOT MATCHED THEN
            INSERT (DEVICE_NO, NAME, IP_ADDRESS, PORT, SYNC_TIME, STATUS)
            VALUES (s.DEVICE_NO, s.NAME, s.IP_ADDRESS, s.PORT, SYSDATE, 'Online')
    ";
    
    $stmt = oci_parse($oracle, $mergeSql);
    
    foreach ($devices as $device) {
        $alias = trim($device['MachineAlias'] ?? '');
        $ip = trim($device['IP'] ?? '');
        $port = intval($device['Port'] ?? 4370);
        $id = (string)$device['MachineNumber']; 
        
        $sourceIds[] = $id; // Keep track for Phase 2
        
        oci_bind_by_name($stmt, ':dno', $id);
        oci_bind_by_name($stmt, ':dname', $alias);
        oci_bind_by_name($stmt, ':ip', $ip);
        oci_bind_by_name($stmt, ':port', $port);
        
        if (oci_execute($stmt, OCI_DEFAULT)) {
            $count++;
        } else {
            $e = oci_error($stmt);
            writeLog("Error syncing device ID $id: " . $e['message'], 'WARNING');
        }
    }
    
    // Phase 2: DELETE devices from Oracle that do NOT exist on S23
    if (!empty($sourceIds)) {
        $idList = "'" . implode("','", $sourceIds) . "'";
        $deleteSql = "DELETE FROM " . ORACLE_DEVICES_TABLE . " WHERE DEVICE_NO NOT IN ($idList)";
        $delStmt = oci_parse($oracle, $deleteSql);
        if (oci_execute($delStmt, OCI_DEFAULT)) {
            $deletedCount = oci_num_rows($delStmt);
            if ($deletedCount > 0) {
                writeLog("Cleaned up $deletedCount obsolete devices from Oracle.", 'INFO');
            }
        }
    }
    
    oci_commit($oracle);
    oci_close($oracle);
    
    return true;
}

// Run the Sync Directly
if (php_sapi_name() !== 'cli') {
    header('Content-Type: application/json');
}

$result = syncDevicesToOracle();

if (php_sapi_name() === 'cli') {
    // Quiet in CLI to avoid duplicate pipeline logs
} else {
    echo json_encode([
        'success' => $result,
        'message' => $result ? 'Device sync completed successfully.' : 'Device sync failed. Check logs.',
        'timestamp' => date('Y-m-d H:i:s')
    ], JSON_PRETTY_PRINT);
}

?>
