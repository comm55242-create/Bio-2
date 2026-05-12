<?php
/**
 * Restore from Temp Table
 * 
 * Purpose:
 * Recovers data from ATT_CLEAN_TEMP into ATTENDANCE_LOG
 * handling the extra 'ID' column correctly.
 */

require_once __DIR__ . '/../config.php';
set_time_limit(0);

echo "=== Restore from Temp ===\n";
echo "Connecting to Oracle... ";
$conn = getOracleConnection();
if (!$conn) die("❌ Connect Failed.\n");
echo "OK.\n";

// 1. Double check Temp exists
$stmt = oci_parse($conn, "SELECT COUNT(*) AS CNT FROM ATT_CLEAN_TEMP");
if (!@oci_execute($stmt)) {
    die("❌ Error: ATT_CLEAN_TEMP does not exist. Cannot restore.\n");
}
$row = oci_fetch_assoc($stmt);
$count = $row['CNT'];
echo "Found $count records in clean temp table.\n";

if ($count == 0) {
    die("❌ Error: Temp table is empty. Nothing to restore.\n");
}

// 2. Perform Explicit Insert
// We exclude 'ID' because it is auto-generated (as seen in oracle_sync.php)
echo "Restoring records (Explicit Column Map)...\n";

$sql = "INSERT INTO ATTENDANCE_LOG (
            USER_ID, 
            NAME, 
            CHECK_TIME, 
            DEVICE_NO, 
            DEVICE_NAME, 
            SYNC_TIME, 
            CHECKSUM, 
            ATT_DATE, 
            ATT_TIME
        )
        SELECT 
            USER_ID, 
            NAME, 
            CHECK_TIME, 
            DEVICE_NO, 
            DEVICE_NAME, 
            SYNC_TIME, 
            CHECKSUM, 
            ATT_DATE, 
            ATT_TIME
        FROM ATT_CLEAN_TEMP";

$stmt = oci_parse($conn, $sql);
$start = microtime(true);
$res = @oci_execute($stmt);
$duration = round(microtime(true) - $start, 2);

if ($res) {
    $inserted = oci_num_rows($stmt);
    echo "✅ Success! Restored " . number_format($inserted) . " records in {$duration}s.\n";
    oci_commit($conn);
    
    // 3. Cleanup
    echo "Cleaning up temp table...\n";
    $dropSql = "DROP TABLE ATT_CLEAN_TEMP";
    $stmtDrop = oci_parse($conn, $dropSql);
    oci_execute($stmtDrop);
    echo "Done.\n";
    
} else {
    $e = oci_error($stmt);
    die("❌ Error Restoring: " . $e['message'] . "\n");
}

oci_close($conn);
?>
