<?php
require_once __DIR__ . '/../config.php';
define('S23_SERVER', '192.168.0.23\\SQLEXPRESS');
define('S23_DB', 'att2000SQL23');
define('S23_USER', 'sa');
define('S23_PASS', 'sa');

$connStr = "odbc:Driver={ODBC Driver 17 for SQL Server};Server=" . S23_SERVER . ";Database=" . S23_DB . ";UID=" . S23_USER . ";PWD=" . S23_PASS . ";";
$db23 = new PDO($connStr);
$db23->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

echo "--- UsersMachines Sample ---\n";
try {
    $sql = "SELECT TOP 5 * FROM UsersMachines";
    $stmt = $db23->query($sql);
    while($row = $stmt->fetch(PDO::FETCH_ASSOC)) print_r($row);
} catch (Exception $e) { echo "UsersMachines Error: " . $e->getMessage() . "\n"; }

echo "\n--- UserACMachines Sample ---\n";
try {
    $sql = "SELECT TOP 5 * FROM UserACMachines";
    $stmt = $db23->query($sql);
    while($row = $stmt->fetch(PDO::FETCH_ASSOC)) print_r($row);
} catch (Exception $e) { echo "UserACMachines Error: " . $e->getMessage() . "\n"; }

echo "\n--- Mapping for H664 (Badge 327651, USERID 24831) ---\n";
$uid = 24831;
$sql = "SELECT * FROM UsersMachines WHERE USERID = $uid";
$stmt = $db23->query($sql);
while($row = $stmt->fetch(PDO::FETCH_ASSOC)) print_r($row);

$sql = "SELECT * FROM UserACMachines WHERE USERID = $uid";
$stmt = $db23->query($sql);
while($row = $stmt->fetch(PDO::FETCH_ASSOC)) print_r($row);
