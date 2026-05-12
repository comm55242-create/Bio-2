<?php
require_once __DIR__ . '/../config.php';
define('S23_SERVER', '192.168.0.23\\SQLEXPRESS');
define('S23_DB', 'att2000SQL23');
define('S23_USER', 'sa');
define('S23_PASS', 'sa');

$connStr = "odbc:Driver={ODBC Driver 17 for SQL Server};Server=" . S23_SERVER . ";Database=" . S23_DB . ";UID=" . S23_USER . ";PWD=" . S23_PASS . ";";
$db23 = new PDO($connStr);
$db23->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

echo "--- UsersMachines Full Check ---\n";
try {
    $sql = "SELECT DISTINCT USERID FROM UsersMachines";
    $stmt = $db23->query($sql);
    $count = 0;
    while($row = $stmt->fetch(PDO::FETCH_ASSOC)) $count++;
    echo "Total unique users in UsersMachines: $count\n";
    
    $sql = "SELECT TOP 10 * FROM UsersMachines";
    $stmt = $db23->query($sql);
    while($row = $stmt->fetch(PDO::FETCH_ASSOC)) print_r($row);
} catch (Exception $e) { echo "Error: " . $e->getMessage() . "\n"; }

echo "\n--- UserACMachines Full Check ---\n";
try {
    $sql = "SELECT DISTINCT USERID FROM UserACMachines";
    $stmt = $db23->query($sql);
    $count = 0;
    while($row = $stmt->fetch(PDO::FETCH_ASSOC)) $count++;
    echo "Total unique users in UserACMachines: $count\n";

    $sql = "SELECT TOP 10 * FROM UserACMachines";
    $stmt = $db23->query($sql);
    while($row = $stmt->fetch(PDO::FETCH_ASSOC)) print_r($row);
} catch (Exception $e) { echo "Error: " . $e->getMessage() . "\n"; }
