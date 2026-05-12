<?php
require_once __DIR__ . '/../config.php';
$conn = getOracleConnection();
if (!$conn) die("Connection failed\n");

$uids = ['7904', '1047904', '7912', '1047912'];

echo "Checking Oracle Records (Raw SQL):\n";
foreach ($uids as $uid) {
    if (!preg_match('/^\d+$/', $uid)) continue; // Safety
    
    $sql = "SELECT BADGENUMBER, NAME, MACHINEALIAS 
            FROM ATTENDANCE_DATA 
            WHERE BADGENUMBER = '$uid' AND ROWNUM <= 2";
    $stmt = oci_parse($conn, $sql);
    $r = oci_execute($stmt);
    if (!$r) {
        $e = oci_error($stmt);
        echo "ERROR for $uid: " . $e['message'] . "\n";
        oci_free_statement($stmt);
        continue;
    }
    
    $found = false;
    while ($row = oci_fetch_assoc($stmt)) {
        echo "Found: BADGENUMBER={$row['BADGENUMBER']} | NAME='{$row['NAME']}' | MACHINEALIAS='{$row['MACHINEALIAS']}'\n";
        $found = true;
    }
    if (!$found) {
        echo "Not Found: BADGENUMBER=$uid\n";
    }
    oci_free_statement($stmt);
}

oci_close($conn);
