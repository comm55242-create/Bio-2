<?php
/**
 * Fix Oracle Names (BUNDLED BATCH VERSION)
 * 
 * Strategy: Concatenate 100 UPDATE statements into one PL/SQL block.
 * Benefits: 
 *  - 100x fewer roundtrips than row-by-row.
 *  - Avoids OCI8 Array Binding bugs (ORA-01008/01484).
 *  - Proven speed and robustness.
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
echo " FIX ORACLE NAMES (BUNDLED VERSION)\n";
echo " Using Source: " . basename($csvFile) . "\n";
echo "========================================\n";

$conn = getOracleConnection();
if (!$conn) die("❌ DB Connection Failed.\n");

$handle = fopen($csvFile, 'r');
fgetcsv($handle); // Skip header

$BATCH_SIZE = 100; // 100 Updates per roundtrip
$count = 0;
$batchCount = 0;
$sqlBlock = "BEGIN \n";

echo "Processing...\n";

while (($row = fgetcsv($handle)) !== false) {
    // CSV: 0=ID, 1=Name, 2=Time, 3=DeviceNo
    $id = clean($row[0]);
    $name = clean($row[1]);
    $time = clean($row[2]); // e.g. "2026-02-13 14:00:00"
    $dev = clean($row[3]);
    
    // Only update if Name is likely valid (not empty)
    if (empty($name)) continue;

    $sqlBlock .= "  UPDATE ATTENDANCE_LOG 
                    SET NAME = '$name' 
                    WHERE USER_ID = '$id' 
                      AND CHECK_TIME = TO_DATE('$time', 'YYYY-MM-DD HH24:MI:SS') 
                      AND DEVICE_NO = '$dev'; \n";
    
    $batchCount++;
    $count++;
    
    if ($batchCount >= $BATCH_SIZE) {
        $sqlBlock .= "END;";
        executeBlock($conn, $sqlBlock);
        
        // Reset
        $sqlBlock = "BEGIN \n";
        $batchCount = 0;
        echo ".";
        if ($count % ($BATCH_SIZE * 10) == 0) echo " ($count)";
    }
}

// Process remaining
if ($batchCount > 0) {
    $sqlBlock .= "END;";
    executeBlock($conn, $sqlBlock);
}

fclose($handle);
oci_close($conn);

echo "\n\n✅ Done.\n";
echo "Processed: " . number_format($count) . " records.\n";
echo "========================================\n";

// Helper: Escape single quotes for SQL
function clean($str) {
    return str_replace("'", "''", trim($str));
}

function executeBlock($conn, $sql) {
    $stmt = oci_parse($conn, $sql);
    if (!oci_execute($stmt)) { // Auto-commit is fine for batches
        $e = oci_error($stmt);
        // If batch fails, we log it but continue (could be 1 bad record ruining 100, but rare here)
        echo "\n⚠️ Batch Error: " . $e['message'] . "\n";
    }
    oci_free_statement($stmt);
}
?>
