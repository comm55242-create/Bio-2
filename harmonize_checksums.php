<?php
/**
 * harmonize_checksums.php
 * 
 * One-time utility to re-calculate and unify all CHECKSUMS in the 
 * ATTENDANCE_DATA table to match the new standard:
 * MD5(Badge|NormalizedTime|DeviceNo|DeviceName)
 */

require_once __DIR__ . '/config.php';
ini_set('memory_limit', '512M');
set_time_limit(0);

echo "============================================\n";
echo " ORACLE CHECKSUM HARMONIZATION TOOL\n";
echo " Purpose: Align all 471k+ records to unified ID\n";
echo "============================================\n\n";

$conn = getOracleConnection();
if (!$conn) die("❌ Oracle connection failed.\n");

// 1. Count total records
$countSql = "SELECT count(*) FROM ATTENDANCE_DATA";
$countStmt = oci_parse($conn, $countSql);
oci_execute($countStmt);
$total = oci_fetch_array($countStmt)[0];
echo "Total records to process: " . number_format($total) . "\n";

// 2. Prepare Update Statement
$updateSql = "UPDATE ATTENDANCE_DATA SET CHECKSUM = :new_checksum WHERE ROWID = :rid";
$updateStmt = oci_parse($conn, $updateSql);

// 3. Fetch all records using a cursor for memory efficiency
$selectSql = "
    SELECT 
        ROWIDTOCHAR(ROWID) as RID_STR,
        BADGENUMBER, 
        NAME, 
        TO_CHAR(CHECKTIME, 'YYYY-MM-DD HH24:MI:SS') as FMT_TIME, 
        MACHINENUMBER, 
        MACHINEALIAS,
        CHECKSUM as OLD_CHECKSUM
    FROM ATTENDANCE_DATA
";
$selectStmt = oci_parse($conn, $selectSql);
oci_execute($selectStmt);

echo "Starting update loop...\n";
$processed = 0;
$updated = 0;
$skipped = 0;
$deleted = 0;
$batchSize = 5000;
$startTime = microtime(true);

while ($row = oci_fetch_assoc($selectStmt)) {
    $newChecksum = generateRecordChecksum(
        $row['BADGENUMBER'], 
        $row['NAME'], 
        $row['FMT_TIME'], 
        $row['MACHINENUMBER'], 
        $row['MACHINEALIAS']
    );

    if ($newChecksum !== $row['OLD_CHECKSUM']) {
        oci_bind_by_name($updateStmt, ":new_checksum", $newChecksum);
        oci_bind_by_name($updateStmt, ":rid", $row['RID_STR']);
        if (!@oci_execute($updateStmt, OCI_NO_AUTO_COMMIT)) {
            $err = oci_error($updateStmt);
            if (isset($err['code']) && $err['code'] == 1) { // ORA-00001: Unique Constraint
                // DUPLICATE DETECTED! Use ROWID to delete the redundant record.
                $deleteSql = "DELETE FROM ATTENDANCE_DATA WHERE ROWID = CHARTOROWID(:rid)";
                $deleteStmtTemp = oci_parse($conn, $deleteSql);
                oci_bind_by_name($deleteStmtTemp, ":rid", $row['RID_STR']);
                oci_execute($deleteStmtTemp, OCI_NO_AUTO_COMMIT);
                oci_free_statement($deleteStmtTemp);
                $deleted++;
            } else {
                echo "\n[!] Error updating ROWID " . $row['RID_STR'] . ": " . $err['message'] . "\n";
            }
        } else {
            $updated++;
        }
    } else {
        $skipped++;
    }

    $processed++;
    if ($processed % $batchSize === 0) {
        oci_commit($conn);
        $percent = round(($processed / $total) * 100, 1);
        echo "   Processed: " . number_format($processed) . " ($percent%) | Updated: " . number_format($updated) . " | Deleted: " . number_format($deleted) . " | Skipped: " . number_format($skipped) . "\n";
    }
}

// Final commit
oci_commit($conn);
$duration = round(microtime(true) - $startTime, 2);

echo "\n✅ Harmonization Complete!\n";
echo "   Total Processed: " . number_format($processed) . "\n";
echo "   Total Updated:   " . number_format($updated) . "\n";
echo "   Total Deleted:   " . number_format($deleted) . " (Duplicates removed)\n";
echo "   Total Skipped:   " . number_format($skipped) . "\n";
echo "   Duration:        " . $duration . " seconds\n";

oci_free_statement($selectStmt);
oci_free_statement($updateStmt);
oci_close($conn);
?>
