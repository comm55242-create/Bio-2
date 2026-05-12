<?php
require_once __DIR__ . '/../config.php';
define('S23_SERVER', '192.168.0.23\\SQLEXPRESS');
define('S23_DB', 'att2000SQL23');
define('S23_USER', 'sa');
define('S23_PASS', 'sa');

$connStr = "odbc:Driver={ODBC Driver 17 for SQL Server};Server=" . S23_SERVER . ";Database=" . S23_DB . ";UID=" . S23_USER . ";PWD=" . S23_PASS . ";";
$db23 = new PDO($connStr);
$db23->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

$badge = 'EADW326';
echo "Searching for Badge $badge or similar...\n";
$sql = "SELECT TOP 5 USERID, Badgenumber, Name FROM userinfo WHERE Badgenumber LIKE '%$badge%' OR Name LIKE '%$badge%'";
$stmt = $db23->query($sql);
while($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    print_r($row);
    
    echo "Logs for this User:\n";
    $logSql = "SELECT TOP 5 CheckTime, SENSORID FROM CHECKINOUT WHERE USERID = " . $row['USERID'] . " ORDER BY CheckTime DESC";
    $logStmt = $db23->query($logSql);
    while($logRow = $logStmt->fetch(PDO::FETCH_ASSOC)) {
        print_r($logRow);
    }
}

echo "\nLatest logs for MKL (ID=3):\n";
$sql = "SELECT TOP 5 USERID, CheckTime, SENSORID FROM CHECKINOUT WHERE SENSORID = 3 ORDER BY CheckTime DESC";
$stmt = $db23->query($sql);
while($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    print_r($row);
}
