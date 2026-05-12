<?php
/**
 * Filter Missing Report - Show ONLY Online Devices
 * 
 * Usage: php filter_critical_missing.php
 */

$inputFile = 'missing_users_report.csv';
$outputFile = 'critical_online_missing.csv';

if (!file_exists($inputFile)) {
    die("Error: $inputFile not found. Run generate_missing_report.php first.\n");
}

// 1. Define Offline Devices (Blacklist)
// Based on logs from 2026-02-18
$offlineDevices = [
    'IT', 
    'CS', 
    'ASH', 
    'AFL', 
    'SUN', 
    'TC2', 
    'WHM', 
    'ASH-OTR', 'ASHOTR',
    'MM2-ART', 
    'LFS-CHOPBAR', 
    'UPSA', 
    'KS3', 
    'BAR', 
    'MSS-GYM', 
    'SPN-GYM'
];

echo "=== Filtering Missing Report ===\n";
echo "Filtering out " . count($offlineDevices) . " offline devices...\n";

$hIn = fopen($inputFile, 'r');
$hOut = fopen($outputFile, 'w');

// Header
$header = fgetcsv($hIn);
fputcsv($hOut, $header);

$kept = 0;
$skipped = 0;

while (($row = fgetcsv($hIn)) !== false) {
    // Columns: Name, Missing Count, Date, Device Name, Status
    $device = trim($row[3]); // Index 3 is Device Name
    
    if (in_array($device, $offlineDevices)) {
        $skipped++;
    } else {
        // This is an ONLINE device with missing data -> Critical!
        fputcsv($hOut, $row);
        $kept++;
    }
}

fclose($hIn);
fclose($hOut);

echo "Done.\n";
echo " - Skipped (Offline): $skipped rows\n";
echo " - Kept (Online/Critical): $kept rows\n";
echo "Report Saved To: $outputFile\n";
?>
