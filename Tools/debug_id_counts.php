<?php
require_once __DIR__ . '/../config.php';
define('S23_SERVER', '192.168.0.23\\SQLEXPRESS');
define('S23_DB', 'att2000SQL23');
define('S23_USER', 'sa');
define('S23_PASS', 'sa');

$connStr = "odbc:Driver={ODBC Driver 17 for SQL Server};Server=" . S23_SERVER . ";Database=" . S23_DB . ";UID=" . S23_USER . ";PWD=" . S23_PASS . ";";
$db23 = new PDO($connStr);
$db23->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

$ids = ['1', '84', '23', '2', '82', '5'];
echo "Checking SENSORID counts for Machine IDs...\n";

foreach ($ids as $id) {
    $sql = "SELECT COUNT(*) FROM CHECKINOUT WHERE SENSORID = '$id'";
    $count = $db23->query($sql)->fetchColumn();
    // Get corresponding Alias for this ID
    $alias = $db23->query("SELECT MachineAlias FROM Machines WHERE ID = $id")->fetchColumn();
    echo "ID $id ($alias) -> SID Count: $count\n";
}
