<?php
/**
 * Analyze Missing Users (Robust)
 * 
 * Logic: Compares "Punch Count per User per Day".
 * Bypasses exact timestamp matching issues.
 */

ini_set('memory_limit', '4G');

if ($argc < 3) {
    die("Usage: php analyze_missing_users.php <ManagerFile> <MyFile>\n");
}

$fileMgr = $argv[1];
$fileMine = $argv[2];

if (!file_exists($fileMgr)) die("❌ Manager file not found.\n");
if (!file_exists($fileMine)) die("❌ My file not found.\n");

function parseDateKey($dateStr) {
    $ts = strtotime($dateStr);
    if (!$ts) {
        $clean = str_replace('/', '-', $dateStr);
        $ts = strtotime($clean);
    }
    return $ts ? date('Y-m-d', $ts) : 'INVALID';
}

echo "=== Missing User Analyzer ===\n";
echo "Comparing Daily Punch Counts per User...\n\n";

// 1. Load Mine
echo "Loading My Pipeline Data... ";
$mineCounts = []; // [UserID][Date] = Count
$h = fopen($fileMine, 'r');
fgetcsv($h); // Skip header
$countMine = 0;
while (($row = fgetcsv($h)) !== false) {
    // Mine: 0=ID, 2=Time
    $uid = trim($row[0]);
    $date = parseDateKey(trim($row[2]));
    
    if ($date !== 'INVALID') {
        if (!isset($mineCounts[$uid][$date])) $mineCounts[$uid][$date] = 0;
        $mineCounts[$uid][$date]++;
    }
    $countMine++;
}
fclose($h);
echo "Done ($countMine rows).\n";

// 2. Scan Manager
echo "Scanning Manager Data... ";
$mgrCounts = [];
$h = fopen($fileMgr, 'r');
fgetcsv($h); 
$countMgr = 0;
while (($row = fgetcsv($h)) !== false) {
    // Manager: 0=ID, 2=Time
    $uid = trim($row[0]);
    $date = parseDateKey(trim($row[2]));
    
    if ($date !== 'INVALID') {
        if (!isset($mgrCounts[$uid][$date])) $mgrCounts[$uid][$date] = 0;
        $mgrCounts[$uid][$date]++;
    }
    $countMgr++;
}
fclose($h);
echo "Done ($countMgr rows).\n";

// 3. Compare
echo "Analyzing Differences...\n\n";

$missingUsers = []; // [UserID] = TotalMissingCount
$totalMissingPunches = 0;

foreach ($mgrCounts as $uid => $dates) {
    foreach ($dates as $date => $mCount) {
        $pCount = isset($mineCounts[$uid][$date]) ? $mineCounts[$uid][$date] : 0;
        
        if ($mCount > $pCount) {
            $diff = $mCount - $pCount;
            if (!isset($missingUsers[$uid])) $missingUsers[$uid] = 0;
            $missingUsers[$uid] += $diff;
            $totalMissingPunches += $diff;
        }
    }
}

// 4. Output
echo "--- MISSING USER SUMMARY ---\n";
echo "User ID    | Missing Punches\n";
echo "-----------|----------------\n";

ksort($missingUsers);

foreach ($missingUsers as $uid => $count) {
    echo str_pad($uid, 10) . " | " . $count . "\n";
}

echo "\n-----------------------------\n";
echo "Total Unique Users Affected: " . count($missingUsers) . "\n";
echo "Total Missing Punches:       " . $totalMissingPunches . "\n";
echo "-----------------------------\n";
?>
