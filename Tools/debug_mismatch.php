<?php
// debug_mismatch.php
// Usage: php debug_mismatch.php [device_csv] [final_csv]

$deviceFile = $argv[1] ?? 'exports/device_attendance_2026-02-02.csv';
$finalFile = $argv[2] ?? 'ATTENDANCE 02-02-2026.csv';

echo "Comparing:\n A: $deviceFile\n B: $finalFile\n\n";

if (!file_exists($deviceFile) || !file_exists($finalFile)) {
    die("Files not found.\n");
}

// Load Final Keys into Memory (UserID + Time)
echo "Loading Final CSV into memory...\n";
$finalKeys = [];
$h = fopen($finalFile, 'r');
fgetcsv($h); // Skip header
$countB = 0;
while (($row = fgetcsv($h)) !== false) {
    // Final: 0=ID, 1=Name, 2=Time
    // KEY CHANGE: Match by MINUTE (ignore seconds)
    $ts = strtotime(trim($row[2]));
    $key = trim($row[0]) . '_' . date('Y-m-d H:i', $ts);
    $finalKeys[$key] = true;
    $countB++;
}
fclose($h);
echo "Final CSV has $countB records.\n";

// Scan Device CSV and find missing
echo "Scanning Device/Source CSV...\n";
$h = fopen($deviceFile, 'r');
$header = fgetcsv($h); 

// Auto-Detect Columns (Same as Report Generator)
$colId = 0;
$colTime = 2;
$colDevName = 4;

if ($header && (in_array('DeviceName', $header) || in_array('DeviceID', $header))) {
    echo "(Detected Raw Device Export Format)\n";
    $colId = 2;
    $colTime = 3;
    $colDevName = 1;
} else {
    echo "(Detected Manager/Final Format)\n";
}

$countA = 0;
$missing = 0;

echo "\n--- MISSING RECORDS (First 10) ---\n";

while (($row = fgetcsv($h)) !== false) {
    if (!isset($row[$colTime])) continue;

    $uid = trim($row[$colId]);
    $time = trim($row[$colTime]);
    $deviceName = isset($row[$colDevName]) ? trim($row[$colDevName]) : 'Unknown';
    $deviceName = isset($row[4]) ? trim($row[4]) : 'Unknown';
    
    // Normalize to Y-m-d H:i (Minute Match)
    $ts = strtotime($time);
    $normTime = date('Y-m-d H:i', $ts);
    
    $key = $uid . '_' . $normTime;
    
    if (!isset($finalKeys[$key])) {
        $missing++;
        if ($missing <= 10) {
            echo "Missing: ID=$uid | Time=$time | Device=$deviceName\n";
        }
    }
    $countA++;
}
fclose($h);

echo "\n-----------------------------\n";
echo "Device Source Total: $countA\n";
echo "Final Output Total:  $countB\n";
echo "Total Missing:       $missing\n";
?>
