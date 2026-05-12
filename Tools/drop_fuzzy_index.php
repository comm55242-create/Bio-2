<?php
/**
 * Drop Hanging Fuzzy Index
 */
require_once __DIR__ . '/../config.php';
$conn = getOracleConnection();
echo "Attempting to drop IDX_PURGE_FUZZY...\n";
$sql = "DROP INDEX IDX_PURGE_FUZZY";
$stmt = oci_parse($conn, $sql);
if (@oci_execute($stmt)) {
    echo "✓ Index dropped successfully!\n";
} else {
    echo "Index not found or busy.\n";
}
oci_close($conn);
?>
