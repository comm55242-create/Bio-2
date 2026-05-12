<?php
/**
 * Emergency: Kill Locking Sessions on ATTENDANCE_DATA
 */
require_once __DIR__ . '/../config.php';
$oracle = getOracleConnection();

$sql = "
    SELECT s.sid, s.serial#, s.username, s.osuser, s.machine, s.program
    FROM v$locked_object l
    INNER JOIN dba_objects o ON l.object_id = o.object_id
    INNER JOIN v$session s ON l.session_id = s.sid
    WHERE o.object_name = 'ATTENDANCE_DATA'
";

$stmt = oci_parse($oracle, $sql);
oci_execute($stmt);

echo "Checking for locks on ATTENDANCE_DATA...\n";
$kills = [];
while ($row = oci_fetch_assoc($stmt)) {
    $sid = $row['SID'];
    $serial = $row['SERIAL#'];
    echo "Found Lock: SID=$sid | Serial=$serial | User=" . ($row['OSUSER'] ?? 'N/A') . " | Program=" . ($row['PROGRAM'] ?? 'N/A') . "\n";
    $kills[] = "ALTER SYSTEM KILL SESSION '$sid,$serial'";
}

if (empty($kills)) {
    echo "No active locks found in v\$locked_object. It may be due to an uncommitted transaction in an idle session.\n";
    echo "Querying general active sessions for this client...\n";
    
    // Fallback: Kill general sessions with name update or dump scripts running from same machine
    $sqlFallback = "SELECT sid, serial# FROM v\$session WHERE (upper(program) LIKE '%PHP%' OR upper(program) LIKE '%CMD%') AND status = 'ACTIVE'";
    $stmt2 = oci_parse($oracle, $sqlFallback);
    oci_execute($stmt2);
    while ($row = oci_fetch_assoc($stmt2)) {
         echo "Potential idle/orphan session found: SID=" . $row['SID'] . "\n";
    }
} else {
    echo "\nKilling active locks...\n";
    foreach ($kills as $killSql) {
        echo "Running: $killSql...\n";
        $kStmt = oci_parse($oracle, $killSql);
        if (@oci_execute($kStmt)) {
             echo "✅ Killed.\n";
        } else {
             $e = oci_error($kStmt);
             echo "❌ Failed: " . ($e['message'] ?? 'Unknown Error') . "\n";
        }
    }
}

oci_free_statement($stmt);
oci_close($oracle);
?>
