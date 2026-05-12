<?php
/**
 *    Attendance Automation Configuration - TEST SERVER
 * 
 *  Modified for test server 192.168.0.20
 *  SQL Server local sync is DISABLED (no local SQL Server)
 */

// Set timezone
date_default_timezone_set("Africa/Accra");

error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);

// Base paths - MODIFIED FOR TEST SERVER
define('AUTOMATION_DIR', __DIR__);
define('BIO_ROOT', dirname(__DIR__));
define('EXPORT_DIR', 'C:\\Users\\Administrator\\Desktop\\Attendance');
define('LOG_DIR', AUTOMATION_DIR . DIRECTORY_SEPARATOR . 'logs');
define('SUMMARY_LOG_DIR', 'C:\\Users\\Administrator\\Desktop\\Logs');
define('ZK_PROJECT_DIR', 'C:\\xampp\\htdocs\\ZK');
define('PYTHON_EXECUTABLE', 'C:\\Program Files\\Python311\\python.exe');

// Create directories if they don't exist
if (!file_exists(EXPORT_DIR)) {
    mkdir(EXPORT_DIR, 0755, true);
}
if (!file_exists(LOG_DIR)) {
    mkdir(LOG_DIR, 0755, true);
}
if (!file_exists(SUMMARY_LOG_DIR)) {
    mkdir(SUMMARY_LOG_DIR, 0755, true);
}

// =====================================================
// SQL SERVER DATABASE CONNECTIONS - DISABLED ON TEST SERVER
// =====================================================
// Note: No local SQL Server on test server

define('SQL_SERVER_PRIMARY', '');  // Disabled
define('SQL_DATABASE_PRIMARY', '');
define('SQL_USERNAME', '');
define('SQL_PASSWORD', '');
define('SQL_DATABASE_BACKUP', '');
define('SQL_SERVER_CROSSCHEX', '');
define('SQL_DATABASE_CROSSCHEX', '');
define('SQL_DATABASE_ATT2014', '');

// =====================================================
// ZKTIME SERVER CONNECTION (READ-ONLY Source)
// =====================================================
define('ZKTIME_SERVER', '192.168.0.23');
define('ZKTIME_DATABASE', 'att2000SQL23');
define('ZKTIME_UID', 'sa');
define('ZKTIME_PWD', 'sa');

// =====================================================
// ORACLE DATABASE CONNECTION (Destination)
// =====================================================

// Oracle connection settings - SAME AS PRODUCTION
define('ORACLE_HOST', 'localhost');
define('ORACLE_PORT', '1521');
define('ORACLE_SID', 'XE');
define('ORACLE_USERNAME', 'system');
define('ORACLE_PASSWORD', 'Me1c0m');
define('ORACLE_TABLE', 'ATTENDANCE_LOG');

// Oracle connection string (TNS format)
define('ORACLE_CONNECTION_STRING', 
    '(DESCRIPTION=(ADDRESS=(PROTOCOL=TCP)(HOST=' . ORACLE_HOST . ')(PORT=' . ORACLE_PORT . '))(CONNECT_DATA=(SERVICE_NAME=' . ORACLE_SID . ')))'
);

// =====================================================
// AUTOMATION SETTINGS
// =====================================================

define('SYNC_INTERVAL_MINUTES', 5);
define('INITIAL_SYNC_DAYS', 1);
define('LAST_SYNC_FILE', AUTOMATION_DIR . DIRECTORY_SEPARATOR . '.last_sync');

// =====================================================                                                                                    
// LOGGING SETTINGS
// =====================================================

define('LOG_LEVEL', 'INFO');
define('LOG_DATE_FORMAT', 'Y-m-d H:i:s');

/**
 * Write log message
 */
function writeLog($message, $level = 'INFO') {
    $logFile = LOG_DIR . DIRECTORY_SEPARATOR . 'pipeline_' . date('Y-m-d') . '.log';
    $timestamp = date(LOG_DATE_FORMAT);
    $logLine = "[$timestamp] [$level] $message" . PHP_EOL;
    file_put_contents($logFile, $logLine, FILE_APPEND | LOCK_EX);
    
    if (php_sapi_name() === 'cli') {
        echo $logLine;
    }
}

/**
 * Get PDO connection to primary SQL Server database
 * DISABLED on test server - returns null
 */
function getSqlServerConnection() {
    writeLog("SQL Server connection DISABLED on test server", 'WARNING');
    return null;
}

/**
 * Get PDO connection to CrossChex database
 * DISABLED on test server - returns null
 */
function getCrossChexConnection() {
    writeLog("CrossChex connection DISABLED on test server", 'WARNING');
    return null;
}

/**
 * Get PDO connection to ZKTime Server (192.168.0.23)
 */
function getZKTimeConnection() {
    try {
        $dsn = "odbc:Driver={ODBC Driver 17 for SQL Server};Server=" . ZKTIME_SERVER . ";Database=" . ZKTIME_DATABASE . ";UID=" . ZKTIME_UID . ";PWD=" . ZKTIME_PWD . ";";
        $conn = new PDO($dsn, null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
        ]);
        return $conn;
    } catch (PDOException $e) {
        writeLog("ZKTime Server connection failed: " . $e->getMessage(), 'ERROR');
        throw $e;
    }
}

/**
 * Get Oracle database connection
 */
function getOracleConnection() {
    if (!function_exists('oci_connect')) {
        writeLog("Oracle OCI8 extension not installed", 'ERROR');
        return false;
    }
    
    try {
        $conn = oci_connect(ORACLE_USERNAME, ORACLE_PASSWORD, ORACLE_CONNECTION_STRING);
        if (!$conn) {
            $e = oci_error();
            writeLog("Oracle connection failed: " . $e['message'], 'ERROR');
            return false;
        }
        return $conn;
    } catch (Exception $e) {
        writeLog("Oracle connection exception: " . $e->getMessage(), 'ERROR');
        return false;
    }
}

/**
 * Get or set last sync timestamp
 */
function getLastSyncTimestamp($newTimestamp = null) {
    if ($newTimestamp !== null) {
        file_put_contents(LAST_SYNC_FILE, $newTimestamp);
        return $newTimestamp;
    }
    
    if (file_exists(LAST_SYNC_FILE)) {
        return trim(file_get_contents(LAST_SYNC_FILE));
    }
    
    return date('Y-m-d H:i:s', strtotime('-' . INITIAL_SYNC_DAYS . ' days'));
}

/**
 * Generate a unique record checksum for duplicate prevention
 */
function generateRecordChecksum($record) {
    $data = implode('|', [
        $record['USERID'] ?? '',
        $record['checktime'] ?? $record['CheckTime'] ?? '',
        $record['MachineNumber'] ?? $record['SENSORID'] ?? ''
    ]);
    return md5($data);
}
?>
