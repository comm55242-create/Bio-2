<?php
require_once __DIR__ . '/../config.php';
define('S23_SERVER', '192.168.0.23\\SQLEXPRESS');
define('S23_DB', 'att2000SQL23');
define('S23_USER', 'sa');
define('S23_PASS', 'sa');

$connStr = "odbc:Driver={ODBC Driver 17 for SQL Server};Server=" . S23_SERVER . ";Database=" . S23_DB . ";UID=" . S23_USER . ";PWD=" . S23_PASS . ";";
$db23 = new PDO($connStr);
$db23->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

$patterns = ["%Mach%", "%Dev%", "%Alias%", "%Loc%"];
echo "Searching for mapping tables...\n";

foreach ($patterns as $p) {
    $sql = "SELECT TABLE_NAME FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_NAME LIKE '$p'";
    $stmt = $db23->query($sql);
    while($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        echo "Found: " . $row['TABLE_NAME'] . "\n";
    }
}
