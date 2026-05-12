<?php
/**
 * Verification Script: Random Sample Check
 * 
 * 1. Finds the latest CSV export.
 * 2. Picks 5 random rows.
 * 3. Checks if they exist in Oracle (using UserID + CheckTime).
 */

require_once __DIR__ . '/../config.php';

// --- 1. Find CSV ---
$searchDirs = [
    EXPORT_DIR,
    'C:\Users\Administrator\Desktop\Attendance'
];

$latestFile = null;
$latestTime = 0;

foreach ($searchDirs as $dir) {
    if (!is_dir($dir)) continue;
    $files = glob($dir . DIRECTORY_SEPARATOR . '*.csv');
    foreach ($files as $file) {
        $mtime = filemtime($file);
        if ($mtime > $latestTime) {
            $latestTime = $mtime;
            $latestFile = $file;
        }
    }
}

if (!$latestFile) {
    die("❌ Error: No CSV files found in " . implode(', ', $searchDirs) . "\n");
}

echo "Using Export File: " . basename($latestFile) . "\n";
echo "Full Path: $latestFile\n";
echo "============================================\n";

// --- 2. Pick Random Rows ---
$lines = file($latestFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
if (count($lines) < 2) die("❌ Error: CSV is empty or header-only.\n");

// Remove header
$header = array_shift($lines);
$totalRows = count($lines);

echo "Total CSV Records: " . number_format($totalRows) . "\n";
echo "Checking 5 random samples...\n\n";

$samples = [];
if ($totalRows <= 5) {
    $samples = $lines;
} else {
    $randomKeys = array_rand($lines, 5);
    foreach ($randomKeys as $key) {
        $samples[] = $lines[$key];
    }
}

// --- 3. Verify in Oracle ---
$conn = getOracleConnection();
if (!$conn) die(print_r(oci_error(), true));

$passed = 0;
foreach ($samples as $line) {
    // CSV Format: USER ID, Name, Date/Time, Machine Number, Device Name
    $data = str_getcsv($line);
    
    $userId = $data[0] ?? 'Unknown';
    $rawTime = $data[2] ?? 'Unknown'; // e.g., "01/27/26 10:37 AM" or "2026-01-27 10:37"
    
    // Convert CSV Time to Oracle Date format matches
    // Note: CSV format from export_zkserver_to_csv is date('m/d/y h:i A') => '01/27/26 10:37 AM'
    // Oracle TO_DATE format matches this: 'MM/DD/YY HH:MI AM'
    
    echo "Checking: User $userId @ $rawTime ... ";
    
    $sql = "SELECT COUNT(*) AS CNT FROM ATTENDANCE_LOG 
            WHERE USER_ID = :uid 
            AND CHECK_TIME = TO_DATE(:ctime, 'MM/DD/YY HH:MI AM')";
            
    $stmt = oci_parse($conn, $sql);
    oci_bind_by_name($stmt, ':uid', $userId);
    oci_bind_by_name($stmt, ':ctime', $rawTime);
    oci_execute($stmt);
    
    $row = oci_fetch_assoc($stmt);
    if ($row['CNT'] > 0) {
        echo "✅ FOUND\n";
        $passed++;
    } else {
        echo "❌ MISSING\n";
    }
}

echo "============================================\n";
if ($passed === count($samples)) {
    echo "✅ VERIFICATION PASSED: $passed/" . count($samples) . " records found.\n";
} else {
    echo "⚠️  VERIFICATION FAILED: Only $passed/" . count($samples) . " records found.\n";
}

oci_close($conn);
?>
