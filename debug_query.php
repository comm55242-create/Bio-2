<?php
require_once 'config.php';
$badge = 'h684';
$db = getS23Connection();
if (!$db) die("Connection Failed");

$t1 = microtime(true);
$stmt = $db->query("SELECT USERID, Name FROM userinfo WHERE Badgenumber = '$badge'");
$user = $stmt->fetch(PDO::FETCH_ASSOC);
$t2 = microtime(true);

echo "User Lookup: " . ($t2 - $t1) . "s\n";
if (!$user) die("User Not Found");

echo "UserID: " . $user['USERID'] . " | Name: " . $user['Name'] . "\n";

$uid = $user['USERID'];
$t3 = microtime(true);
$stmt = $db->query("SELECT COUNT(*) as cnt FROM checkinout WHERE USERID = $uid");
$count = $stmt->fetch(PDO::FETCH_ASSOC);
$t4 = microtime(true);

echo "Record Count: " . $count['cnt'] . "\n";
echo "Count Query: " . ($t4 - $t3) . "s\n";
?>
