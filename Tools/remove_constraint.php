<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
require __DIR__ . '/../config.php';

echo "Connecting to Oracle...\n";
$conn = oci_connect(ORACLE_USERNAME, ORACLE_PASSWORD, ORACLE_CONNECTION_STRING);
if (!$conn) die("Connection failed\n");

$tableName = 'ATTENDANCE_LOG';
$constraintName = 'SYS_C006999'; // From previous check output

echo "Dropping constraint $constraintName from $tableName...\n";
$sql = "ALTER TABLE $tableName DROP CONSTRAINT $constraintName";
$stmt = oci_parse($conn, $sql);

if (@oci_execute($stmt)) {
    echo "SUCCESS: Dropped constraint $constraintName.\n";
} else {
    $e = oci_error($stmt);
    echo "Error dropping constraint: " . $e['message'] . "\n";
    // If it's not a named constraint but a unique index, we might need to drop the index
    echo "Attempting to drop UNIQUE INDEX if it exists...\n";
    $sqlIndex = "DROP INDEX $constraintName"; // Often same name
    $stmtIndex = oci_parse($conn, $sqlIndex);
    if (@oci_execute($stmtIndex)) {
         echo "SUCCESS: Dropped index $constraintName.\n";
    } else {
         $e2 = oci_error($stmtIndex);
         echo "Error dropping index: " . $e2['message'] . "\n";
    }
}

oci_close($conn);
?>
