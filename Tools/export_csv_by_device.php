<?php
/**
 * Export Individual Device CSVs from Oracle Attendance Export
 * 
 * Reads the master attendance CSV from the desktop and splits it 
 * into multiple CSV files, one for each unique Device Name.
 * All files are saved into a dedicated subfolder on the desktop.
 */

require_once __DIR__ . '/../config.php';

// 1. Setup Date Range and Path
$startDate = isset($argv[1]) ? $argv[1] : date('Y-m-d', strtotime('-1 month'));
$endDate = isset($argv[2]) ? $argv[2] : date('Y-m-d');

$desktopPath = "C:\\Users\\Administrator\\Desktop\\Attendance";
$sourceFile = $desktopPath . DIRECTORY_SEPARATOR . "ATTENDANCE_RANGE_BADGES_{$startDate}_to_{$endDate}.csv";

if (!file_exists($sourceFile)) {
    die("❌ Error: Source file not found: $sourceFile\nPlease run export_range_with_badges.php first.\n");
}

// 2. Create the Split Directory
$timestamp = date('H-i-s');
$outputDir = $desktopPath . DIRECTORY_SEPARATOR . "Individual_Device_CSVs_" . date('Y-m-d') . "_{$timestamp}";
if (!is_dir($outputDir)) {
    mkdir($outputDir, 0777, true);
}

echo "============================================\n";
echo " INDIVIDUAL DEVICE CSV SPLITTER\n";
echo " Source: " . basename($sourceFile) . "\n";
echo " Output Folder: " . basename($outputDir) . "\n";
echo "============================================\n\n";

// 3. Process the CSV
$handle = fopen($sourceFile, "r");
$header = fgetcsv($handle); // Read header

$deviceHandles = [];
$totalRows = 0;
$deviceCounts = [];

echo "Processing records...\n";

while (($row = fgetcsv($handle)) !== false) {
    if (count($row) < 5) continue;

    $devName = trim($row[4]); // Device Name
    if (empty($devName)) $devName = "UNKNOWN_DEVICE";

    // Sanitize device name for filename
    $safeName = preg_replace('/[^a-zA-Z0-9_\-]/', '_', $devName);
    
    if (!isset($deviceHandles[$safeName])) {
        $filePath = $outputDir . DIRECTORY_SEPARATOR . "{$safeName}.csv";
        $deviceHandles[$safeName] = fopen($filePath, 'w');
        fputcsv($deviceHandles[$safeName], $header); // Write header to new file
        $deviceCounts[$safeName] = 0;
    }

    fputcsv($deviceHandles[$safeName], $row);
    $deviceCounts[$safeName]++;
    $totalRows++;
}

// 4. Cleanup
fclose($handle);
foreach ($deviceHandles as $h) {
    fclose($h);
}

echo "\n✅ Successfully split $totalRows records into " . count($deviceHandles) . " device files!\n";
echo "Exported Folder: $outputDir\n\n";

echo "--- BREAKDOWN ---\n";
foreach ($deviceCounts as $dev => $count) {
    echo str_pad($dev, 20) . " : " . number_format($count) . " records\n";
}
echo "-----------------\n";
?>
