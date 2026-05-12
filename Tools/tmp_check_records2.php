<?php
require_once __DIR__ . '/../config.php';
$conn = getOracleConnection();
if (!$conn) die("Connection failed\n");

$uids = ['7904', '1047904', '7912', '1047912'];

echo "Checking Oracle Records:\n";
foreach ($uids as $uid) {
    $sql = "SELECT BADGENUMBER, NAME, MACHINEALIAS 
            FROM ATTENDANCE_DATA 
            WHERE BADGENUMBER = :uid AND ROWNUM <= 1";
    $stmt = oci_parse($conn, $sql);
    oci_bind_by_name($stmt, ':uid', $uid);
    $r = oci_execute($stmt);
    if (!$r) {
        $e = oci_error($stmt);
        echo "ERROR execute for $uid: " . $e['message'] . "\n";
        oci_free_statement($stmt);
        continue;
    }
    
    if ($row = oci_fetch_assoc($stmt)) {
        echo "Found: BADGENUMBER={$row['BADGENUMBER']} | NAME='{$row['NAME']}' | MACHINEALIAS='{$row['MACHINEALIAS']}'\n";
    } else {
        echo "Not Found: BADGENUMBER=$uid\n";
    }
    oci_free_statement($stmt);
}

oci_close($conn);
