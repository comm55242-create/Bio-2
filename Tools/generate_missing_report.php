<?php
/**
 * Generate Missing Users Report (CSV) - NAME + DATE + DEVICE MATCH
 * 
 * Logic: Compare Daily Punches using NAME + DATE + DEVICE NAME.
 *        As requested, strict match on these 3 columns.
 * Output: missing_users_report.csv
 */

ini_set('memory_limit', '4G');

if ($argc < 3) {
    die("Usage: php generate_missing_report.php <ManagerFile> <MyFile>\n");
}

$fileMgr = $argv[1];
$fileMine = $argv[2];
$outputCsv = 'missing_users_report.csv';

if (!file_exists($fileMgr)) die("❌ Manager file not found.\n");
if (!file_exists($fileMine)) die("❌ My file not found.\n");

function parseDateKey($dateStr) {
    if (strpos($dateStr, '-') !== false && strlen($dateStr) >= 10) {
        $try = substr($dateStr, 0, 10);
        $ts = strtotime($try);
        if ($ts) return date('Y-m-d', $ts);
     }

    $ts = strtotime($dateStr);
    if (!$ts) {
        $clean = str_replace('/', '-', $dateStr);
        $ts = strtotime($clean);
    }
    return $ts ? date('Y-m-d', $ts) : 'INVALID';
}

function normalizeStr($str) {
    return trim(strtoupper($str));
}

echo "=== Missing Users Report (Name+Date+Device) ===\n";
echo "Output: $outputCsv\n\n";

// --- 1. SCAN PIPELINE FILE ---
echo "Loading Pipeline Data... ";
$mineCounts = [];
$h = fopen($fileMine, 'r');
$header = fgetcsv($h); 

// Pipeline Cols: 0=USERID, 1=Name, 2=Date/Time, 3=DevNo, 4=DevName
$colName = 1; 
$colTime = 2; 
$colDevName = 4;

$countMe = 0;
while (($row = fgetcsv($h)) !== false) {
    if (!isset($row[$colName]) || !isset($row[$colTime])) continue;
    
    $name = normalizeStr($row[$colName]);
    $date = parseDateKey($row[$colTime]);
    $device = isset($row[$colDevName]) ? normalizeStr($row[$colDevName]) : '';
    
    // Debug first 5 rows
    if ($countMe < 5) echo "  - Pipeline: Name='$name', Date='$date', Device='$device'\n";
    
    if ($date !== 'INVALID' && $name !== '') {
        $key = $name . '|' . $date . '|' . $device;
        if (!isset($mineCounts[$key])) $mineCounts[$key] = 0;
        $mineCounts[$key]++;
    }
    $countMe++;
}
fclose($h);
echo "Done ($countMe rows).\n";

// --- 2. SCAN MANAGER FILE ---
echo "Scanning Manager Data... ";
$mgrCounts = [];
$h = fopen($fileMgr, 'r');
$headerMgr = fgetcsv($h);

// Manager Cols: 0=ID, 1=Name, 2=Date/Time, 3=DevNo, 4=DevName
$mColName = 1; 
$mColTime = 2; 
$mColDevN = 4; 

$countMgr = 0;
while (($row = fgetcsv($h)) !== false) {
    $nameRaw = isset($row[$mColName]) ? $row[$mColName] : '';
    $name = normalizeStr($nameRaw);
    $date = parseDateKey(isset($row[$mColTime]) ? $row[$mColTime] : '');
    $device = isset($row[$mColDevN]) ? normalizeStr($row[$mColDevN]) : '';
    
    // Debug first 5 rows
    if ($countMgr < 5) echo "  - Manager:  Name='$name', Date='$date', Device='$device'\n";

    if ($date !== 'INVALID' && $name !== '') {
        $key = $name . '|' . $date . '|' . $device;
        
        if (!isset($mgrCounts[$key])) {
            $mgrCounts[$key] = [
                'count' => 0,
                'name_display' => $nameRaw,
                'date' => $date,
                'device' => $device,
                'row_data' => $row // Keep referenced data
            ];
        }
        $mgrCounts[$key]['count']++;
    }
    $countMgr++;
}
fclose($h);
echo "Done ($countMgr rows).\n";

// --- 3. COMPARE ---
echo "Analyzing...\n";

$fp = fopen($outputCsv, 'w');
fputcsv($fp, ['Name', 'Missing Count', 'Date', 'Device Name', 'Status']);

$totalEntries = 0;
$totalMissingPunches = 0;

foreach ($mgrCounts as $key => $data) {
    $mCount = $data['count'];
    $pCount = isset($mineCounts[$key]) ? $mineCounts[$key] : 0;
    
    if ($mCount > $pCount) {
        $diff = $mCount - $pCount;
        $totalMissingPunches += $diff;
        
        $status = ($pCount == 0) ? "Totally Missing" : "Partial (Only $pCount found)";
        
        fputcsv($fp, [
            $data['name_display'], 
            $diff, 
            $data['date'], 
            $data['device'], 
            $status
        ]);
        $totalEntries++;
    }
}

fclose($fp);

echo "\n-----------------------------\n";
echo "Analysis Complete (Name+Date+Device).\n";
echo "Total Missing Lines:   $totalEntries\n";
echo "Total Missing Punches: $totalMissingPunches\n";
echo "Report Saved To:       $outputCsv\n";
echo "-----------------------------\n";
?>
