<?php
/**
 * Export Anomalies Report
 * 
 * Generates a CSV containing:
 * 1. Mismatches (CSV vs DB)
 * 2. Invalid Names (Numeric AND Length < 7)
 */

require_once __DIR__ . '/../config.php';
ini_set('memory_limit', '2G');

// --- 1. Find Latest CSV ---
$searchDirs = [EXPORT_DIR, 'C:\Users\Administrator\Desktop\Attendance'];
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

if (!$latestFile) die("❌ Error: No CSV files found.\n");

echo "Source CSV: " . basename($latestFile) . "\n";

// --- 2. Load Oracle Reference ---
echo "Loading Oracle Data... ";
$conn = getOracleConnection();
$sql = "SELECT USER_ID, NAME, TO_CHAR(CHECK_TIME, 'YYYY-MM-DD HH24:MI:SS') as CTIME, DEVICE_NO, DEVICE_NAME 
        FROM ATTENDANCE_LOG";
$stmt = oci_parse($conn, $sql);
oci_execute($stmt);

$dbMap = [];
while ($row = oci_fetch_assoc($stmt)) {
    $key = trim($row['USER_ID']) . '|' . trim($row['CTIME']);
    $dbMap[$key] = [
        'name' => trim($row['NAME']),
        'device_no' => trim($row['DEVICE_NO']),
        'device_name' => trim($row['DEVICE_NAME'])
    ];
}
oci_close($conn);
echo "Done.\n";

// --- 3. Process Logic ---
$outFile = __DIR__ . "/Anomalies_Report_" . date('Y-m-d_Hi') . ".csv";
$fpOut = fopen($outFile, 'w');
fputcsv($fpOut, ['USER_ID', 'CHECK_TIME', 'CSV_NAME', 'DB_NAME', 'ISSUE_TYPE', 'DETAILS']);

$handle = fopen($latestFile, "r");
fgetcsv($handle); // Skip Header

$count = 0;
$anomalies = 0;

echo "Processing...\n";
while (($data = fgetcsv($handle)) !== false) {
    $userId = trim($data[0]);
    $name = trim($data[1]);
    $csvTime = trim($data[2]); 
    $deviceNo = trim($data[3]);
    $deviceName = trim($data[4]);
    
    $key = $userId . '|' . $csvTime;
    
    $issues = [];
    $isMismatch = false;
    $isBadName = false;
    
    // Check 1: Bad Name Logic
    // "Any name that is less than 7 digits or does not contains letters eg,8968"
    // Interpretation: If it is PURELY NUMERIC and LENGTH < 7, it is an error.
    // If it contains letters (e.g. SBP376), it is OK regardless of length.
    if (ctype_digit($name) && strlen($name) < 7) {
        $isBadName = true;
        $issues[] = "Short Numeric Name (<7 digits)";
    }
    
    // Check 2: Mismatch
    $dbName = "N/A (Missing in DB)";
    if (isset($dbMap[$key])) {
        $dbRec = $dbMap[$key];
        $dbName = $dbRec['name'];
        
        // Compare Name (Case-insensitive)
        if (strcasecmp($dbRec['name'], $name) !== 0) {
            $isMismatch = true;
            $issues[] = "Name Mismatch (DB: $dbName vs CSV: $name)";
        }
        // Compare Device
        if ($dbRec['device_no'] != $deviceNo) {
            $isMismatch = true;
            $issues[] = "Device Mismatch";
        }
    } else {
        $isMismatch = true;
        $issues[] = "Missing Record";
    }
    
    if ($isMismatch || $isBadName) {
        $anomalies++;
        fputcsv($fpOut, [
            $userId,
            $csvTime,
            $name,
            $dbName,
            implode(' + ', ($isMismatch ? ['Mismatch'] : []) + ($isBadName ? ['BadName'] : [])),
            implode('; ', $issues)
        ]);
    }
    
    $count++;
    if ($count % 50000 == 0) echo "   $count...\n";
}

fclose($handle);
fclose($fpOut);

echo "\nDone. Found $anomalies anomalies.\n";
echo "Report saved to: $outFile\n";
?>
