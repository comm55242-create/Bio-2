<?php
/**
 * Fix Oracle Names (USER-BASED + BUNDLED ⚡⚡)
 * 
 * Strategy: Update NAME for each User ID, BUNDLED into blocks.
 *           Reduces 5400 roundtrips -> ~50 roundtrips.
 *           THIS IS THE FASTEST POSSIBLE METHOD.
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
echo " FIX ORACLE NAMES (FINAL VERSION ⚡⚡)\n";
echo " Using Source: " . basename($csvFile) . "\n";
echo "========================================\n";

$conn = getOracleConnection();
if (!$conn) die("❌ DB Connection Failed.\n");

$handle = fopen($csvFile, 'r');
fgetcsv($handle); // Skip header

$users = [];
echo "Scanning CSV for unique users...\n";

while (($row = fgetcsv($handle)) !== false) {
    if (!empty($row[0]) && !empty($row[1])) {
        $users[trim($row[0])] = clean(trim($row[1]));
    }
}
fclose($handle);

$totalUsers = count($users);
echo "✅ Found $totalUsers unique users.\n\n";
echo "Updating Oracle (Bundled)...\n";

$BATCH_SIZE = 100;
$count = 0;
$batchCount = 0;
$sqlBlock = "BEGIN \n";

foreach ($users as $id => $name) {
    $id = clean($id);
    
    // Efficiently update ALL records for this user in one go
    $sqlBlock .= "  UPDATE ATTENDANCE_LOG SET NAME = '$name' WHERE USER_ID = '$id'; \n";
    
    $batchCount++;
    $count++;
    
    if ($batchCount >= $BATCH_SIZE) {
        $sqlBlock .= "END;";
        executeBlock($conn, $sqlBlock);
        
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

oci_close($conn);

echo "\n\n✅ Done.\n";
echo "Optimized Updates for: $count Users.\n";
echo "========================================\n";

function clean($str) {
    return str_replace("'", "''", trim($str));
}

function executeBlock($conn, $sql) {
    $stmt = oci_parse($conn, $sql);
    if (!oci_execute($stmt)) { 
        $e = oci_error($stmt);
        echo "\n⚠️ Batch Error: " . $e['message'] . "\n";
    }
    oci_free_statement($stmt);
}
?>
