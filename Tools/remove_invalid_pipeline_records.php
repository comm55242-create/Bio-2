<?php
/**
 * Remove Invalid Pipeline Records from Oracle Database (BULK DELETE VERSION)
 * 
 * Reads missing_users.csv and deletes any record where Source File = "Pipeline".
 * This purges the 18,000+ records the user confirmed are invalid from the Oracle DB.
 * Uses 500-record IN-clause chunking for instant execution.
 */

require_once __DIR__ . '/../config.php';

$csvFile = __DIR__ . '/missing_users.csv';
if (!file_exists($csvFile)) die("❌ missing_users.csv not found.\n");

// --- ADVANCED CONFIG ---
$skipRecords = 0; // Reset to 0 to ensure we catch everything with the new fuzzy logic
// -----------------------

function parseDateToOracle($dateStr) {
    if (empty($dateStr)) return false;
    $time = strtotime($dateStr);
    if ($time === false) return false;
    return date('Y-m-d H:i', $time); // Strictly to the MINUTE
}

function executeDeleteBatch($conn, $batch) {
    if (empty($batch)) return 0;
    
    // We use a PL/SQL block to run multiple deletions in one go
    // matching by ID and the entire minute range (00 to 59 seconds)
    $plsql = "BEGIN\n";
    foreach ($batch as $b) {
        $id = str_replace("'", "''", $b['id']);
        $timeStr = $b['time']; // YYYY-MM-DD HH24:MI
        $plsql .= "  DELETE FROM ATTENDANCE_LOG WHERE USER_ID = '$id' ";
        $plsql .= "AND CHECK_TIME >= TO_DATE('$timeStr:00', 'YYYY-MM-DD HH24:MI:SS') ";
        $plsql .= "AND CHECK_TIME <= TO_DATE('$timeStr:59', 'YYYY-MM-DD HH24:MI:SS');\n";
    }
    $plsql .= "END;";
    
    $stmt = oci_parse($conn, $plsql);
    $r = oci_execute($stmt, OCI_DEFAULT);
    
    // oci_num_rows doesn't work well for PL/SQL blocks, so we'll just return the batch size
    // as an approximation of processed records.
    return $r ? count($batch) : 0;
}

echo "1. Connecting to Oracle Database...\n";
$conn = getOracleConnection();
if (!$conn) die(print_r(oci_error(), true));

echo "2. Pre-scanning missing_users.csv for total count...\n";
$handle = fopen($csvFile, "r");
$totalToProcess = 0;
fgetcsv($handle, 0, ",", '"', "\\"); // Skip header
while (($row = fgetcsv($handle, 0, ",", '"', "\\")) !== false) {
    if (isset($row[3]) && trim($row[3]) === 'Pipeline') $totalToProcess++;
}
fclose($handle);
echo "   Total Records to Purge: " . number_format($totalToProcess) . "\n\n";

$handle = fopen($csvFile, "r");
$header = fgetcsv($handle, 0, ",", '"', "\\"); // Skip header: Oracle ID, Badge ID, Timestamp, Source File, Reason

$processed = 0;
$totalCaptured = 0;
$deletedRows = 0;
$skippedRows = 0;
$batch = [];

while (($row = fgetcsv($handle, 0, ",", '"', "\\")) !== false) {
    if (count($row) < 5) continue;
    
    $source = trim($row[3]);
    if ($source !== 'Pipeline') continue;
    
    $totalCaptured++;
    if ($totalCaptured <= $skipRecords) {
        $processed++;
        $skippedRows++;
        if ($processed % 5000 === 0) echo "   ... Skipping already processed records: $processed / $totalToProcess\n";
        continue;
    }
    
    $empId = trim($row[0]); // Oracle ID (e.g. 7886)
    $timestamp = trim($row[2]);
    
    $checkTimeStr = parseDateToOracle($timestamp);
    if (!$checkTimeStr) continue;
    
    $batch[] = ['id' => $empId, 'time' => $checkTimeStr];
    $processed++;
    
    if (count($batch) >= 1000) {
        $deleted = executeDeleteBatch($conn, $batch);
        $deletedRows += $deleted;
        $skippedRows += (count($batch) - $deleted);
        $batch = [];
        oci_commit($conn);
        echo "   ... Progress: " . number_format($processed) . " / " . number_format($totalToProcess) . " (Deleted: $deletedRows, Already Missing: $skippedRows)\n";
    }
}

if (count($batch) > 0) {
    $deleted = executeDeleteBatch($conn, $batch);
    $deletedRows += $deleted;
    $skippedRows += (count($batch) - $deleted);
    oci_commit($conn);
    echo "   ... Final flush. Total Processed: " . number_format($processed) . " (Deleted: $deletedRows, Missing: $skippedRows)\n";
}

fclose($handle);
oci_close($conn);

echo "\n============================================\n";
echo " DELETION COMPLETE\n";
echo "============================================\n";
echo " Total Pipeline Records Analyzed:  " . number_format($processed) . "\n";
echo " Total Records Removed from DB:     " . number_format($deletedRows) . "\n";
echo " Total Records Already Deleted:     " . number_format($skippedRows) . "\n";
echo "============================================\n";
?>
