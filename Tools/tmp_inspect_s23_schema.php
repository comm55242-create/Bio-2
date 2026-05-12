<?php
/**
 * inspect_server23.php
 * 
 * Diagnostic to test connection to Server 23 and list columns 
 * for USERINFO and MACHINES tables to verify layout.
 */

define('REMOTE_SERVER', '192.168.0.23\\SQLEXPRESS');
define('REMOTE_DB', 'att2000SQL23');
define('REMOTE_USER', 'sa');
define('REMOTE_PASS', 'sa');

echo "Connecting to Server 23 (" . REMOTE_SERVER . ")...\n";

try {
    $connStr = "odbc:Driver={ODBC Driver 17 for SQL Server};Server=" . REMOTE_SERVER . ";Database=" . REMOTE_DB . ";UID=" . REMOTE_USER . ";PWD=" . REMOTE_PASS . ";";
    $db = new PDO($connStr);
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    echo "✅ Connected to SQL Server 23!\n\n";

    $tables = ['userinfo', 'Machines'];
    
    foreach ($tables as $table) {
        echo "=== Columns for $table ===\n";
        // Query to get columns in SQL Server
        $sql = "SELECT COLUMN_NAME, DATA_TYPE, CHARACTER_MAXIMUM_LENGTH 
                FROM INFORMATION_SCHEMA.COLUMNS 
                WHERE TABLE_NAME = :t";
        $stmt = $db->prepare($sql);
        $stmt->execute([':t' => $table]);
        $found = false;
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            printf("%-20s %-15s %-5s\n", 
                $row['COLUMN_NAME'], 
                $row['DATA_TYPE'], 
                $row['CHARACTER_MAXIMUM_LENGTH'] ?? 'N/A'
            );
            $found = true;
        }
        if (!$found) echo "Table not found or no columns.\n";
        echo "\n";
    }

} catch (Exception $e) {
    echo "❌ Connection failed: " . $e->getMessage() . "\n";
}
