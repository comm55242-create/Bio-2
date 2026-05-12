<?php
require_once __DIR__ . '/../config.php';


// BYPASS Config check for Debugging
$host = '192.168.0.23';
$db = 'att2000SQL23';
$user = 'sa';
$pass = 'sa';

try {
    $conn = new PDO("odbc:Driver={ODBC Driver 17 for SQL Server};Server=$host;Database=$db;UID=$user;PWD=$pass;");
    $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    echo "Connected to SQL Server (Hardcoded Bypass).\n";
} catch (Exception $e) {
    die("Connection Failed: " . $e->getMessage());
}


echo "=== USERINFO Table Schema ===\n";
$stmt = $conn->query("
    SELECT COLUMN_NAME, DATA_TYPE 
    FROM INFORMATION_SCHEMA.COLUMNS 
    WHERE TABLE_NAME = 'USERINFO'
    ORDER BY ORDINAL_POSITION
");
while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    echo "  " . $row['COLUMN_NAME'] . " (" . $row['DATA_TYPE'] . ")\n";
}

echo "\n=== Sample USERINFO Row (all columns) ===\n";
$stmt = $conn->query("SELECT TOP 1 * FROM USERINFO");
$row = $stmt->fetch(PDO::FETCH_ASSOC);
foreach ($row as $col => $val) {
    echo "  $col = '$val'\n";
}

echo "\n=== Check for device IDs in different columns ===\n";

$deviceIds = ['24831', '327651'];
echo "\n=== Investigating H664 Mismatch ===\n";
foreach ($deviceIds as $id) {
    // Check USERID
    $stmt = $conn->prepare("SELECT USERID, Badgenumber, Name FROM USERINFO WHERE USERID = ?");
    $stmt->execute([$id]);
    $r = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($r) {
        echo "  [USERID MATCH] ID '$id' found: Name='{$r['Name']}', Badge='{$r['Badgenumber']}'\n";
    } else {
        echo "  [USERID FAIL]  ID '$id' NOT found as USERID.\n";
    }

    // Check BADGENUMBER
    $stmt = $conn->prepare("SELECT USERID, Badgenumber, Name FROM USERINFO WHERE Badgenumber = ?");
    $stmt->execute([$id]);
    $r = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($r) {
        echo "  [BADGE MATCH]  ID '$id' found as BADGE: Name='{$r['Name']}', UserID='{$r['USERID']}'\n";
    }
}

?>
