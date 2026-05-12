<?php
/**
 *    Attendance Automation Configuration
 * 
 *  Central configuration file for the automated attendance data pipeline.
 * All database connections and settings are configured here.
 */

// Set timezone
date_default_timezone_set("Africa/Accra");

error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);

// Base paths
define('AUTOMATION_DIR', __DIR__);
define('BIO_ROOT', dirname(__DIR__));
define('EXPORT_DIR', 'C:\\Users\\Administrator\\Desktop\\Attendance');
define('LOG_DIR', AUTOMATION_DIR . DIRECTORY_SEPARATOR . 'logs');
define('SUMMARY_LOG_DIR', 'C:\\Users\\Administrator\\Desktop\\Logs');
$localVenv = BIO_ROOT . DIRECTORY_SEPARATOR . '.venv' . DIRECTORY_SEPARATOR . 'Scripts' . DIRECTORY_SEPARATOR . 'python.exe';
if (!defined('PYTHON_EXECUTABLE')) {
    define('PYTHON_EXECUTABLE', file_exists($localVenv) ? $localVenv : 'C:\\Program Files\\Python311\\python.exe');
}
if (!defined('PHP_EXECUTABLE')) {
    define('PHP_EXECUTABLE', 'C:\\xampp\\php\\php.exe');
}

// Create directories if they don't exist
if (!file_exists(EXPORT_DIR)) {
    mkdir(EXPORT_DIR, 0755, true);
}
// Define proper ATT directory for new specs
define('EXPORT_ATT_DIR', EXPORT_DIR . DIRECTORY_SEPARATOR . 'ATT');
if (!file_exists(EXPORT_ATT_DIR)) {
    mkdir(EXPORT_ATT_DIR, 0755, true);
}
if (!file_exists(LOG_DIR)) {
    mkdir(LOG_DIR, 0755, true);
}
if (!file_exists(SUMMARY_LOG_DIR)) {
    mkdir(SUMMARY_LOG_DIR, 0755, true);
}

// Local SQL Server Configurations Removed per User Request
// (Legacy constants removed)

// =====================================================
// ORACLE DATABASE CONNECTION (Destination)
// =====================================================

// Oracle connection settings - CONFIGURED
define('ORACLE_HOST', '192.168.0.20');
define('ORACLE_PORT', '1521');
define('ORACLE_SID', 'XE');
define('ORACLE_USERNAME', 'system');
define('ORACLE_PASSWORD', 'Me1c0m');
define('ORACLE_TABLE', 'ATTENDANCE_DATA');

// Oracle connection string (TNS format)
define('ORACLE_CONNECTION_STRING', 
    '(DESCRIPTION=(ADDRESS=(PROTOCOL=TCP)(HOST=' . ORACLE_HOST . ')(PORT=' . ORACLE_PORT . '))(CONNECT_DATA=(SERVICE_NAME=' . ORACLE_SID . ')))'
);

// =====================================================
// SERVER 23 SQL SERVER CONNECTION (Source)
// =====================================================
define('S23_SERVER', '192.168.0.23\\SQLEXPRESS');
define('S23_DB', 'att2000SQL23');
define('S23_USER', 'sa');
define('S23_PASS', 'sa');

// =====================================================
// AUTOMATION SETTINGS
// =====================================================

// Sync interval in minutes
define('SYNC_INTERVAL_MINUTES', 5);

// How many days back to sync (for initial sync)
define('INITIAL_SYNC_DAYS', 30);

// Last sync tracking file
define('LAST_SYNC_FILE', AUTOMATION_DIR . DIRECTORY_SEPARATOR . '.last_sync');

// =====================================================
// LOGGING SETTINGS
// =====================================================

define('LOG_LEVEL', 'INFO'); // DEBUG, INFO, WARNING, ERROR
define('LOG_DATE_FORMAT', 'Y-m-d H:i:s');

/**
 * Write log message
 * 
 * @param string $message Log message
 * @param string $level Log level (DEBUG, INFO, WARNING, ERROR)
 */
function writeLog($message, $level = 'INFO') {
    $logFile = LOG_DIR . DIRECTORY_SEPARATOR . 'pipeline_' . date('Y-m-d') . '.log';
    $timestamp = date(LOG_DATE_FORMAT);
    $logLine = "[$timestamp] [$level] $message" . PHP_EOL;
    file_put_contents($logFile, $logLine, FILE_APPEND | LOCK_EX);
    
    // Also echo for CLI execution
    if (php_sapi_name() === 'cli') {
        echo $logLine;
    }
}

/**
 * Dynamically set Oracle Environment for CLI
 */
function setOracleEnvironment() {
    // Environment setup enabled for both CLI and Web to ensure driver visibility
    
    $currentPath = getenv('PATH');
    $oraclePaths = [
        'C:\\oracle\\instantclient_12_1',
        'C:\\oracle\\instantclient_19_3',
        'C:\\instantclient_12_1',
        'C:\\instantclient'
    ];
    
    foreach ($oraclePaths as $path) {
        if (is_dir($path) && strpos($currentPath, $path) === false) {
            putenv("PATH=$path;" . $currentPath);
            break;
        }
    }
}

// Local SQL Connection functions removed.


/**
 * Get Oracle database connection
 * 
 * @return resource|false Oracle connection or false on failure
 */
function getOracleConnection() {
    setOracleEnvironment();
    
    if (!function_exists('oci_connect')) {
        // Try one more time to reload extension if possible (unlikely in PHP but good practice)
        writeLog("Oracle OCI8 extension not installed or could not be loaded in this environment (" . php_sapi_name() . ")", 'ERROR');
        return false;
    }
    
    try {
        $conn = oci_connect(ORACLE_USERNAME, ORACLE_PASSWORD, ORACLE_CONNECTION_STRING);
        if (!$conn) {
            $e = oci_error();
            $msg = "Oracle connection failed: " . ($e ? $e['message'] : "Unknown Error");
            writeLog($msg, 'ERROR');
            
            // Also log to the new backend debug log if it exists
            $debugLog = __DIR__ . '/logs/backend.log';
            if (is_dir(__DIR__ . '/logs')) {
                file_put_contents($debugLog, "[" . date('Y-m-d H:i:s') . "] [DB_ERROR] $msg\n", FILE_APPEND);
            }
            return false;
        }
        return $conn;
    } catch (Exception $e) {
        writeLog("Oracle connection exception: " . $e->getMessage(), 'ERROR');
        return false;
    }
}

/**
 * Get connection to Remote SQL Server (Server 23)
 * 
 * @return PDO|false PDO connection or false on failure
 */
function getS23Connection() {
    try {
        $connStr = "odbc:Driver={ODBC Driver 17 for SQL Server};Server=" . S23_SERVER . ";Database=" . S23_DB . ";UID=" . S23_USER . ";PWD=" . S23_PASS . ";MARS_Connection=Yes;";
        $conn = new PDO($connStr);
        $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        return $conn;
    } catch (Exception $e) {
        writeLog("Failed to connect to Server 23: " . $e->getMessage(), 'ERROR');
        return false;
    }
}
/**
 * Get or set last sync timestamp
 * 
 * @param string|null 
 * @return string 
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
 * Normalizes attendance date string to a standard format for checksum consistency.
 * Standard format: YYYY-MM-DD HH24:MI:SS
 * 
 * @param string $dateStr Input date string
 * @return string Normalized date string or original if invalid
 */
function normalizeAttendanceDate($dateStr) {
    if (empty($dateStr)) return '';
    $ts = strtotime($dateStr);
    if (!$ts) return trim($dateStr);
    return date('Y-m-d H:i:s', $ts);
}

/**
 * Generate a unique record checksum for duplicate prevention
 * UNIFIED STANDARD: MD5(Badge|NormalizedTime|DeviceNo|DeviceName|ExtraID)
 * 
 * @param string $badge Badge Number
 * @param string $name Employee Name (Not used in hash but kept for signature)
 * @param string $dateTime Pulse time
 * @param string|int $deviceNo Numeric Device ID
 * @param string $deviceName Device Alias
 * @param string|int $extraId Optional stable identifier (e.g. S23_RID) to handle identical raw punches
 * @return string MD5 checksum
 */
function generateRecordChecksum($badge, $name, $dateTime, $deviceNo, $deviceName, $extraId = '') {
    $cleanBadge = trim($badge);
    $normDate = normalizeAttendanceDate($dateTime);
    $cleanDeviceNo = trim($deviceNo);
    $cleanDeviceName = strtoupper(trim($deviceName));
    $cleanExtraId = trim((string)$extraId);
    
    // Hash includes all identifying punch data + optional row-level ID for 1:1 parity
    $rawString = "{$cleanBadge}|{$normDate}|{$cleanDeviceNo}|{$cleanDeviceName}|{$cleanExtraId}";
    return md5($rawString);
}
?>
