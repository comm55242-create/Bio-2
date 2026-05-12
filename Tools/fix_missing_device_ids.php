<?php
// fix_missing_device_ids.php
// Purpose: Populate missing DEVICE_NO in ATTENDANCE_LOG based on DEVICE_NAME
// Source: exports/device_master_list_synced.csv

require_once __DIR__ . '/../config.php'; 

echo "========== FIX MISSING DEVICE IDs ==========\n";

$csvFile = __DIR__ . '/exports/device_master_list_synced.csv';
if (!file_exists($csvFile)) {
    die("❌ Error: Device Master List not found at $csvFile\n");
}

// 1. Load CSV Map
echo "Loading Device Map...\n";
$deviceMap = []; // 'NAME' -> 'ID'
$handle = fopen($csvFile, "r");
$header = fgetcsv($handle); // Skip Header

while (($data = fgetcsv($handle)) !== false) {
    // 0=ID, 1=NAME
    if (isset($data[0]) && isset($data[1])) {
        $id = trim($data[0]);
        $name = strtoupper(trim($data[1]));
        if (!empty($id) && !empty($name)) {
            $deviceMap[$name] = $id;
        }
    }
}
fclose($handle);
echo "✅ Loaded " . count($deviceMap) . " devices.\n";

// 2. Connect Oracle
$conn = getOracleConnection();
if (!$conn) die("❌ Connect Failed.\n");

// 3. Update Oracle
echo "Updating Oracle Database (Filling NULL Device IDs)...\n";

$sql = "UPDATE ATTENDANCE_LOG SET DEVICE_NO = :newid WHERE DEVICE_NAME = :dname";
$stmt = oci_parse($conn, $sql);

$totalUpdated = 0;

foreach ($deviceMap as $name => $id) {
    oci_bind_by_name($stmt, ":newid", $id);
    oci_bind_by_name($stmt, ":dname", $name);
    
    if (oci_execute($stmt, OCI_COMMIT_ON_SUCCESS)) { // Allow auto-commit per update
        $rows = oci_num_rows($stmt);
        if ($rows > 0) {
            echo "updated $name -> ID $id ($rows records)\n";
            $totalUpdated += $rows;
        }
    } else {
        $e = oci_error($stmt);
        echo "❌ Error updating $name: " . $e['message'] . "\n";
    }
}

echo "========== DONE ==========\n";
echo "Total Records Fixed: " . number_format($totalUpdated) . "\n";

oci_free_statement($stmt);
oci_close($conn);
