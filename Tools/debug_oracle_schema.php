<?php
require_once __DIR__ . '/../config.php';
$conn = getOracleConnection();
$stmt = oci_parse($conn, "SELECT * FROM ATTENDANCE_LOG WHERE ROWNUM = 1");
oci_execute($stmt);
$ncols = oci_num_fields($stmt);
echo "Columns in ATTENDANCE_LOG:\n";
for ($i = 1; $i <= $ncols; $i++) {
    echo oci_field_name($stmt, $i) . " (" . oci_field_type($stmt, $i) . ")\n";
}
?>
