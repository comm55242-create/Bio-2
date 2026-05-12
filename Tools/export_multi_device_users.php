<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

require __DIR__ . '/../config.php';

// Use absolute path relative to this script to ensure it goes into C:\xampp\htdocs\Automation\exports
$exportDir = __DIR__ . '/exports';
if (!is_dir($exportDir)) {
    if (!mkdir($exportDir, 0777, true)) {
        die("Failed to create directory: $exportDir\n");
    }
}
$csvFile = $exportDir . '/multi_device_users.csv';

echo "Connecting to Oracle...\n";
$conn = oci_connect(ORACLE_USERNAME, ORACLE_PASSWORD, ORACLE_CONNECTION_STRING);

if (!$conn) {
    $m = oci_error();
    die("Connection failed: " . $m['message'] . "\n");
}
echo "Connected!\n";

$fp = fopen($csvFile, 'w');
if (!$fp) {
    die("Failed to open $csvFile for writing. Check permissions.\n");
}

// Write Header
fputcsv($fp, ['USER_ID', 'NAME', 'DEVICE_COUNT', 'DEVICES_LIST']);

echo "Querying users with multiple devices...\n";

// Query to find users with > 1 distinct device
$sql = "
    SELECT USER_ID, NAME, COUNT(DISTINCT DEVICE_NAME) as DEVICE_COUNT 
    FROM ATTENDANCE_LOG 
    GROUP BY USER_ID, NAME 
    HAVING COUNT(DISTINCT DEVICE_NAME) > 1 
    ORDER BY DEVICE_COUNT DESC
";

$stmt = oci_parse($conn, $sql);
oci_execute($stmt);

$count = 0;
while ($row = oci_fetch_assoc($stmt)) {
    $count++;
    
    // Sub-query: Direct injection (Safe for internal data, fixes ORA-01745)
    $curUid = $row['USER_ID'];
    $subSql = "SELECT DISTINCT DEVICE_NAME FROM ATTENDANCE_LOG WHERE USER_ID = '" . str_replace("'", "''", $curUid) . "' ORDER BY DEVICE_NAME";
    
    $subStmt = oci_parse($conn, $subSql);
    
    $devices = [];
    if (@oci_execute($subStmt)) {
        while ($dRow = oci_fetch_assoc($subStmt)) {
            $devices[] = $dRow['DEVICE_NAME'];
        }
    } else {
        $e = oci_error($subStmt);
        $devices[] = "Error: " . $e['message'];
    }
    
    // Write to CSV
    fputcsv($fp, [
        $row['USER_ID'], 
        $row['NAME'], 
        $row['DEVICE_COUNT'], 
        implode(", ", $devices)
    ]);
    
    if ($count % 10 == 0) {
        echo "Processed $count users...\r";
    }
}

fclose($fp);
oci_close($conn);

echo "\n\nSuccess! Exported $count users to '$csvFile'.\n";
?>
