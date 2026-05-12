<?php
require_once __DIR__ . '/../config.php';
define('S23_SERVER', '192.168.0.23\\SQLEXPRESS');
define('S23_DB', 'att2000SQL23');
define('S23_USER', 'sa');
define('S23_PASS', 'sa');

$connStr = "odbc:Driver={ODBC Driver 17 for SQL Server};Server=" . S23_SERVER . ";Database=" . S23_DB . ";UID=" . S23_USER . ";PWD=" . S23_PASS . ";";
$db23 = new PDO($connStr);
$db23->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

$cases = ['MHT', 'HOV', 'M06'];
foreach ($cases as $alias) {
    echo "--- Checking Records for $alias ---\n";
    $sql = "SELECT TOP 1 c.SENSORID, m.ID, m.MachineNumber, m.MachineAlias 
            FROM CHECKINOUT c 
            INNER JOIN Machines m ON c.SENSORID = m.ID 
            WHERE m.MachineAlias = '$alias'";
    $stmt = $db23->query($sql);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($row) {
        print_r($row);
    } else {
        echo "No joined records found for $alias using c.SENSORID = m.ID\n";
        
        echo "Trying SENSORID = m.MachineNumber...\n";
        $sql2 = "SELECT TOP 1 c.SENSORID, m.ID, m.MachineNumber, m.MachineAlias 
                 FROM CHECKINOUT c 
                 INNER JOIN Machines m ON c.SENSORID = m.MachineNumber
                 WHERE m.MachineAlias = '$alias'";
        $stmt2 = $db23->query($sql2);
        $row2 = $stmt2->fetch(PDO::FETCH_ASSOC);
        if ($row2) {
            echo "MATCHED using MachineNumber join!\n";
            print_r($row2);
        } else {
            echo "Still no match for $alias.\n";
        }
    }
}
