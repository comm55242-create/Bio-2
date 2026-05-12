<?php
require_once __DIR__ . '/../config.php';
$conn = getOracleConnection();
$sql = "SELECT TRIGGER_NAME FROM USER_TRIGGERS WHERE TABLE_NAME = 'ATTENDANCE_LOG'";
$stmt = oci_parse($conn, $sql);
oci_execute($stmt);
while ($row = oci_fetch_assoc($stmt)) {
    echo "Found Trigger: " . $row['TRIGGER_NAME'] . "\n";
    $srcSql = "SELECT TEXT FROM USER_SOURCE WHERE NAME = '" . $row['TRIGGER_NAME'] . "' ORDER BY LINE";
    $srcStmt = oci_parse($conn, $srcSql);
    oci_execute($srcStmt);
    while ($line = oci_fetch_assoc($srcStmt)) {
        echo $line['TEXT'];
    }
}
oci_close($conn);
?>
