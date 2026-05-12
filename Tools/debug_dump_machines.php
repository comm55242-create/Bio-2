<?php
require_once __DIR__ . '/../config.php';
define('S23_SERVER', '192.168.0.23\\SQLEXPRESS');
define('S23_DB', 'att2000SQL23');
define('S23_USER', 'sa');
define('S23_PASS', 'sa');

$connStr = "odbc:Driver={ODBC Driver 17 for SQL Server};Server=" . S23_SERVER . ";Database=" . S23_DB . ";UID=" . S23_USER . ";PWD=" . S23_PASS . ";";
$db23 = new PDO($connStr);
$db23->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

$sql = "SELECT ID, MachineNumber, MachineAlias FROM Machines ORDER BY ID";
$stmt = $db23->query($sql);
echo "ID | Number | Alias\n";
echo "---|---|---\n";
while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    echo $row['ID'] . " | " . $row['MachineNumber'] . " | " . $row['MachineAlias'] . "\n";
}
