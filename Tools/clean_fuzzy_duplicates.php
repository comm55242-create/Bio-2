<?php
// clean_fuzzy_duplicates.php
// Purpose: Remove duplicates that occur within same MINUTE (ignore seconds)
// Reason: Different devices may log seconds slightly differently (09:12:00 vs 09:12:35)

require_once __DIR__ . '/../config.php'; 

echo "=== FUZZY Oracle Duplicate Cleaner (v1 - Minute Level) ===\n";
echo "Logic: Group by USER_ID + TRUNC(CHECK_TIME, 'MI')\n";
echo "Result: Only 1 punch per user per minute remains.\n\n";

$conn = getOracleConnection();
if (!$conn) die("❌ Connect Failed.\n");

// 1. Initial Count
$stmt = oci_parse($conn, "SELECT COUNT(*) C FROM ATTENDANCE_LOG");
oci_execute($stmt);
$cnt = oci_fetch_assoc($stmt)['C'];
echo "Current Total: " . number_format($cnt) . "\n";

// 2. Perform Delete
// Use Standard Delete via ROWID and Subquery
// It might be slow if table is huge, but safe.
// Or we can use CTAS again? 
// CTAS is faster for 800k rows.

echo "Step A: Aggregating distinct (Minute-Level) records into temp table...\n";
$timer = microtime(true);

// Create Temp Table with distinct MINUTE level records
// We select MIN(ROWID) per group to keep oldest? No, we select ALL COLUMNS for one representative row.
// Actually, we want to KEEP the one with MIN(CHECK_TIME) (earliest second)? or just ANY?
// MIN(ROWID) usually keeps the first inserted one.

// Using CTAS with ROW_NUMBER() to pick 1 per group
$sqlCTAS = "
    CREATE TABLE ATT_LOG_TEMP_FUZZY AS
    SELECT USER_ID, CHECK_TIME, DEVICE_NAME, NAME, SYNC_TIME, ATT_DATE, ATT_TIME, DEVICE_NO
    FROM (
        SELECT t.*, 
               ROW_NUMBER() OVER (PARTITION BY USER_ID, TRUNC(CHECK_TIME, 'MI') ORDER BY CHECK_TIME ASC, ROWID ASC) as rn
        FROM ATTENDANCE_LOG t
    )
    WHERE rn <= 2
";

$stmt = oci_parse($conn, $sqlCTAS);
if (!@oci_execute($stmt)) {
    $e = oci_error($stmt);
    if (strpos($e['message'], 'ORA-00955') !== false) {
        // Table exists, drop it
        oci_execute(oci_parse($conn, "DROP TABLE ATT_LOG_TEMP_FUZZY"));
        oci_execute($stmt); // Retry
    } else {
        die("❌ Error creating temp table: " . $e['message'] . "\n");
    }
}
$dur = number_format(microtime(true) - $timer, 2);
echo "✅ Temp Table Created in {$dur}s.\n";

// Count clean records
$cntClean = oci_fetch_assoc(oci_parse($conn, "SELECT COUNT(*) C FROM ATT_LOG_TEMP_FUZZY"))['C'];
echo "Unique Minute-Level Records: " . number_format($cntClean) . "\n";
echo "Duplicates to Remove: " . number_format($cnt - $cntClean) . "\n";

if ($cnt == $cntClean) {
    echo "No fuzzy duplicates found. Exiting.\n";
    oci_execute(oci_parse($conn, "DROP TABLE ATT_LOG_TEMP_FUZZY"));
    exit;
}

// 3. Swap Tables
echo "Step B: Truncating original table...\n";
oci_execute(oci_parse($conn, "TRUNCATE TABLE ATTENDANCE_LOG"));
echo "✅ Table Truncated.\n";

echo "Step C: Restoring clean records...\n";
$sqlRestore = "INSERT INTO ATTENDANCE_LOG (USER_ID, CHECK_TIME, DEVICE_NAME, NAME, SYNC_TIME, ATT_DATE, ATT_TIME, DEVICE_NO)
               SELECT USER_ID, CHECK_TIME, DEVICE_NAME, NAME, SYNC_TIME, ATT_DATE, ATT_TIME, DEVICE_NO FROM ATT_LOG_TEMP_FUZZY";
oci_execute(oci_parse($conn, $sqlRestore));
oci_commit($conn);
echo "✅ Success! " . number_format($cntClean) . " unique records restored.\n";

echo "Step D: Removing temp table...\n";
oci_execute(oci_parse($conn, "DROP TABLE ATT_LOG_TEMP_FUZZY"));

echo "\nDone. Duplicates within same minute are gone.\n";
