<?php
require_once __DIR__ . '/../config.php';
define('S23_SERVER', '192.168.0.23\\SQLEXPRESS');
define('S23_DB', 'att2000SQL23');
define('S23_USER', 'sa');
define('S23_PASS', 'sa');

$connStr = "odbc:Driver={ODBC Driver 17 for SQL Server};Server=" . S23_SERVER . ";Database=" . S23_DB . ";UID=" . S23_USER . ";PWD=" . S23_PASS . ";";
$db23 = new PDO($connStr);
$db23->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

$aliases = "'HOV', 'FAR', 'MKL', 'GF', 'ADB', 'BOL', 'MHT', 'M06'";
echo "Machine Mapping in Server 23:\n";
$stmt = $db23->query("SELECT ID, MachineNumber, MachineAlias FROM Machines WHERE MachineAlias IN ($aliases)");
while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    echo "Alias: " . str_pad($row['MachineAlias'], 10) . " | ID: " . str_pad($row['ID'], 5) . " | MachineNumber: " . $row['MachineNumber'] . "\n";
}

echo "\nSample SENSORIDs in CHECKINOUT for these machines:\n";
foreach (explode(',', str_replace("'", "", $aliases)) as $alias) {
    $alias = trim($alias);
    $sql = "SELECT TOP 1 SENSORID FROM CHECKINOUT c INNER JOIN Machines m ON c.SENSORID = m.ID WHERE m.MachineAlias = '$alias'";
    $s = $db23->query($sql);
    $r = $s->fetch(PDO::FETCH_ASSOC);
    echo "Alias: " . str_pad($alias, 10) . " | Typical SENSORID (Joined on ID): " . ($r['SENSORID'] ?? 'N/A') . "\n";
}
