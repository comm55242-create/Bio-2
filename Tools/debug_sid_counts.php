<?php
require_once __DIR__ . '/../config.php';
define('S23_SERVER', '192.168.0.23\\SQLEXPRESS');
define('S23_DB', 'att2000SQL23');
define('S23_USER', 'sa');
define('S23_PASS', 'sa');

$connStr = "odbc:Driver={ODBC Driver 17 for SQL Server};Server=" . S23_SERVER . ";Database=" . S23_DB . ";UID=" . S23_USER . ";PWD=" . S23_PASS . ";";
$db23 = new PDO($connStr);
$db23->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

echo "Checking for SENSORID 1901 (M06 MachineNumber)...\n";
$sql = "SELECT COUNT(*) FROM CHECKINOUT WHERE SENSORID = '1901'";
$count = $db23->query($sql)->fetchColumn();
echo "Count: $count\n";

echo "\nChecking for SENSORID 10 (GF MachineNumber)...\n";
$sql = "SELECT COUNT(*) FROM CHECKINOUT WHERE SENSORID = '10'";
$count = $db23->query($sql)->fetchColumn();
echo "Count: $count\n";

echo "\nChecking for SENSORID 88 (M06 ID / KCS MachineNumber)...\n";
$sql = "SELECT COUNT(*) FROM CHECKINOUT WHERE SENSORID = '88'";
$count = $db23->query($sql)->fetchColumn();
echo "Count: $count\n";
