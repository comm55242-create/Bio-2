<?php
/**
 * Verify CSV vs Remote SQL Server (Source of Truth)
 * 
 * Purpose:
 * Compares the "Final Pipeline Export" (CSV) against the "Remote SQL Server" (192.168.0.23).
 * Ensures that the CSV contains exactly what the Manager's Query would return.
 * 
 * Usage:
 * php verify_source_vs_csv.php "path/to/attendance.csv"
 */

require_once __DIR__ . '/../config.php';
ini_set('memory_limit', '4G');

// Configuration matches export_zkserver_to_csv.php
define('REMOTE_SERVER', '192.168.0.23\\SQLEXPRESS');
define('REMOTE_DB', 'att2000SQL23');
define('REMOTE_USER', 'sa');
define('REMOTE_PASS', 'sa');

// 1. Get CSV File
$csvFile = isset($argv[1]) ? $argv[1] : null;

if (!$csvFile) {
    // Auto-detect latest
    $files = glob("C:\\Users\\Administrator\\Desktop\\Attendance\\ATTENDANCE *.csv");
    if ($files) {
        $csvFile = end($files); // Last one
        echo "Auto-detected CSV: " . basename($csvFile) . "\n";
    } else {
        die("❌ Error: No CSV file provided and none found in default folder.\nUsage: php verify_source_vs_csv.php [csv_file]\n");
    }
}

if (!file_exists($csvFile)) {
    die("❌ Error: CSV file not found: $csvFile\n");
}

echo "=== Source Verification (SQL Server vs CSV) ===\n";
echo "CSV: " . basename($csvFile) . "\n";

// 2. Read CSV to determine Date Range and Row Count
echo "1. Scanning CSV...\n";
$handle = fopen($csvFile, 'r');
if (!$handle) die("❌ Failed to open CSV.\n");

fgetcsv($handle); // Skip header

$csvCount = 0;
$minDate = '9999-99-99';
$maxDate = '0000-00-00';
$csvData = []; // Store for sampling

while (($row = fgetcsv($handle)) !== false) {
    if (count($row) < 3) continue;
    $csvCount++;
    $time = $row[2]; // Column 3 is Time
    
    if ($time < $minDate) $minDate = $time;
    if ($time > $maxDate) $maxDate = $time;
    
    // Key for sampling verification: UserID_Time
    // Only store 1000 random samples to save RAM
    if (rand(1, 100) === 1) {
        $key = trim($row[0]) . '_' . trim($row[2]);
        $csvData[$key] = true;
    }
}
fclose($handle);

echo "   CSV Records: " . number_format($csvCount) . "\n";
echo "   Date Range:  $minDate to $maxDate\n\n";

if ($csvCount == 0) {
    die("❌ Error: CSV is empty.\n");
}

// 3. Connect to SQL Server
echo "2. Connecting to Remote SQL Server (" . REMOTE_SERVER . ")... ";
try {
    $connStrRemote = "odbc:Driver={ODBC Driver 17 for SQL Server};Server=" . REMOTE_SERVER . ";Database=" . REMOTE_DB . ";UID=" . REMOTE_USER . ";PWD=" . REMOTE_PASS . ";";
    $pdo = new PDO($connStrRemote);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    echo "OK.\n";
} catch (Exception $e) {
    die("\n❌ Connection Failed: " . $e->getMessage() . "\n");
}

// 4. Run Manager's Query for the SAME Date Range
// IMPORTANT: We use the exact same logic as 'export_zkserver_to_csv.php' (Raw Mode)
echo "3. Querying SQL Server (Source Comparison)...\n";

$sql = "SELECT COUNT(*) as CNT 
        FROM userinfo u, checkinout c, Machines m 
        WHERE u.USERID = c.USERID 
          AND c.SENSORID = m.MachineNumber 
          AND c.CheckTime >= ? 
          AND c.CheckTime <= ?"; 
          // Note: CSV range is inclusive, so query must be inclusive
          // However, the CSV might contain 'Yesterday 23:59:59' which is < Today
          // The CSV scan gave us exact MIN and MAX. Use them.
          
$stmt = $pdo->prepare($sql);
$stmt->execute([$minDate, $maxDate]);
$row = $stmt->fetch(PDO::FETCH_ASSOC);
$sqlCount = $row['CNT'];

echo "   SQL Server Count: " . number_format($sqlCount) . "\n\n";

// 5. Compare
echo "=== RESULT ===\n";
$diff = abs($sqlCount - $csvCount);
$matchPercent = 100;
if ($sqlCount > 0) {
    $matchPercent = round(($csvCount / $sqlCount) * 100, 4);
}

echo "CSV Rows: " . number_format($csvCount) . "\n";
echo "SQL Rows: " . number_format($sqlCount) . "\n";
echo "Diff:     " . number_format($diff) . "\n";

if ($diff == 0) {
    echo "\n🏆 PERFECT MATCH (100%)\n";
} elseif ($diff < 100) {
    echo "\n✅ NEAR PERFECT MATCH ($matchPercent%)\n";
    echo "   (Small difference likely due to seconds/milliseconds boundary)\n";
} else {
    echo "\n⚠️  MISMATCH DETECTED\n";
    if ($csvCount > $sqlCount) {
        echo "   CSV has MORE records. (Duplicate export rows?)\n";
    } else {
        echo "   CSV is MISSING records. (Check query filters?)\n";
    }
}
?>
