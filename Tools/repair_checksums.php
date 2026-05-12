<?php
/**
 * Repair Script: Populate Missing Checksums in ATTENDANCE_DATA
 * 
 * Logic:
 * 1. Find all records where CHECKSUM is NULL.
 * 2. Generate the correct checksum (MD5 of Badge|Time|DeviceNo).
 * 3. Update the records using a more robust ROWID binding.
 * 4. Includes a "Mass Update" attempt first for speed (Oracle 12c+).
 */

require_once __DIR__ . '/../config.php';
ini_set('memory_limit', '2G');
set_time_limit(0);

echo "============================================\n";
echo " REPAIRING ORACLE CHECKSUMS (v4.0)\n";
echo "============================================\n\n";

$conn = getOracleConnection();
if (!$conn) {
    echo "❌ Connection failed.\n";
    $e = oci_error();
    die("Error: " . ($e['message'] ?? 'Unknown Connection Error') . "\n");
}

// 1. Try a MASS UPDATE first (FASTEST - requires Oracle 12c+)
echo "Attempting high-speed mass update... ";
$massSql = "UPDATE ATTENDANCE_DATA 
            SET CHECKSUM = lower(standard_hash(BADGENUMBER || '|' || TO_CHAR(CHECKTIME, 'YYYY-MM-DD HH24:MI:SS') || '|' || MACHINENUMBER, 'MD5')) 
            WHERE CHECKSUM IS NULL";

$stmt = oci_parse($conn, $massSql);
if (@oci_execute($stmt)) {
    $rowsUpdated = oci_num_rows($stmt);
    oci_commit($conn);
    echo "SUCCESS! Updated " . number_format($rowsUpdated) . " records.\n";
    oci_close($conn);
    exit(0);
} else {
    echo "Skipped (Not 12c or permission issue). Falling back to batch processing...\n";
}

// 2. Count NULL checksums for batch mode
$countSql = "SELECT count(*) as CNT FROM ATTENDANCE_DATA WHERE CHECKSUM IS NULL";
$stmt = oci_parse($conn, $countSql);
oci_execute($stmt);
$row = oci_fetch_assoc($stmt);
$totalToRepair = $row['CNT'];

if ($totalToRepair == 0) {
    die("✅ All records already have checksums. No repair needed.\n");
}

echo "Found " . number_format($totalToRepair) . " records requiring checksum repair.\n";

// 3. Prepare Update Statement (Re-use for all chunks)
// Use simple ROWID = :rid without casting functions
$updateSql = "UPDATE ATTENDANCE_DATA SET CHECKSUM = :checksum WHERE ROWID = :rid";
$updateStmt = oci_parse($conn, $updateSql);

// Bind to stable variables
$currChecksum = "                                "; // 32 chars
$currRid = ""; 
oci_bind_by_name($updateStmt, ":checksum", $currChecksum);
oci_bind_by_name($updateStmt, ":rid", $currRid);

$overallCount = 0;
$chunkSize = 25000; 
$batchSize = 500;  

while ($overallCount < $totalToRepair) {
    // Fetch a chunk - Use RAW ROWID
    $fetchSql = "SELECT ROWID as RID, BADGENUMBER, TO_CHAR(CHECKTIME, 'YYYY-MM-DD HH24:MI:SS') as CTIME, MACHINENUMBER 
                 FROM ATTENDANCE_DATA 
                 WHERE CHECKSUM IS NULL AND ROWNUM <= $chunkSize";
    
    $fetchStmt = oci_parse($conn, $fetchSql);
    if (!@oci_execute($fetchStmt)) {
        $e = oci_error($fetchStmt);
        echo "❌ Chunk Fetch Error: " . ($e['message'] ?? 'Unknown') . "\n";
        break;
    }
    
    $chunkProcessed = 0;
    while ($row = oci_fetch_assoc($fetchStmt)) {
        // Generate Checksum
        $currChecksum = md5(trim($row['BADGENUMBER']) . '|' . trim($row['CTIME']) . '|' . trim($row['MACHINENUMBER']));
        $currRid = $row['RID'] ?? $row['rid'] ?? null;
        
        if (!$currRid) continue;

        // Execute update
        if (!@oci_execute($updateStmt, OCI_NO_AUTO_COMMIT)) {
            $e = oci_error($updateStmt);
            // Skip unique constraint (code 1) - means row already exists or duplicate checksum
            if (isset($e['code']) && $e['code'] != 1) {
                // For other errors, just log silently every 100 to avoid flooding
                if ($overallCount % 100 == 0) {
                    echo "\n[!] Skip/Error: " . trim($e['message']) . "";
                }
            }
        }
        
        $chunkProcessed++;
        $overallCount++;
        
        if ($chunkProcessed % $batchSize == 0) {
            oci_commit($conn);
            echo ".";
        }
    }
    
    oci_commit($conn);
    oci_free_statement($fetchStmt);
    echo " [" . number_format($overallCount) . "/" . number_format($totalToRepair) . "] ";
    
    if ($chunkProcessed == 0) break;
}

oci_free_statement($updateStmt);
oci_close($conn);

echo "\n✅ Repair Task Finished.\n";
?>
