<?php
require_once __DIR__ . '/../config.php';
define('S23_SERVER', '192.168.0.23\\SQLEXPRESS');
define('S23_DB', 'att2000SQL23');
define('S23_USER', 'sa');
define('S23_PASS', 'sa');

$connStr = "odbc:Driver={ODBC Driver 17 for SQL Server};Server=" . S23_SERVER . ";Database=" . S23_DB . ";UID=" . S23_USER . ";PWD=" . S23_PASS . ";";
$db23 = new PDO($connStr);
$db23->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

$nums = ['10', '2', '1901', '64', '5', '1777'];
echo "Checking Badgenumbers in userinfo matching machine numbers...\n";

foreach ($nums as $n) {
    $sql = "SELECT USERID, Badgenumber, Name FROM userinfo WHERE Badgenumber = '$n'";
    $stmt = $db23->query($sql);
    while($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        echo "Match for $n: ";
        print_r($row);
    }
}
