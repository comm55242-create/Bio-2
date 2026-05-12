<?php
/**
 * Add Composite Index for Purge Speed
 */
require_once __DIR__ . '/../../config.php';
$conn = getOracleConnection();
echo "Adding High-Speed Fuzzy Index (Minute Level)...\n";
// This is the "Magic Bullet" to make TRUNC() deletions instant 
$sql = "CREATE INDEX IDX_PURGE_FUZZY ON ATTENDANCE_LOG(USER_ID, TRUNC(CHECK_TIME, 'MI'))";
$stmt = oci_parse($conn, $sql);
if (oci_execute($stmt)) {
    echo "✓ Fuzzy Index created successfully!\n";
} else {
    $e = oci_error($stmt);
    echo "✗ Error (Already exists?): " . $e['message'] . "\n";
}
oci_close($conn);
?>
