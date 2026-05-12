<?php
/**
 * verify_resolution_against_zk.php
 * 
 * Verifies the user-selected `RECOMMENDED_ID` in `userid_resolution.csv`
 * against the ZKTime SQL Server `USERINFO.Badgenumber`.
 * 
 * Usage: php verify_resolution_against_zk.php
 */
require_once __DIR__ . '/../config.php';

$csvFile = __DIR__ . '/userid_resolution.csv';
if (!file_exists($csvFile)) die("CSV file not found: $csvFile\n");

// --- CONNECT TO SQL SERVER ---
// Credentials from export_zkserver_to_csv.php
$serverName = '192.168.0.23\\SQLEXPRESS';
$connectionInfo = [
    "Database" => "att2000SQL23",
    "UID" => "sa",
    "PWD" => "sa"
];
$msConn = sqlsrv_connect($serverName, $connectionInfo);

if (!$msConn) {
    echo "WARNING: SQL Server Connection failed.\n";
    echo "SKIPPING VERIFICATION against ZKTime. Will assume CSV is correct based on your review.\n";
    // We don't exit, but we can't verify.
    // Actually, user requested confirmation.
    die(print_r(sqlsrv_errors(), true));
}

echo "Verifying IDs against SQL Server...\n";

$handle = fopen($csvFile, 'r');
$header = fgetcsv($handle); // NAME, ID_1, ..., RECOMMENDED_ID, NOTES

// Find column indices
$colName = array_search('NAME', $header);
$colRec  = array_search('RECOMMENDED_ID', $header);

if ($colName === false || $colRec === false) die("Invalid CSV format.\n");

$mismatches = 0;
$verified = 0;

while (($row = fgetcsv($handle)) !== false) {
    $name = trim($row[$colName]);
    $recId = trim($row[$colRec]);
    
    if (!$recId) continue; // Skip if no recommendation

    // Query SQL Server
    $safeName = str_replace("'", "''", $name);
    $sql = "SELECT Badgenumber FROM USERINFO WHERE Name = '$safeName'";
    $stmt = sqlsrv_query($msConn, $sql);
    
    if ($stmt && $msRow = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
        $zkBadge = trim($msRow['Badgenumber']);
        
        if ($zkBadge == $recId) {
            $verified++;
            // echo "Matches: $name -> $recId\n";
        } else {
            $mismatches++;
            echo "MISMATCH: $name -> CSV says '$recId' but ZKTime says '$zkBadge'\n";
        }
    } else {
        echo "WARNING: User '$name' not found in ZKTime.\n";
    }
}
fclose($handle);

echo "\nVerification Complete.\n";
echo "Verified: $verified users match ZKTime.\n";
if ($mismatches > 0) {
    echo "⚠️ Mismatches: $mismatches (See above). Please fix CSV if ZKTime is correct.\n";
} else {
    echo "✅ All checked users match ZKTime.\n";
}
?>
