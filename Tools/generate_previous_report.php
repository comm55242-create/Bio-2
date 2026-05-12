<?php
/**
 * Generate Report for the PREVIOUS Payroll Cycle
 * 
 * Usage: php generate_previous_report.php
 * 
 * Logic:
 * Determines the date range for the LAST COMPLETED cycle and runs the full pipeline
 * for those specific dates.
 * 
 * Cycle Definition: 21st to 20th (approx)
 */

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/oracle_sync.php'; // Include for syncToOracle function

// 1. Calculate Dates for PREVIOUS Cycle
$currentDay = (int)date('d');
$currentMonth = (int)date('m');
$currentYear = (int)date('Y');

if ($currentDay >= 21) {
    // We are in a new cycle (e.g. Jan 21). Previous cycle ended yesterday.
    // Previous Cycle: 21st of Last Month to 19th of This Month
    // Example: On Jan 21, we want Dec 21 - Jan 19 (or 20)
    
    // Start: 21st of Last Month
    $prevMonth = $currentMonth - 1;
    $prevYear = $currentYear;
    if ($prevMonth < 1) { $prevMonth = 12; $prevYear--; }
    
    $startDate = sprintf('%04d-%02d-21', $prevYear, $prevMonth);
    
    // End: 19th of This Month (query uses < so 19 includes 18th)
    $endDate = sprintf('%04d-%02d-19', $currentYear, $currentMonth);
    
} else {
    // We are in the early part of a cycle (e.g. Jan 5).
    // Active cycle started Dec 21. 
    // PREVIOUS completed cycle was Nov 21 - Dec 20.
    
    // Start: 21st of 2 Months Ago
    $startMonth = $currentMonth - 2;
    $startYear = $currentYear;
    if ($startMonth < 1) { 
        $startMonth += 12; 
        $startYear--; 
    }
    // Handle wrap if startMonth became > 12 (not possible with -2 unless negative which we handled)
    // Actually if current is 1 (Jan), -2 is -1. 
    // Logic check:
    // If M=1 (Jan). M-2 = -1. Loop: -1 -> +12=11 (Nov). Y--. Correct.
    // If M=2 (Feb). M-2 = 0. Loop: 0 -> +12=12 (Dec). Y--. Correct.
    // My previous logic: "if ($startMonth < 1)" -> Add 12, Dec Year. Correct.
    // Double check logic block in string:
    /*
    $startMonth = $currentMonth - 2;
    $startYear = $currentYear;
    if ($startMonth < 1) { 
        $startMonth += 12; 
        $startYear--; 
    }
    */
    
    $startDate = sprintf('%04d-%02d-21', $startYear, $startMonth);
    
    // End: 20th of Last Month
    $endMonth = $currentMonth - 1;
    $endYear = $currentYear;
    if ($endMonth < 1) { $endMonth = 12; $endYear--; }
    
    $endDate = sprintf('%04d-%02d-19', $endYear, $endMonth);
}

echo "================================================\n";
echo "   GENERATING REPORT FOR PREVIOUS CYCLE\n";
echo "   Period: $startDate to $endDate\n";
echo "================================================\n\n";

// 2. Export CSV from ZKServer (Using CLI args)
echo "[Step 1] Exporting CSV from ZKTime Server...\n";
$scriptDir = __DIR__;
$phpExe = PHP_BINARY;
$cmd = "\"$phpExe\" \"$scriptDir\\export_zkserver_to_csv.php\" \"$startDate\" \"$endDate\"";
echo "Exec: $cmd\n";
passthru($cmd, $ret);

if ($ret != 0) {
    echo "Error: CSV export failed!\n";
    exit(1);
}

// 3. Sync to Oracle
// We need the filename. export_zkserver_to_csv.php uses today's date output.
// Filename = ATTENDANCE DD-MM-YYYY.csv
$todayStr = date('d-m-Y');
$csvFile = EXPORT_DIR . DIRECTORY_SEPARATOR . "ATTENDANCE {$todayStr}.csv";

if (!file_exists($csvFile)) {
    echo "Error: CSV file not found: $csvFile\n";
    exit(1);
}

echo "\n[Step 2] Syncing to Oracle...\n";
$syncResult = syncToOracle($csvFile);
echo "Oracle Sync: Inserted {$syncResult['inserted']}, Skipped {$syncResult['skipped']}\n";

// 4. Rename CSV File for Clarity
// export_zkserver_to_csv.php produces ATTENDANCE DD-MM-YYYY.csv
// We want to rename it to ATTENDANCE_REPORT_Start_to_End.csv
$newFilename = "ATTENDANCE_REPORT_" . str_replace('-', '', $startDate) . "_to_" . str_replace('-', '', $endDate) . ".csv";
$destFile = EXPORT_DIR . DIRECTORY_SEPARATOR . $newFilename;

if (copy($csvFile, $destFile)) {
    echo "\n================================================\n";
    echo "SUCCESS! Final CSV Report saved as:\n";
    echo "$destFile\n";
    echo "================================================\n";
} else {
    echo "\nWarning: Could not copy final report.\n";
}

