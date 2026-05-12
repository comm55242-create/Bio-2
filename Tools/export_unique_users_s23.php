<?php
/**
 * export_unique_users_s23.php
 * 
 * Extracts a distinct list of users from Server 23 (SQL Server / ZKTime)
 * from the att2000SQL23 database.
 * 
 * Requested Columns:
 * - User_Id (Badgenumber)
 * - Employee Code (Name)
 * - Location (MachineAlias — last known device)
 */

$start = microtime(true);
echo "Connecting to Server 23 SQL Server Database...\n";

$s23Server = '192.168.0.23\\SQLEXPRESS';
$s23DB     = 'att2000SQL23';
$s23User   = 'sa';
$s23Pass   = 'sa';

try {
    $connStr = "odbc:Driver={ODBC Driver 17 for SQL Server};Server=$s23Server;Database=$s23DB;UID=$s23User;PWD=$s23Pass;";
    $db = new PDO($connStr);
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (Exception $e) {
    die("ERROR: Connection failed: " . $e->getMessage() . "\n");
}

echo "Connection established. Querying unique users...\n\n";

// Query: get distinct users with their most recent device location
$sql = "
    SELECT 
        CAST(u.Badgenumber AS NVARCHAR(50)) AS Badgenumber,
        CAST(u.Name AS NVARCHAR(200)) AS Name,
        ISNULL(
            (SELECT TOP 1 CAST(m.MachineAlias AS NVARCHAR(100))
             FROM checkinout c2
             INNER JOIN Machines m ON c2.SENSORID = m.MachineNumber
             WHERE c2.USERID = u.USERID
             ORDER BY c2.CheckTime DESC),
            'N/A'
        ) AS MachineAlias
    FROM userinfo u
    WHERE u.Badgenumber IS NOT NULL AND u.Name IS NOT NULL
      AND LEN(LTRIM(RTRIM(CAST(u.Name AS NVARCHAR(200))))) <= 4
      AND CAST(u.Name AS NVARCHAR(200)) NOT LIKE '%[^0-9]%'
    ORDER BY u.Name ASC
";

try {
    $stmt = $db->query($sql);
} catch (Exception $e) {
    die("ERROR: Query execution failed: " . $e->getMessage() . "\n");
}

$outputDir = __DIR__ . DIRECTORY_SEPARATOR . 'exports';
if (!is_dir($outputDir)) {
    mkdir($outputDir, 0777, true);
}

$filename = 'Server23_Unique_Users_Extract.csv';
$filepath = $outputDir . DIRECTORY_SEPARATOR . $filename;
$fp = fopen($filepath, 'w');

// Write headers — same as Server 20 export for easy comparison
fputcsv($fp, ['User_Id', 'Employee Code', 'Location']);

$count = 0;
while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    $userId  = trim($row['Badgenumber']);
    $empCode = trim($row['Name']);
    $location = trim($row['MachineAlias']);

    fputcsv($fp, [$userId, $empCode, $location]);
    $count++;

    if ($count % 5000 === 0) {
        echo "Processed " . number_format($count) . " unique users so far...\n";
    }
}

fclose($fp);

$time = round(microtime(true) - $start, 2);

echo "\n=========================================\n";
echo "           EXPORT SUCCESSFUL             \n";
echo "=========================================\n";
echo " Total Unique Users : " . number_format($count) . "\n";
echo " Execution Time     : {$time} seconds\n";
echo " Saved To           : /exports/{$filename}\n";
echo "=========================================\n";
?>
