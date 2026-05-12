<?php
/**
 * debug_user_sync.php
 * 
 * Verifies if a specific badge exists in Oracle and shows its checksums.
 */

require_once __DIR__ . '/config.php';

$badge = '60516629';
echo "Searching for Badge: $badge in Oracle...\n";

$conn = getOracleConnection();
if (!$conn) die("Failed to connect to Oracle.\n");

$sql = "SELECT BADGENUMBER, NAME, TO_CHAR(CHECKTIME, 'YYYY-MM-DD HH24:MI:SS') as CT, MACHINENUMBER, MACHINEALIAS, CHECKSUM 
        FROM ATTENDANCE_DATA 
        WHERE BADGENUMBER = :b 
        ORDER BY CHECKTIME DESC";

$stmt = oci_parse($conn, $sql);
oci_bind_by_name($stmt, ':b', $badge);

if (oci_execute($stmt)) {
    $count = 0;
    echo str_pad("BADGE", 15) . " | " . str_pad("NAME", 20) . " | " . str_pad("TIME", 20) . " | " . str_pad("DEV", 5) . " | CHECKSUM\n";
    echo str_repeat("-", 100) . "\n";
    while ($row = oci_fetch_assoc($stmt)) {
        $count++;
        echo str_pad($row['BADGENUMBER'], 15) . " | " . 
             str_pad(substr($row['NAME'], 0, 18), 20) . " | " . 
             str_pad($row['CT'], 20) . " | " . 
             str_pad($row['MACHINENUMBER'], 5) . " | " . 
             $row['CHECKSUM'] . "\n";
    }
    echo "\nFound $count records for badge $badge.\n";
} else {
    $e = oci_error($stmt);
    echo "SQL Logic Error: " . $e['message'] . "\n";
}

oci_close($conn);
