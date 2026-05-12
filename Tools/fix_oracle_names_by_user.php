<?php
/**
 * Fix Oracle Names (BY USER)
 * 
 * Strategy: Update NAME for each UNIQUE User ID, rather than each attendance record.
 *           Reduces 500,000 updates -> ~2,000 updates (assuming 2k employees).
 *           This is lightning fast ⚡.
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
echo " FIX ORACLE NAMES (USER-BASED ⚡)\n";
echo " Using Source: " . basename($csvFile) . "\n";
echo "========================================\n";

$conn = getOracleConnection();
if (!$conn) die("❌ DB Connection Failed.\n");

$handle = fopen($csvFile, 'r');
fgetcsv($handle); // Skip header

$users = [];
echo "Scanning CSV for unique users...\n";

while (($row = fgetcsv($handle)) !== false) {
    // CSV: 0=ID, 1=Name
    $id = trim($row[0]);
    $name = trim($row[1]);
    
    if (!empty($id) && !empty($name)) {
        // Store unique Name for ID
        // (Last seen name wins, which is fine since CSV is consistent)
        $users[$id] = $name;
    }
}
fclose($handle);

$totalUsers = count($users);
echo "✅ Found $totalUsers unique users.\n\n";
echo "Updating Oracle...\n";

$sql = "UPDATE ATTENDANCE_LOG SET NAME = :NewName WHERE USER_ID = :UserId";
$stmt = oci_parse($conn, $sql);

$count = 0;
foreach ($users as $id => $name) {
    oci_bind_by_name($stmt, ":NewName", $name);
    oci_bind_by_name($stmt, ":UserId", $id);
    
    if (oci_execute($stmt, OCI_NO_AUTO_COMMIT)) {
        $count++;
    } else {
        $e = oci_error($stmt);
        echo "Error Updating User $id: " . $e['message'] . "\n";
    }
    
    if ($count % 100 == 0) echo ".";
}

oci_commit($conn);
oci_free_statement($stmt);
oci_close($conn);

echo "\n\n✅ Done.\n";
echo "Updated Names for: $count Users.\n";
echo "========================================\n";
?>
