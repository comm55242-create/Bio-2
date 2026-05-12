<?php
require_once __DIR__ . '/../config.php';
$oracle = getOracleConnection();

$sql = "SELECT DISTINCT NAME FROM ATTENDANCE_DATA WHERE BADGENUMBER = '5870' AND ROWNUM <= 3";
$stmt = oci_parse($oracle, $sql);
oci_execute($stmt);

echo "Oracle verification for 5870:\n";
while ($row = oci_fetch_assoc($stmt)) {
    echo "Current Name in Oracle: " . ($row['NAME'] ?? 'N/A') . "\n";
}
oci_free_statement($stmt);
oci_close($oracle);
?>
