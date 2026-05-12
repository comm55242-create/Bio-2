<?php
/**
 * Diagnostic tool to debug why query returns 0 rows.
 */
require_once __DIR__ . '/../config.php';

$startDate = '2026-02-21';
$endDate = '2026-03-20';

echo "--- ORACLE DIAGNOSTICS ---\n";
echo "Date Limits: $startDate to $endDate\n\n";

$conn = getOracleConnection();
if (!$conn) die("Connection Failed.\n");

$sql = "
    SELECT 
        USER_ID, 
        NAME, 
        TO_CHAR(CHECK_TIME, 'YYYY-MM-DD HH24:MI:SS') as CTIME, 
        DEVICE_NO, 
        DEVICE_NAME 
    FROM ATTENDANCE_LOG 
    WHERE CHECK_TIME >= TO_DATE(:StartDate, 'YYYY-MM-DD') 
      AND CHECK_TIME < TO_DATE(:EndDate, 'YYYY-MM-DD') + 1
    ORDER BY CHECK_TIME ASC
";

$stmt = oci_parse($conn, $sql);
oci_bind_by_name($stmt, ":StartDate", $startDate);
oci_bind_by_name($stmt, ":EndDate", $endDate);

if (!oci_execute($stmt)) {
    $e = oci_error($stmt);
    die("Query Failed: " . $e['message'] . "\n");
}

$count = 0;
$sample = false;

while ($row = oci_fetch_assoc($stmt)) {
    if (!$sample) {
        $sample = $row;
    }
    $count++;
}

echo "Total Rows Returned: $count\n";
if ($sample) {
    echo "\nSample Row:\n";
    print_r($sample);
} else {
    echo "\nNo sample available.\n";
}

oci_free_statement($stmt);
oci_close($conn);
?>
