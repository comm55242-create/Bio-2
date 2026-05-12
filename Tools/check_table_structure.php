<?php
require_once __DIR__ . '/../config.php';
$conn = getOracleConnection();
if (!$conn) die("Failed to connect to Oracle\n");

$queries = [
    "SELECT column_name FROM all_tab_columns WHERE table_name = 'ATTENDANCE_DATA'",
    "SELECT index_name FROM all_indexes WHERE table_name = 'ATTENDANCE_DATA'"
];

foreach ($queries as $sql) {
    echo "\n=== Query: $sql ===\n";
    $stmt = oci_parse($conn, $sql);
    oci_execute($stmt);
    while($r = oci_fetch_assoc($stmt)) {
        print_r($r);
    }
    oci_free_statement($stmt);
}
oci_close($conn);
?>
