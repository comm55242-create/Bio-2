<?php
require_once __DIR__ . '/config.php';

try {
    echo "--- Server 23 Mapping Debug ---\n";
    $connStr = "odbc:Driver={ODBC Driver 17 for SQL Server};Server=" . S23_SERVER . ";Database=" . S23_DB . ";UID=" . S23_USER . ";PWD=" . S23_PASS . ";";
    $db = new PDO($connStr);
    
    echo "1. Sample from Machines:\n";
    $q = $db->query("SELECT TOP 5 ID, MachineNumber, MachineAlias, IP FROM Machines");
    print_r($q->fetchAll(PDO::FETCH_ASSOC));
    
    echo "\n2. Sample from CHECKINOUT (Logs):\n";
    $q2 = $db->query("SELECT TOP 5 USERID, CHECKTIME, SENSORID FROM CHECKINOUT ORDER BY CHECKTIME DESC");
    print_r($q2->fetchAll(PDO::FETCH_ASSOC));
    
    echo "\n3. Checking for SENSORID vs ID matches:\n";
    $q3 = $db->query("
        SELECT TOP 5 c.SENSORID, m.ID, m.MachineNumber, m.MachineAlias
        FROM CHECKINOUT c
        LEFT JOIN Machines m ON c.SENSORID = m.ID
        ORDER BY c.CHECKTIME DESC
    ");
    echo "Join on ID:\n";
    print_r($q3->fetchAll(PDO::FETCH_ASSOC));

    $q4 = $db->query("
        SELECT TOP 5 c.SENSORID, m.ID, m.MachineNumber, m.MachineAlias
        FROM CHECKINOUT c
        LEFT JOIN Machines m ON c.SENSORID = m.MachineNumber
        ORDER BY c.CHECKTIME DESC
    ");
    echo "Join on MachineNumber:\n";
    print_r($q4->fetchAll(PDO::FETCH_ASSOC));

} catch (Exception $e) {
    echo "Error: " . $e->getMessage();
}
?>
