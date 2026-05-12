<?php
/**
 * Fix Oracle Names (FAST BATCH VERSION - PL/SQL)
 * 
 * Uses PL/SQL FORALL or standard Loop Binding.
 * Corrects ORA-01484 (Arrays must be bound to PL/SQL).
 */
require_once __DIR__ . '/../config.php';
ini_set('memory_limit', '1G');

// Find the latest export file
$files = glob(EXPORT_DIR . '/ATTENDANCE *.csv');
if (empty($files)) {
    die("❌ No export files found in " . EXPORT_DIR . "\n");
}
usort($files, function($a, $b) { return filemtime($b) - filemtime($a); });
$csvFile = $files[0];

echo "========================================\n";
echo " FIX ORACLE NAMES (FAST PL/SQL ⚡)\n";
echo " Using Source: " . basename($csvFile) . "\n";
echo "========================================\n";

$conn = getOracleConnection();
if (!$conn) die("❌ DB Connection Failed.\n");

// PL/SQL Block for Array Binding
$sql = "BEGIN
            FORALL i IN :UserId.FIRST .. :UserId.LAST
                UPDATE ATTENDANCE_LOG 
                SET NAME = :NewName(i)
                WHERE USER_ID = :UserId(i) 
                  AND CHECK_TIME = TO_DATE(:CheckTime(i), 'YYYY-MM-DD HH24:MI:SS')
                  AND DEVICE_NO = :DeviceNo(i);
        END;";

$stmt = oci_parse($conn, $sql);

// Batch Size
$BATCH_SIZE = 5000;

// Arrays for binding
$ids = [];
$names = [];
$times = [];
$devs = [];

$handle = fopen($csvFile, 'r');
fgetcsv($handle); // Skip header

$count = 0;
$batchCount = 0;

echo "Processing...\n";

while (($row = fgetcsv($handle)) !== false) {
    $ids[] = trim($row[0]);
    $names[] = trim($row[1]);
    $times[] = trim($row[2]);
    $devs[] = trim($row[3]);
    
    $batchCount++;
    $count++;
    
    if ($batchCount >= $BATCH_SIZE) {
        processBatch($stmt, $ids, $names, $times, $devs, $batchCount);
        $ids = []; $names = []; $times = []; $devs = [];
        $batchCount = 0;
        echo ".";
        if ($count % ($BATCH_SIZE * 10) == 0) echo " ($count)";
    }
}

if ($batchCount > 0) {
    processBatch($stmt, $ids, $names, $times, $devs, $batchCount);
}

oci_commit($conn);
fclose($handle);
oci_free_statement($stmt);
oci_close($conn);

echo "\n\n✅ Done.\n";
echo "Processed: " . number_format($count) . " records.\n";
echo "========================================\n";

function processBatch($stmt, &$ids, &$names, &$times, &$devs, $cnt) {
    oci_bind_array_by_name($stmt, ":UserId", $ids, $cnt, -1, SQLT_CHR);
    oci_bind_array_by_name($stmt, ":NewName", $names, $cnt, -1, SQLT_CHR);
    oci_bind_array_by_name($stmt, ":CheckTime", $times, $cnt, -1, SQLT_CHR);
    oci_bind_array_by_name($stmt, ":DeviceNo", $devs, $cnt, -1, SQLT_CHR);
    
    if (!oci_execute($stmt, OCI_NO_AUTO_COMMIT)) {
        $e = oci_error($stmt);
        echo "\nBatch Error: " . $e['message'] . "\n";
    }
}
?>
