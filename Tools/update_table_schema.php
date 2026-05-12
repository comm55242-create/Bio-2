<?php
require_once __DIR__ . '/../config.php';
$conn = getOracleConnection();
if (!$conn) die("Failed to connect to Oracle\n");

$queries = [
    "ALTER TABLE ATTENDANCE_DATA ADD SYNC_TIME DATE DEFAULT SYSDATE",
    "ALTER TABLE ATTENDANCE_DATA ADD CHECKSUM VARCHAR2(100)",
    "CREATE UNIQUE INDEX IDX_DATA_CHECKSUM ON ATTENDANCE_DATA (CHECKSUM)"
];

foreach ($queries as $sql) {
    $stmt = oci_parse($conn, $sql);
    if (@oci_execute($stmt)) {
        echo "SUCCESS: $sql\n";
    } else {
        $e = oci_error($stmt);
        echo "SKIPPED/FAILED: $sql (" . $e['message'] . ")\n";
    }
    oci_free_statement($stmt);
}
oci_free_statement($stmt);
oci_close($conn);
?>
