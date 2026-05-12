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
    SELECT TOP 10 
        u.Badgenumber, 
        u.Name, 
        c.CheckTime, 
        m.MachineNumber, 
        m.MachineAlias 
    FROM userinfo u
    INNER JOIN checkinout c ON u.USERID = c.USERID 
    INNER JOIN Machines m ON c.SENSORID = m.ID 
    WHERE c.CheckTime >= '2026-03-09' AND c.CheckTime < '2026-03-10'
    ORDER BY c.CheckTime DESC
";

echo "--- SAMPLE DATA FETCHED FROM SERVER 23 (TARGET LOGIC) ---\n";
echo "Format: Badge | Name | CheckTime | MachineNo | Alias\n";
echo "--------------------------------------------------------\n";
$stmt = $db23->query($sql);
while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    echo str_pad($row['Badgenumber'], 10) . " | " . 
         str_pad(substr($row['Name'], 0, 20), 20) . " | " . 
         $row['CheckTime'] . " | " . 
         str_pad($row['MachineNumber'], 6) . " | " . 
         $row['MachineAlias'] . "\n";
}
