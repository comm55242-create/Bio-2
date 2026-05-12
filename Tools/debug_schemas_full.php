<?php
require_once __DIR__ . '/../config.php';
define('S23_SERVER', '192.168.0.23\\SQLEXPRESS');
define('S23_DB', 'att2000SQL23');
define('S23_USER', 'sa');
define('S23_PASS', 'sa');

$connStr = "odbc:Driver={ODBC Driver 17 for SQL Server};Server=" . S23_SERVER . ";Database=" . S23_DB . ";UID=" . S23_USER . ";PWD=" . S23_PASS . ";";
$db23 = new PDO($connStr);
$db23->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

function printColumns($db, $table) {
    echo "--- TABLE: $table ---\n";
    $sql = "SELECT COLUMN_NAME, DATA_TYPE FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_NAME = '$table'";
    $stmt = $db->query($sql);
    while($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        echo $row['COLUMN_NAME'] . " (" . $row['DATA_TYPE'] . ")\n";
    }
    echo "\n";
}

printColumns($db23, 'USERINFO');
printColumns($db23, 'CHECKINOUT');
printColumns($db23, 'Machines');
