<?php
/**
 * Bulletproof Diagnose locks on Oracle node
 */
require_once __DIR__ . '/../config.php';
$oracle = getOracleConnection();

echo "--- PHASE 1: Reading v\$locked_object ---\n";
$sqlLocks = "SELECT session_id, oracle_username, os_user_name, locked_mode FROM v\$locked_object";
$stmt = oci_parse($oracle, $sqlLocks);

if (!@oci_execute($stmt)) {
    $e = oci_error($stmt);
    echo "❌ v\$locked_object Query Failed: " . ($e['message'] ?? 'Unknown Error') . "\n";
} else {
    echo "Found Active Locks:\n";
    $lockSessions = [];
    while ($row = oci_fetch_assoc($stmt)) {
        echo " - Session ID: {$row['SESSION_ID']} | OracleUser: {$row['ORACLE_USERNAME']} | OSUser: {$row['OS_USER_NAME']}\n";
        $lockSessions[] = $row['SESSION_ID'];
    }
    oci_free_statement($stmt);
}

echo "\n--- PHASE 2: Reading v\$session for client details ---\n";
$sqlSession = "SELECT sid, serial#, username, osuser, machine, program, status FROM v\$session WHERE status = 'ACTIVE'";
$stmt2 = oci_parse($oracle, $sqlSession);

if (!@oci_execute($stmt2)) {
    $e = oci_error($stmt2);
    echo "❌ v\$session Query Failed: " . ($e['message'] ?? 'Unknown Error') . "\n";
} else {
    while ($row = oci_fetch_assoc($stmt2)) {
        $sid = $row['SID'];
        // Highlight session if it was in lock list
        if (isset($lockSessions) && in_array($sid, $lockSessions)) {
            echo "🔥 BLOCKING SESSION found:\n";
        }
        echo "Session details: SID=$sid | Serial={$row['SERIAL#']} | Machine={$row['MACHINE']} | Program={$row['PROGRAM']} | OSUser={$row['OSUSER']} | Status={$row['STATUS']}\n";
    }
    oci_free_statement($stmt2);
}

oci_close($oracle);
?>
