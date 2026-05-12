<?php
/**
 * FAST Duplicate Cleaner for Oracle (v4 - NUCLEAR Mode)
 * 
 * Purpose:
 * Clean all duplicates by creating a temporary clean table.
 * 
 * Change vs v3:
 * REMOVED 'DEVICE_NO' from Group By.
 * We now group ONLY by [USER_ID, CHECK_TIME].
 * Use MAX(DEVICE_NO) to resolve conflicts.
 * This handles cases where the same punch has different Device IDs (e.g. 1 vs 01) or Device Names.
 */

require_once __DIR__ . '/../config.php';
set_time_limit(0);

echo "=== FAST Oracle Duplicate Cleaner (v4 - NUCLEAR) ===\n";
echo "Connecting to Oracle... ";
$conn = getOracleConnection();
if (!$conn) die("❌ Connect Failed.\n");
echo "OK.\n";

// 1. Check Count
echo "Counting current records...\n";
$stmt = oci_parse($conn, "SELECT COUNT(*) AS CNT FROM ATTENDANCE_LOG");
oci_execute($stmt);
$row = oci_fetch_assoc($stmt);
echo "Current Total: " . number_format($row['CNT']) . "\n";

echo "Swapping to FAST Method (CTAS + NUCLEAR Grouping)...\n";
echo "⚠️  Grouping by USER_ID + CHECK_TIME Only. Ignoring Device differences.\n";

// 2. Create Temp Table with STRICT UNIQUE records
// We group by ONLY the logical identity (Who, When).
// We take MAX() of everything else.
$cleanSql = "CREATE TABLE ATT_CLEAN_TEMP AS 
             SELECT 
                USER_ID, 
                MAX(NAME) as NAME, 
                CHECK_TIME, 
                MAX(DEVICE_NO) as DEVICE_NO, 
                MAX(DEVICE_NAME) as DEVICE_NAME, 
                MAX(SYNC_TIME) as SYNC_TIME, 
                MAX(CHECKSUM) as CHECKSUM, 
                MAX(ATT_DATE) as ATT_DATE, 
                MAX(ATT_TIME) as ATT_TIME
             FROM ATTENDANCE_LOG
             GROUP BY USER_ID, CHECK_TIME";

echo "Step A: Aggregating strictly unique records into temp table...\n";
$stmt = oci_parse($conn, $cleanSql);

// Drop temp if exists
$dropSql = "BEGIN EXECUTE IMMEDIATE 'DROP TABLE ATT_CLEAN_TEMP'; EXCEPTION WHEN OTHERS THEN NULL; END;";
$stmtDrop = oci_parse($conn, $dropSql);
oci_execute($stmtDrop);

$start = microtime(true);
if (!@oci_execute($stmt)) {
    $e = oci_error($stmt);
    die("❌ Error creating temp table: " . $e['message'] . "\n");
}
$duration = round(microtime(true) - $start, 2);
echo "✅ Temp Table Created in {$duration}s.\n";

// 3. Verify Temp Count
$stmt = oci_parse($conn, "SELECT COUNT(*) AS CNT FROM ATT_CLEAN_TEMP");
oci_execute($stmt);
$row = oci_fetch_assoc($stmt);
$cleanCount = $row['CNT'];
echo "Strict Unique Records: " . number_format($cleanCount) . "\n";

if ($cleanCount == 0) {
    die("❌ Error: Clean table is empty! Aborting.\n");
}

// 4. Truncate Original
echo "Step B: Truncating original table...\n";
$truncSql = "TRUNCATE TABLE ATTENDANCE_LOG";
$stmt = oci_parse($conn, $truncSql);
if (!oci_execute($stmt)) {
    die("❌ Error truncating: " . oci_error($stmt)['message'] . "\n");
}
echo "✅ Table Truncated.\n";

// 5. Restore
echo "Step C: Restoring clean records...\n";

$restoreSql = "INSERT INTO ATTENDANCE_LOG (
                  USER_ID, NAME, CHECK_TIME, DEVICE_NO, DEVICE_NAME, 
                  SYNC_TIME, CHECKSUM, ATT_DATE, ATT_TIME
               )
               SELECT 
                  USER_ID, NAME, CHECK_TIME, DEVICE_NO, DEVICE_NAME, 
                  SYNC_TIME, CHECKSUM, ATT_DATE, ATT_TIME
               FROM ATT_CLEAN_TEMP";

$stmt = oci_parse($conn, $restoreSql);
if (oci_execute($stmt)) {
    oci_commit($conn);
    echo "✅ Success! {$cleanCount} unique records restored.\n";
} else {
    $e = oci_error($stmt);
    die("❌ Error restoring: " . $e['message'] . "\n");
}

// 6. Cleanup
echo "Step D: Removing temp table...\n";
$dropSql = "DROP TABLE ATT_CLEAN_TEMP";
$stmt = oci_parse($conn, $dropSql);
oci_execute($stmt);

echo "\nDone. Database is NUCLEAR clean.\n";
oci_close($conn);
?>
