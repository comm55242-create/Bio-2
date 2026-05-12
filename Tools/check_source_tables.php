<?php
require_once __DIR__ . '/../config.php';
$conn = getOracleConnection();
if (!$conn) die("Connection failed\n");

$tables = ['USERINFO', 'CHECKINOUT', 'MACHINES'];
foreach ($tables as $t) {
    echo "Checking $t...\n";
    $sql = "SELECT count(*) as CNT FROM user_tables WHERE table_name = :t";
    $stmt = oci_parse($conn, $sql);
    oci_bind_by_name($stmt, ':t', $t);
    @oci_execute($stmt);
    $r = oci_fetch_assoc($stmt);
    if ($r) {
        echo "   Result: " . ($r['CNT'] > 0 ? "EXISTS" : "NOT FOUND") . "\n";
    } else {
        $e = oci_error($stmt);
        echo "   Error: " . $e['message'] . "\n";
    }
}
oci_close($conn);
?>
