<?php
require_once __DIR__ . '/../config.php';
define('S23_SERVER', '192.168.0.23\\SQLEXPRESS');
define('S23_DB', 'att2000SQL23');
define('S23_USER', 'sa');
define('S23_PASS', 'sa');

$connStr = "odbc:Driver={ODBC Driver 17 for SQL Server};Server=" . S23_SERVER . ";Database=" . S23_DB . ";UID=" . S23_USER . ";PWD=" . S23_PASS . ";";
$db23 = new PDO($connStr);
$db23->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

$sql = "SELECT DISTINCT SENSORID FROM CHECKINOUT";
$stmt = $db23->query($sql);
$sids = $stmt->fetchAll(PDO::FETCH_COLUMN);

echo "SENSORID | MatchByID | MatchByNum | Recommendation\n";
echo "---|---|---|---\n";

foreach ($sids as $sid) {
    if (!is_numeric($sid)) continue;
    $sidInt = (int)$sid;
    
    $idMatch = $db23->query("SELECT MachineAlias FROM Machines WHERE ID = $sidInt")->fetchColumn();
    $numMatch = $db23->query("SELECT MachineAlias FROM Machines WHERE MachineNumber = $sidInt")->fetchColumn();
    
    if ($idMatch || $numMatch) {
         echo "$sid | " . ($idMatch ?: '-') . " | " . ($numMatch ?: '-') . " | ";
         
         if ($idMatch && $numMatch && $idMatch != $numMatch) {
             echo "CONFLICT!";
         } elseif ($idMatch && $numMatch) {
             echo "Perfect Match";
         } else {
             echo "Single Match";
         }
         echo "\n";
    }
}
