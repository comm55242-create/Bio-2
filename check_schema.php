<?php
require_once 'c:/Users/USER/Workspaces/htdocs/bio-2/automation/config.php';
$ora = getOracleConnection();
if (!$ora) die("Connection failed");

$tables = ['ATTENDANCE_DATA', 'EMPLOYEES'];

foreach ($tables as $table) {
    echo "\nSchema for $table:\n";
    $sql = "SELECT column_name, data_type, data_length FROM user_tab_columns WHERE table_name = '$table'";
    $stmt = oci_parse($ora, $sql);
    oci_execute($stmt);
    while ($row = oci_fetch_assoc($stmt)) {
        echo "  " . $row['COLUMN_NAME'] . " (" . $row['DATA_TYPE'] . "[" . $row['DATA_LENGTH'] . "])\n";
    }
}
?>
