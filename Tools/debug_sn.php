<?php
require_once __DIR__ . '/../config.php';
define('S23_SERVER', '192.168.0.23\\SQLEXPRESS');
define('S23_DB', 'att2000SQL23');
define('S23_USER', 'sa');
define('S23_PASS', 'sa');

$connStr = "odbc:Driver={ODBC Driver 17 for SQL Server};Server=" . S23_SERVER . ";Database=" . S23_DB . ";UID=" . S23_USER . ";PWD=" . S23_PASS . ";";
$db23 = new PDO($connStr);
$db23->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

echo "--- CHECKINOUT SN Check ---\n";
$sql = "SELECT TOP 10 SENSORID, sn FROM CHECKINOUT WHERE sn IS NOT NULL AND sn <> ''";
$stmt = $db23->query($sql);
$found = false;
while($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    $found = true;
    print_r($row);
}
if(!$found) echo "No SN found in CHECKINOUT.\n";

echo "\n--- Machines SN Check ---\n";
$sql = "SELECT ID, MachineAlias, sn FROM Machines WHERE sn IS NOT NULL AND sn <> ''";
$stmt = $db23->query($sql);
$found = false;
while($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    $found = true;
    print_r($row);
}
if(!$found) echo "No SN found in Machines.\n";
