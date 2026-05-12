<?php
require_once __DIR__ . '/../config.php';
$conn = getOracleConnection();
if (!$conn) die("Failed to connect\n");

echo "Checking for mismatched ATT_TIME formats...\n";

// Count how many rows are missing the precise HH:MI AM format
$sqlCheck = "SELECT COUNT(*) as CNT FROM ATTENDANCE_LOG WHERE ATT_TIME != TO_CHAR(CHECK_TIME, 'HH:MI AM') OR ATT_TIME IS NULL";
$stmtCheck = oci_parse($conn, $sqlCheck);
oci_execute($stmtCheck);
$row = oci_fetch_assoc($stmtCheck);

if ($row['CNT'] > 0) {
    echo "Found " . $row['CNT'] . " rows with inconsistent ATT_TIME. Reformatting...\n";
    
    // Explicitly update every row's ATT_TIME to mirror its CHECK_TIME in 12-hour format
    $sqlUpdate = "UPDATE ATTENDANCE_LOG SET ATT_TIME = TO_CHAR(CHECK_TIME, 'HH:MI AM') WHERE ATT_TIME != TO_CHAR(CHECK_TIME, 'HH:MI AM') OR ATT_TIME IS NULL";
    $stmtUpdate = oci_parse($conn, $sqlUpdate);
    
    if(oci_execute($stmtUpdate)) {
        oci_commit($conn);
        echo "✅ " . $row['CNT'] . " rows successfully standardized to HH:MI AM.\n";
    } else {
        $e = oci_error($stmtUpdate);
        echo "❌ Error updating: " . $e['message'] . "\n";
    }
} else {
    echo "✅ Database ATT_TIME formatting is already perfectly standardized.\n";
}
oci_close($conn);
?>
