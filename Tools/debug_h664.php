<?php
require_once __DIR__ . '/../config.php';
define('S23_SERVER', '192.168.0.23\\SQLEXPRESS');
define('S23_DB', 'att2000SQL23');
define('S23_USER', 'sa');
define('S23_PASS', 'sa');

$connStr = "odbc:Driver={ODBC Driver 17 for SQL Server};Server=" . S23_SERVER . ";Database=" . S23_DB . ";UID=" . S23_USER . ";PWD=" . S23_PASS . ";";
$db23 = new PDO($connStr);
$db23->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

$target = 'H664';
echo "Searching for '$target' in userinfo...\n";

$sql = "SELECT USERID, Badgenumber, Name FROM USERINFO WHERE Badgenumber LIKE '%$target%' OR Name LIKE '%$target%'";
$stmt = $db23->query($sql);
$found = false;
while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    $found = true;
    print_r($row);
    
    echo "Logs for USERID " . $row['USERID'] . " (Badge: " . $row['Badgenumber'] . "):\n";
    $sqlLogs = "
        SELECT TOP 5 c.CheckTime, c.SENSORID, m.MachineNumber, m.MachineAlias 
        FROM CHECKINOUT c
        LEFT JOIN Machines m ON c.SENSORID = m.ID
        WHERE c.USERID = " . $row['USERID'] . "
        ORDER BY c.CheckTime DESC
    ";
    $stmtLogs = $db23->query($sqlLogs);
    while ($log = $stmtLogs->fetch(PDO::FETCH_ASSOC)) {
        print_r($log);
    }
}

if (!$found) {
    echo "No user found matching '$target'.\n";
}
