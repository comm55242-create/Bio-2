<?php
require_once __DIR__ . '/../config.php';
define('S23_SERVER', '192.168.0.23\\SQLEXPRESS');
define('S23_DB', 'att2000SQL23');
define('S23_USER', 'sa');
define('S23_PASS', 'sa');

$connStr = "odbc:Driver={ODBC Driver 17 for SQL Server};Server=" . S23_SERVER . ";Database=" . S23_DB . ";UID=" . S23_USER . ";PWD=" . S23_PASS . ";";
$db23 = new PDO($connStr);
$db23->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

echo "--- MAPPING AUDIT FOR PIPELINE ---\n";
// Load ID-to-Alias
$idMap = [];
$numMap = [];
$stmt = $db23->query("SELECT ID, MachineNumber, MachineAlias FROM Machines");
while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    $idMap[$row['ID']] = $row['MachineAlias'];
    $numMap[$row['MachineNumber']] = $row['MachineAlias'];
}

$testSIDs = ['10', '2', '88', '64', '5', '82'];
echo "SID | MatchByNum | MatchByID | Recommendation\n";
foreach ($testSIDs as $sid) {
    echo "$sid | " . ($numMap[$sid] ?? '-') . " | " . ($idMap[$sid] ?? '-') . " | ";
    if ($sid == '10') echo "H664 should be GF (Num)";
    if ($sid == '88') echo "M06 should be M06 (ID)";
    if ($sid == '2') echo "H664 should be IT (Num)";
    echo "\n";
}
