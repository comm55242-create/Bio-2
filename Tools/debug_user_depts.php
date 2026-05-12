<?php
require_once __DIR__ . '/../config.php';
define('S23_SERVER', '192.168.0.23\\SQLEXPRESS');
define('S23_DB', 'att2000SQL23');
define('S23_USER', 'sa');
define('S23_PASS', 'sa');

$connStr = "odbc:Driver={ODBC Driver 17 for SQL Server};Server=" . S23_SERVER . ";Database=" . S23_DB . ";UID=" . S23_USER . ";PWD=" . S23_PASS . ";";
$db23 = new PDO($connStr);
$db23->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

echo "User Info Sample for BOL and MHT users:\n";
$sql = "
    SELECT TOP 5 u.Badgenumber, u.Name, u.DEFAULTDEPTID, u.GROUPID, d.DEPTNAME
    FROM USERINFO u
    LEFT JOIN DEPARTMENTS d ON u.DEFAULTDEPTID = d.DEPTID
    WHERE u.Badgenumber IN ('31019', '139333')
";
$stmt = $db23->query($sql);
while($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    print_r($row);
}
