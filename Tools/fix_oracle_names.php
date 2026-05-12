<?php
/**
 * Fix Oracle Names (Retrospective Update)
 * 
 * Problem: Old records (Jan 21 - Feb 10) have Name="MA149". 
 *          New Export (Feb 13) has Name="Anyidoho" but Oracle Sync SKIPS them (duplicate check).
 * Solution: FORCE UPDATE the Name for existing records based on the new CSV.
 */
require_once __DIR__ . '/../config.php';

// Find the latest export file
$files = glob(EXPORT_DIR . '/ATTENDANCE *.csv');
if (empty($files)) {
    die("❌ No export files found in " . EXPORT_DIR . "\n");
}
// Sort by modified time, newest first
usort($files, function($a, $b) {
    return filemtime($b) - filemtime($a);
});
$csvFile = $files[0];

echo "========================================\n";
echo " FIX ORACLE NAMES (Force Update)\n";
echo " Using Source: " . basename($csvFile) . "\n";
echo "========================================\n";

$conn = getOracleConnection();
if (!$conn) die("❌ DB Connection Failed.\n");

// Prepare UPDATE statement
// Match strictly on ID + Time + Device
$sql = "UPDATE ATTENDANCE_LOG 
        SET NAME = :NewName 
        WHERE USER_ID = :UserId 
          AND CHECK_TIME = TO_DATE(:CheckTime, 'YYYY-MM-DD HH24:MI:SS')
          AND DEVICE_NO = :DeviceNo";

$stmt = oci_parse($conn, $sql);

$handle = fopen($csvFile, 'r');
$header = fgetcsv($handle); // Skip Header

$count = 0;
$updated = 0;

echo "Processing...\n";

while (($row = fgetcsv($handle)) !== false) {
    // CSV: 0=ID, 1=Name, 2=Time, 3=DeviceNo, 4=DeviceName
    $id = trim($row[0]);
    $name = trim($row[1]);
    $time = trim($row[2]);
    $dev = trim($row[3]);
    
    // Bind
    oci_bind_by_name($stmt, ":NewName", $name);
    oci_bind_by_name($stmt, ":UserId", $id);
    oci_bind_by_name($stmt, ":CheckTime", $time);
    oci_bind_by_name($stmt, ":DeviceNo", $dev);
    
    $res = oci_execute($stmt, OCI_NO_AUTO_COMMIT); // Batch commit
    if ($res) {
        $affected = oci_num_rows($stmt);
        if ($affected > 0) {
            $updated += $affected;
        }
    }
    
    $count++;
    if ($count % 1000 == 0) echo ".";
}

oci_commit($conn); // Final Commit
fclose($handle);
oci_free_statement($stmt);
oci_close($conn);

echo "\n\n✅ Done.\n";
echo "Scanned: $count records.\n";
echo "Updated: $updated records (Names Fixed).\n";
echo "========================================\n";
?>
