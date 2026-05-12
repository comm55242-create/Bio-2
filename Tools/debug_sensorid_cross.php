<?php
require_once __DIR__ . '/../config.php';
define('S23_SERVER', '192.168.0.23\\SQLEXPRESS');
define('S23_DB', 'att2000SQL23');
define('S23_USER', 'sa');
define('S23_PASS', 'sa');

$connStr = "odbc:Driver={ODBC Driver 17 for SQL Server};Server=" . S23_SERVER . ";Database=" . S23_DB . ";UID=" . S23_USER . ";PWD=" . S23_PASS . ";";
$db23 = new PDO($connStr);
$db23->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

echo "--- RAW LOGS AUDIT ---\n";

// User H664
$badge1 = '327651'; 
echo "User H664 (Badge $badge1):\n";
$sql = "SELECT TOP 3 c.SENSORID FROM CHECKINOUT c JOIN USERINFO u ON c.USERID = u.USERID WHERE u.Badgenumber = '$badge1' ORDER BY c.CheckTime DESC";
$stmt = $db23->query($sql);
while($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    echo "  SENSORID: " . $row['SENSORID'] . "\n";
}

// User BMR001 (M06 user)
$badge2 = '1731';
echo "\nUser BMR001 (Badge $badge2):\n";
$sql = "SELECT TOP 3 c.SENSORID FROM CHECKINOUT c JOIN USERINFO u ON c.USERID = u.USERID WHERE u.Badgenumber = '$badge2' ORDER BY c.CheckTime DESC";
$stmt = $db23->query($sql);
while($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    echo "  SENSORID: " . $row['SENSORID'] . "\n";
}

echo "\n--- MACHINES MAPPING CHECK ---\n";
// ID 10 vs MachineNumber 10
$sql = "SELECT ID, MachineNumber, MachineAlias FROM Machines WHERE ID = 10 OR MachineNumber = 10 OR ID = 88 OR MachineNumber = 88";
$stmt = $db23->query($sql);
while($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    print_r($row);
}
