<?php
require_once __DIR__ . '/../config.php';
$conn = getOracleConnection();
if (!$conn) die("Connection failed\n");

$uids = ['7904', '1047904', '7912', '1047912'];
$out = "Checking Oracle Records:\n";

foreach ($uids as $uid) {
    if (!preg_match('/^\d+$/', $uid)) continue;
    
    $sql = "SELECT BADGENUMBER, NAME, MACHINEALIAS 
            FROM ATTENDANCE_DATA 
            WHERE BADGENUMBER = '$uid' AND ROWNUM <= 2";
    $stmt = oci_parse($conn, $sql);
    $r = oci_execute($stmt);
    
    if (!$r) {
        $e = oci_error($stmt);
        $out .= "ERROR for $uid: " . $e['message'] . "\n";
        oci_free_statement($stmt);
        continue;
    }
    
    $found = false;
    while ($row = oci_fetch_assoc($stmt)) {
        $out .= "Found: BADGENUMBER={$row['BADGENUMBER']} | NAME='{$row['NAME']}' | MACHINEALIAS='{$row['MACHINEALIAS']}'\n";
        $found = true;
    }
    if (!$found) {
        $out .= "Not Found: BADGENUMBER=$uid\n";
    }
    oci_free_statement($stmt);
}

file_put_contents(__DIR__ . '/tmp_check_output.txt', $out);
echo "Done! check tmp_check_output.txt\n";
oci_close($conn);
