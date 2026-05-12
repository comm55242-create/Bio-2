<?php
/**
 * check_near_duplicates.php
 * 
 * Checks for user punches within X seconds of each other.
 */
require_once __DIR__ . '/../config.php';

$conn = getOracleConnection();
if (!$conn) die("DB Connection failed");

$date = '2026-01-21'; // Check the day with +1134 diff
$thresholdSeconds = 60;

echo "Checking for near-duplicates on $date (Threshold: {$thresholdSeconds}s)...\n";

$sess = oci_parse($conn, "ALTER SESSION SET NLS_DATE_FORMAT = 'YYYY-MM-DD HH24:MI:SS'");
oci_execute($sess);

$sql = "SELECT USER_ID, NAME, CHECK_TIME, DEVICE_NO 
        FROM ATTENDANCE_LOG 
        WHERE TRUNC(CHECK_TIME) = TO_DATE(:check_date, 'YYYY-MM-DD')
        ORDER BY USER_ID, CHECK_TIME ASC";

$stmt = oci_parse($conn, $sql);
oci_bind_by_name($stmt, ':check_date', $date);
oci_execute($stmt);

$lastUser = '';
$lastTime = 0;
$nearDupCount = 0;
$totalRecords = 0;

while ($row = oci_fetch_assoc($stmt)) {
    $totalRecords++;
    $currentUser = $row['USER_ID'];
    $currentTime = strtotime($row['CHECK_TIME']);
    
    if ($currentUser === $lastUser) {
        $diff = $currentTime - $lastTime;
        if ($diff <= $thresholdSeconds) {
            $nearDupCount++;
            // Optional: Print first few
            if ($nearDupCount <= 10) {
                echo "Near Dup: $currentUser ({$row['NAME']}) - Diff: {$diff}s - Time: " . $row['CHECK_TIME'] . "\n";
            }
        }
    }
    
    $lastUser = $currentUser;
    $lastTime = $currentTime;
}

echo "---------------------------------\n";
echo "Total Records: $totalRecords\n";
echo "Near Duplicates (< {$thresholdSeconds}s): $nearDupCount\n";
echo "Percentage: " . round(($nearDupCount / $totalRecords) * 100, 2) . "%\n";

?>
