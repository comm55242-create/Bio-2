<?php
/**
 * Device Info Query
 */
error_reporting(E_ALL);
ini_set('display_errors', 1);

echo "=== Querying Device Info ===\n\n";

try {
    $conn = new PDO(
        "odbc:Driver={SQL Server};Server=192.168.0.23\\SQLEXPRESS;Database=att2000SQL1;",
        'sa', 'sa',
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );
    
    // Get columns
    $sql = $conn->query("SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_NAME = 'Machines' ORDER BY ORDINAL_POSITION");
    echo "Columns in Machines table:\n";
    $cols = [];
    while ($row = $sql->fetch(PDO::FETCH_ASSOC)) {
        $cols[] = $row['COLUMN_NAME'];
        echo "  - " . $row['COLUMN_NAME'] . "\n";
    }
    
    // Get sample device
    echo "\n\nSample device data:\n";
    // Get ALL devices
    echo "\n\nSample device data:\n";
    $sql = $conn->query("SELECT MachineNumber, MachineAlias FROM Machines WHERE MachineAlias IS NOT NULL ORDER BY MachineNumber");
    
    while ($device = $sql->fetch(PDO::FETCH_ASSOC)) {
        echo "\n--- Device: " . ($device['MachineAlias'] ?? 'Unknown') . " ---\n";
        foreach ($device as $col => $val) {
            if ($val !== null && $val !== '') {
                echo "  $col: $val\n";
            }
        }
    }
    
} catch (Exception $e) {
    echo "Error: " . $e->getMessage() . "\n";
}
?>
