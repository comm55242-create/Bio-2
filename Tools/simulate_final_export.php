<?php
/**
 * SIMULATION SCRIPT (With Manual ID Fixes)
 * 
 * Generates the "ATTENDANCE_RANGE_BADGES_...csv" file using the local device export
 * instead of Oracle (since Oracle is broken).
 * 
 * Usage: php simulate_final_export.php [StartDate] [EndDate]
 */

require_once __DIR__ . '/../config.php';
ini_set('memory_limit', '1G');

// === MANUAL ID OVERRIDES (Fixing Mismatches) ===
// Format: 'Device_ID' => 'Correct_Master_ID'
$manualMap = [
    '738' => '27',   // Fix for User 27 appearing as 738 (MA149)
    // Add more here if needed, e.g. '999' => '50',
];

// 1. Dates
$startDate = isset($argv[1]) ? $argv[1] : date('Y-m-01');
$endDate = isset($argv[2]) ? $argv[2] : date('Y-m-d');

echo "=== Simulating Final Export (With Manual Fixes) ===\n";
echo "Range: $startDate to $endDate\n";

// 2. Read Device CSV (Most Recent)
$files = glob("exports/device_attendance_*.csv");
usort($files, function($a, $b) { return filemtime($b) - filemtime($a); });
$deviceCsv = $files[0] ?? '';

if (!$deviceCsv || !file_exists($deviceCsv)) {
    die("Error: No device_attendance_*.csv found in exports/.\n");
}
echo "Reading from: $deviceCsv ... ";

$records = [];
if (($handle = fopen($deviceCsv, "r")) !== false) {
    fgetcsv($handle); // Skip header
    while (($data = fgetcsv($handle)) !== false) {
        // Python CSV Cols: USER_ID, NAME, CHECK_TIME, DEVICE_ID, DEVICE_NAME, etc.
        $time = $data[2];
        if (substr($time, 0, 10) >= $startDate && substr($time, 0, 10) <= $endDate) {
            $records[] = [
                'USER_ID' => $data[0],
                'NAME' => $data[1],
                'CHECK_TIME' => $time,
                'DEVICE_NO' => $data[3],
                'DEVICE_NAME' => $data[4]
            ];
        }
    }
    fclose($handle);
}
echo "OK (" . count($records) . " records).\n";

// 3. Write Output
$filename = "ATTENDANCE_RANGE_BADGES_{$startDate}_to_{$endDate}.csv";
$filepath = EXPORT_DIR . DIRECTORY_SEPARATOR . $filename; // Saves to Desktop/Attendance

echo "Writing to: $filepath ... ";
$fp = fopen($filepath, 'w');
// Header matches export_range_with_badges.php
fputcsv($fp, ['Master ID', 'USERID', 'Name', 'Date/Time', 'Device No', 'Device Name']);

$fixedCount = 0;
foreach ($records as $row) {
    $deviceId = $row['USER_ID'];
    
    // Check Manual Map first
    if (isset($manualMap[$deviceId])) {
        $masterId = $manualMap[$deviceId];
        $fixedCount++;
    } else {
        $masterId = $deviceId; // Default: Assume they match
    }

    fputcsv($fp, [
        $masterId,      // This matches Manager (e.g. 27)
        $deviceId,      // Original Device ID (e.g. 738)
        $row['NAME'],
        $row['CHECK_TIME'],
        $row['DEVICE_NO'],
        $row['DEVICE_NAME']
    ]);
}
fclose($fp);
echo "Done! (Fixed $fixedCount ID mismatches)\n";
?>
