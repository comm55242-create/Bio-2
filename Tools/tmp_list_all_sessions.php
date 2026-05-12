<?php
/**
 * Short Direct Session List (No Joins)
 */
require_once __DIR__ . '/../config.php';
$oracle = getOracleConnection();

echo "--- Direct Session Reading ---\n";
$sql = "SELECT sid, serial#, machine, status, program FROM v\$session";
$stmt = oci_parse($oracle, $sql);

if (@oci_execute($stmt)) {
    while ($row = oci_fetch_assoc($stmt)) {
        if (strpos(strtoupper($row['PROGRAM'] ?? ''), 'PHP') !== false || strpos(strtoupper($row['MACHINE'] ?? ''), 'DESKTOP') !== false) {
             echo "🔥 Session: SID={$row['SID']} | Serial={$row['SERIAL#']} | Machine={$row['MACHINE']} | Program={$row['PROGRAM']} | Status={$row['STATUS']}\n";
        }
    }
} else {
    echo "Query Failed.\n";
}

oci_free_statement($stmt);
oci_close($oracle);
?>
