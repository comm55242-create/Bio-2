<?php
/**
 * export_unique_users.php
 * 
 * Extracts a distinct list of users and their last seen location
 * from the ATTENDANCE_DATA table on the Test Server (Server 20) Oracle database.
 * 
 * Requested Columns:
 * - User_Id (Badgenumber)
 * - Employee Code (Name)
 * - Location (MachineAlias)
 */

$start = microtime(true);
echo "Connecting to Server 20 Oracle Database...\n";

$oraHost = '192.168.0.20';
$oraPort = '1521';
$oraSid  = 'XE';
$oraUser = 'system';
$oraPass = 'Me1c0m';
$connStr = "(DESCRIPTION=(ADDRESS=(PROTOCOL=TCP)(HOST=$oraHost)(PORT=$oraPort))(CONNECT_DATA=(SERVICE_NAME=$oraSid)))";

if (!function_exists('oci_connect')) {
    die("ERROR: OCI8 extension is not loaded in this PHP environment. Cannot connect to Oracle.\n");
}

$conn = @oci_connect($oraUser, $oraPass, $connStr);
if (!$conn) {
    $e = oci_error();
    die("ERROR: Connection failed: " . ($e['message'] ?? 'Unknown Error') . "\n");
}

echo "Connection established. Querying unique users...\n\n";

// Query gets the most recently seen Location (MachineAlias) for each user by grouping Name and Badge
// Since we want the simplest unique list, we use MAX(MACHINEALIAS) or simply group it
$sql = "
    SELECT 
        BADGENUMBER, 
        NAME, 
        MAX(MACHINEALIAS) as MACHINEALIAS
    FROM ATTENDANCE_DATA
    WHERE BADGENUMBER IS NOT NULL AND NAME IS NOT NULL
      AND LENGTH(TRIM(NAME)) <= 4
      AND REGEXP_LIKE(TRIM(NAME), '^[0-9]+$')
    GROUP BY BADGENUMBER, NAME
    ORDER BY NAME ASC
";

$stmt = oci_parse($conn, $sql);
if (!@oci_execute($stmt)) {
    $e = oci_error($stmt);
    die("ERROR: Query execution failed: " . ($e['message'] ?? 'Unknown Error') . "\n");
}

$outputDir = __DIR__ . DIRECTORY_SEPARATOR . 'exports';
if (!is_dir($outputDir)) {
    mkdir($outputDir, 0777, true);
}

$filename = 'Server20_Unique_Users_Extract.csv';
$filepath = $outputDir . DIRECTORY_SEPARATOR . $filename;
$fp = fopen($filepath, 'w');

// Write headers requested by user
fputcsv($fp, ['User_Id', 'Employee Code', 'Location']);

$count = 0;
while ($row = oci_fetch_assoc($stmt)) {
    // Map Oracle columns to CSV columns
    $userId = trim($row['BADGENUMBER']);
    $empCode = trim($row['NAME']);
    $location = trim($row['MACHINEALIAS']);
    
    fputcsv($fp, [$userId, $empCode, $location]);
    $count++;
    
    if ($count % 5000 === 0) {
        echo "Processed " . number_format($count) . " unique users so far...\n";
    }
}

fclose($fp);
oci_free_statement($stmt);
oci_close($conn);

$time = round(microtime(true) - $start, 2);

echo "\n=========================================\n";
echo "           EXPORT SUCCESSFUL             \n";
echo "=========================================\n";
echo " Total Unique Users : " . number_format($count) . "\n";
echo " Execution Time     : {$time} seconds\n";
echo " Saved To           : /exports/{$filename}\n";
echo "=========================================\n";
?>
