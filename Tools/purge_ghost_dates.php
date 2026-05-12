<?php
require_once __DIR__ . '/../config.php';
$conn = getOracleConnection();
if (!$conn) die("Failed to connect\n");

echo "Checking for corrupted dates (< Year 2000)...\n";

$sqlCheck = "SELECT COUNT(*) as CNT FROM ATTENDANCE_LOG WHERE EXTRACT(YEAR FROM CHECK_TIME) < 2000";
$stmtCheck = oci_parse($conn, $sqlCheck);
oci_execute($stmtCheck);
$row = oci_fetch_assoc($stmtCheck);

if ($row['CNT'] > 0) {
    echo "Found " . $row['CNT'] . " corrupted rows. Deleting...\n";
    $sqlDelete = "DELETE FROM ATTENDANCE_LOG WHERE EXTRACT(YEAR FROM CHECK_TIME) < 2000";
    $stmtDel = oci_parse($conn, $sqlDelete);
    if(oci_execute($stmtDel)) {
        oci_commit($conn);
        echo "✅ Corrupted rows successfully deleted.\n";
    } else {
        $e = oci_error($stmtDel);
        echo "❌ Error deleting: " . $e['message'] . "\n";
    }
} else {
    echo "✅ No corrupted dates found in the database.\n";
}
oci_close($conn);
?>
