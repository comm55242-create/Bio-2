<?php
require_once __DIR__ . '/../config.php';

if ($argc < 3) {
    die("Usage: php debug_oracle_user.php <UserID> <Date YYYY-MM-DD>\n");
}

$userId = $argv[1];
$date   = $argv[2];

echo "Querying Oracle for User '$userId' on '$date'...\n";

$conn = getOracleConnection();
if (!$conn) die("DB Connection failed.\n");

// Query by NAME (Badge) since we fixed IDs
$sql = "SELECT TO_CHAR(CHECK_TIME, 'YYYY-MM-DD HH24:MI:SS') as CHECK_TIME, DEVICE_NAME, DEVICE_NO 
        FROM ATTENDANCE_LOG 
        WHERE NAME = :nm 
        AND TRUNC(CHECK_TIME) = TO_DATE(:dt, 'YYYY-MM-DD')
        ORDER BY CHECK_TIME ASC";

$stmt = oci_parse($conn, $sql);
oci_bind_by_name($stmt, ':nm', $userId);
oci_bind_by_name($stmt, ':dt', $date);
oci_execute($stmt);

$count = 0;
while ($row = oci_fetch_assoc($stmt)) {
    echo "  {$row['CHECK_TIME']} | Device: {$row['DEVICE_NAME']} ({$row['DEVICE_NO']})\n";
    $count++;
}

echo "\nTotal Oracle Records: $count\n";
?>
