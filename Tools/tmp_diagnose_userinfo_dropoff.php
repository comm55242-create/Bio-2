<?php
/**
 * Diagnose Server 23 dropoff from Userinfo Join
 */
require_once __DIR__ . '/../config.php';

$connStr = "odbc:Driver={ODBC Driver 17 for SQL Server};Server=192.168.0.23\\SQLEXPRESS;Database=att2000SQL23;UID=sa;PWD=sa;";
$db23 = new PDO($connStr);

$dateClause = "WHERE CheckTime >= '2025-12-21' AND CheckTime < '2026-03-18'";

// 1. Logs WITH Inner join on Userinfo
$sql1 = "
    SELECT COUNT(*) as CNT
    FROM userinfo u
    INNER JOIN checkinout c ON u.USERID = c.USERID
    WHERE c.CheckTime >= '2025-12-21' AND c.CheckTime < '2026-03-18'
";
$stmt1 = $db23->query($sql1);
$row1 = $stmt1->fetch(PDO::FETCH_ASSOC);
echo "1. Logs matching a Userinfo account: " . number_format($row1['CNT'] ?? 0) . "\n";

// 2. Logs WITHOUT userinfo (just checkinout)
$sql2 = "SELECT COUNT(*) as CNT FROM checkinout WHERE CheckTime >= '2025-12-21' AND CheckTime < '2026-03-18'";
$stmt2 = $db23->query($sql2);
$row2 = $stmt2->fetch(PDO::FETCH_ASSOC);
echo "2. Absolute Total logs on table: " . number_format($row2['CNT'] ?? 0) . "\n";

?>
