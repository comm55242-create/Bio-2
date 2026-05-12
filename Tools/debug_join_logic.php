<?php
require_once __DIR__ . '/../config.php';
define('S23_SERVER', '192.168.0.23\\SQLEXPRESS');
define('S23_DB', 'att2000SQL23');
define('S23_USER', 'sa');
define('S23_PASS', 'sa');

$connStr = "odbc:Driver={ODBC Driver 17 for SQL Server};Server=" . S23_SERVER . ";Database=" . S23_DB . ";UID=" . S23_USER . ";PWD=" . S23_PASS . ";";
$db23 = new PDO($connStr);
$db23->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

$sql = "
    SELECT TOP 5 
        u.Badgenumber, 
        u.Name, 
        c.CheckTime, 
        c.SENSORID,
        m.ID as MachineID,
        m.MachineNumber, 
        m.MachineAlias 
    FROM userinfo u
    INNER JOIN checkinout c ON u.USERID = c.USERID 
    INNER JOIN Machines m ON c.SENSORID = m.ID 
    WHERE m.MachineAlias IN ('HOV', 'MKL', 'M06')
    ORDER BY c.CheckTime DESC
";

echo "DEBUG JOIN RESULTS:\n";
$stmt = $db23->query($sql);
while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    print_r($row);
}
echo "\n--- Testing SENSORID = MachineNumber join ---\n";
$sql2 = "
    SELECT TOP 5 
        u.Badgenumber, 
        u.Name, 
        c.CheckTime, 
        c.SENSORID,
        m.ID as MachineID,
        m.MachineNumber, 
        m.MachineAlias 
    FROM userinfo u
    INNER JOIN checkinout c ON u.USERID = c.USERID 
    INNER JOIN Machines m ON c.SENSORID = m.MachineNumber 
    WHERE m.MachineAlias IN ('HOV', 'MKL', 'M06')
    ORDER BY c.CheckTime DESC
";
$stmt2 = $db23->query($sql2);
while ($row = $stmt2->fetch(PDO::FETCH_ASSOC)) {
    print_r($row);
}
