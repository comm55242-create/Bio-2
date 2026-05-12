<?php
/**
 * Export User List (Badge -> Name Mapping) from Attendance Data
 */

require_once __DIR__ . '/../config.php';

$exportFile = 'C:\\Users\\Administrator\\Desktop\\Attendance\\USER_LIST.csv';

echo "============================================\n";
echo " EXPORTING USER LIST (BADGE -> NAME)\n";
echo " Destination: $exportFile\n";
echo "============================================\n\n";

$conn = getOracleConnection();
if (!$conn) die("❌ Oracle connection failed.\n");

$sql = "SELECT DISTINCT BADGENUMBER, NAME FROM ATTENDANCE_DATA ORDER BY NAME ASC";
$stmt = oci_parse($conn, $sql);
if (!oci_execute($stmt)) {
    $e = oci_error($stmt);
    die("❌ Query error: " . $e['message'] . "\n");
}

$fp = fopen($exportFile, 'w');
if (!$fp) die("❌ Error: Cannot write to $exportFile.\n");

// Header
fputcsv($fp, ['BADGENUMBER', 'NAME']);

$count = 0;
while ($row = oci_fetch_assoc($stmt)) {
    fputcsv($fp, [
        trim($row['BADGENUMBER']),
        trim($row['NAME'])
    ]);
    $count++;
}

fclose($fp);
oci_close($conn);

echo "✅ Success! Exported $count unique users to USER_LIST.csv.\n";
?>
