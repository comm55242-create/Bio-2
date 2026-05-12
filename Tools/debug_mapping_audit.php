<?php
require_once __DIR__ . '/../config.php';
define('S23_SERVER', '192.168.0.23\\SQLEXPRESS');
define('S23_DB', 'att2000SQL23');
define('S23_USER', 'sa');
define('S23_PASS', 'sa');

$connStr = "odbc:Driver={ODBC Driver 17 for SQL Server};Server=" . S23_SERVER . ";Database=" . S23_DB . ";UID=" . S23_USER . ";PWD=" . S23_PASS . ";";
$db23 = new PDO($connStr);
$db23->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

echo "--- MACHINE MAPPING AUDIT (FROM SERVER 23 TABLE) ---\n";
$sql = "SELECT ID, MachineNumber, MachineAlias FROM Machines ORDER BY MachineAlias";
$stmt = $db23->query($sql);
$mapping = [];
while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    $mapping[$row['ID']] = ['num' => $row['MachineNumber'], 'alias' => $row['MachineAlias']];
    echo "ID: " . str_pad($row['ID'], 5) . " | Number: " . str_pad($row['MachineNumber'], 6) . " | Alias: " . $row['MachineAlias'] . "\n";
}

echo "\n--- SAMPLE DATA FROM JOIN (u + c + m JOIN ON SENSORID = m.ID) ---\n";
$sql = "
    SELECT TOP 5 
        u.Badgenumber, 
        u.Name, 
        c.CheckTime, 
        m.MachineNumber, 
        m.MachineAlias 
    FROM userinfo u
    INNER JOIN checkinout c ON u.USERID = c.USERID 
    INNER JOIN Machines m ON c.SENSORID = m.ID 
    WHERE m.MachineAlias IN ('HOV', 'MKL', 'M06', 'GF', 'IT')
    ORDER BY c.CheckTime DESC
";
$stmt = $db23->query($sql);
while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    echo "Badge: " . str_pad($row['Badgenumber'], 10) . " | Name: " . substr($row['Name'], 0, 15) . " | MachineNumber: " . str_pad($row['MachineNumber'], 6) . " | Alias: " . $row['MachineAlias'] . "\n";
}
