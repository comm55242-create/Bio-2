<?php
/**
 * Connect to ZKTime server at 192.168.0.23 with sa/sa
 */

echo "=== Connecting to ZKTime Server 192.168.0.23 ===\n\n";

$server = "192.168.0.23";
$uid = "sa";
$pwd = "sa";

try {
    $connStr = "odbc:Driver={ODBC Driver 17 for SQL Server};Server=$server;UID=$uid;PWD=$pwd;";
    $conn = new PDO($connStr);
    $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    echo "CONNECTED successfully!\n\n";
    
    // List databases
    echo "=== Available Databases ===\n";
    $stmt = $conn->query("SELECT name FROM sys.databases WHERE name NOT IN ('master', 'tempdb', 'model', 'msdb') ORDER BY name");
    $databases = $stmt->fetchAll(PDO::FETCH_COLUMN);
    foreach ($databases as $db) {
        echo "  - $db\n";
    }
    
    // Check each database for attendance tables
    echo "\n=== Checking for Attendance Tables ===\n";
    foreach ($databases as $db) {
        try {
            $conn->exec("USE [$db]");
            $stmt = $conn->query("SELECT TABLE_NAME FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_NAME LIKE '%CHECKIN%' OR TABLE_NAME LIKE '%attend%' OR TABLE_NAME LIKE '%log%'");
            $tables = $stmt->fetchAll(PDO::FETCH_COLUMN);
            if (count($tables) > 0) {
                echo "\n$db:\n";
                foreach ($tables as $t) {
                    echo "  - $t\n";
                }
            }
        } catch (Exception $e) {
            // Skip databases we can't access
        }
    }
    
} catch (Exception $e) {
    echo "Connection FAILED: " . $e->getMessage() . "\n";
}
?>
