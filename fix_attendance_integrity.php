<?php
/**
 * fix_attendance_integrity.php
 * 
 * 1. Removes all duplicate records from ATTENDANCE_DATA (keeping only 1 copy of each).
 * 2. Creates a UNIQUE index on the CHECKSUM column to prevent future duplicates.
 */

require_once __DIR__ . '/config.php';

$conn = getOracleConnection();
if (!$conn) die("Failed to connect to Oracle.\n");

echo "============================================\n";
echo " ATTENDANCE INTEGRITY FIX (DEDUPLICATION)\n";
echo "============================================\n\n";

// --- STEP 1: COUNT DUPES ---
echo "1. Analyzing table for duplicates... ";
$sqlCount = "SELECT COUNT(*) FROM ATTENDANCE_DATA";
$stmt = oci_parse($conn, $sqlCount);
oci_execute($stmt);
$totalBefore = oci_fetch_array($stmt)[0];
echo "Current Total: " . number_format($totalBefore) . "\n";

// --- STEP 2: DEDUPLICATE ---
echo "2. Removing duplicate records (keeping 1/event)... ";
$sqlDedupe = "
    DELETE FROM ATTENDANCE_DATA
    WHERE rowid NOT IN (
        SELECT MIN(rowid)
        FROM ATTENDANCE_DATA
        GROUP BY CHECKSUM
    )
";
$stmtDedupe = oci_parse($conn, $sqlDedupe);
if (oci_execute($stmtDedupe)) {
    $rowsDeleted = oci_num_rows($stmtDedupe);
    oci_commit($conn);
    echo "SUCCESS: Removed " . number_format($rowsDeleted) . " duplicates.\n";
} else {
    $e = oci_error($stmtDedupe);
    die("FAILED: " . $e['message'] . "\n");
}

// --- STEP 3: VERIFY NEW COUNT ---
$stmt = oci_parse($conn, $sqlCount);
oci_execute($stmt);
$totalAfter = oci_fetch_array($stmt)[0];
echo "   New Total: " . number_format($totalAfter) . " (Cleanly Deduplicated)\n";

// --- STEP 4: CREATE UNIQUE LOCK ---
echo "3. Activating Permanent UNIQUE LOCK (CHECKSUM)... ";
// Drop if exists first (though it likely doesn't or failed before)
@oci_execute(oci_parse($conn, "DROP INDEX UQ_ATTENDANCE_CHECKSUM"));

$sqlLock = "CREATE UNIQUE INDEX UQ_ATTENDANCE_CHECKSUM ON ATTENDANCE_DATA (CHECKSUM)";
$stmtLock = oci_parse($conn, $sqlLock);
if (oci_execute($stmtLock)) {
    echo "SUCCESS!\n";
    echo "   The table is now protected. All future duplicates will be automatically blocked.\n";
} else {
    $e = oci_error($stmtLock);
    echo "FAILED: " . $e['message'] . "\n";
    echo "TIP: If this failed, there might still be duplicates. Contact support.\n";
}

oci_close($conn);
echo "\n✅ Integrity Fix Complete. Your Attendance table is now 'Perfect'.\n";
?>
