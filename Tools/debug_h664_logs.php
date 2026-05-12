<?php
require_once __DIR__ . '/../config.php';
define('S23_SERVER', '192.168.0.23\\SQLEXPRESS');
define('S23_DB', 'att2000SQL23');
define('S23_USER', 'sa');
define('S23_PASS', 'sa');

$connStr = "odbc:Driver={ODBC Driver 17 for SQL Server};Server=" . S23_SERVER . ";Database=" . S23_DB . ";UID=" . S23_USER . ";PWD=" . S23_PASS . ";";
$db23 = new PDO($connStr);
$db23->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

$badge = '327651'; // H664
echo "All unique (SENSORID, Name) for Badge $badge (H664):\n";
$sql = "
    SELECT DISTINCT c.SENSORID, u.Name
    FROM CHECKINOUT c 
    INNER JOIN USERINFO u ON c.USERID = u.USERID 
    WHERE u.Badgenumber = '$badge'
";
$stmt = $db23->query($sql);
while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    print_r($row);
}

echo "\nLatest logs for H664:\n";
$sql = "
    SELECT TOP 10 c.CheckTime, c.SENSORID
    FROM CHECKINOUT c 
    INNER JOIN USERINFO u ON c.USERID = u.USERID 
    WHERE u.Badgenumber = '$badge'
    ORDER BY c.CheckTime DESC
";
$stmt = $db23->query($sql);
while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    print_r($row);
}
