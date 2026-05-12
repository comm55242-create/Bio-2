<?php
/**
 * Reset Database and Reload from CSV
 * 
 * Purpose:
 * When the Database gets out of sync with the CSV (e.g. holds history or orphaned data),
 * this script NUKES the table and reloads exactly what is in the CSV.
 * 
 * Outcome:
 * DB Count will match CSV Count (minus strict duplicates).
 */

require_once __DIR__ . '/../config.php';
set_time_limit(0);

echo "=== DATABASE FACTORY RESET ===\n";
echo "Warning: This will DELETE ALL DATA in 'ATTENDANCE_LOG' and reload from the latest CSV.\n";
echo "There is no undo.\n\n";

$conn = getOracleConnection();
if (!$conn) die("❌ Connect Failed.\n");

// 1. Find CSV
$csvFile = "C:\\Users\\Administrator\\Desktop\\Attendance\\ATTENDANCE " . date('d-m-Y') . ".csv";
// Fallback to finding latest
if (!file_exists($csvFile)) {
    $files = glob("C:\\Users\\Administrator\\Desktop\\Attendance\\ATTENDANCE *.csv");
    if ($files) {
        $csvFile = end($files); // Last one
    } else {
        die("❌ No CSV file found to reload from.\n");
    }
}
echo "Reloading from: " . basename($csvFile) . "\n\n";

// 2. Truncate
echo "Step 1: Wiping Database...\n";
$sql = "TRUNCATE TABLE ATTENDANCE_LOG";
$stmt = oci_parse($conn, $sql);
if (oci_execute($stmt)) {
    echo "✅ Table TRUNCATED (0 records).\n";
} else {
    $e = oci_error($stmt);
    die("❌ Truncate failed: " . $e['message'] . "\n");
}
oci_close($conn);

// 3. Trigger Sync
echo "Step 2: running oracle_sync.php...\n";
// Pass the specific file to ensure it picks the right one
$cmd = "php " . __DIR__ . "\\oracle_sync.php \"$csvFile\"";
passthru($cmd);

echo "\n=== RESET COMPLETE ===\n";
echo "Database should now match CSV (excluding strict duplicates).\n";
?>
