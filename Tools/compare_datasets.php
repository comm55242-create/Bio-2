<?php
/**
 * Comparison Tool: Manager Data (Source of Truth) vs Pipeline Data
 * 
 * Goal: Identify records present in Manager's File but MISSING in Pipeline File.
 * Usage: php compare_datasets.php [ManagerFile] [PipelineFile]
 */

// Basic Config
ini_set('memory_limit', '2G');

// Default Paths (Adjust if needed)
$managerFile = isset($argv[1]) ? $argv[1] : 'C:\\Users\\Administrator\\Desktop\\Attendance\\all.csv';
$pipelineFile = isset($argv[2]) ? $argv[2] : 'C:\\Users\\Administrator\\Desktop\\Attendance\\ATTENDANCE 07-02-2026.csv';

echo "Comparing:\n";
echo " Manager: $managerFile\n";
echo " Pipeline: $pipelineFile\n\n";

if (!file_exists($managerFile)) die("❌ Manager file not found.\n");
if (!file_exists($pipelineFile)) die("❌ Pipeline file not found.\n");

// --- Helpers ---
function normalizeId($id) {
    // Remove leading zeros and trimmed whitespace
    return ltrim(trim($id), '0');
}

function normalizeTime($time) {
    // Handle "m/d/y H:i" format (e.g. 01/21/26 08:48)
    if (preg_match('/^(\d{1,2})\/(\d{1,2})\/(\d{2,4})\s+(\d{1,2}):(\d{2})/', $time, $m)) {
        $mo = $m[1];
        $da = $m[2];
        $yr = $m[3];
        // Fix 2-digit year
        if (strlen($yr) == 2) $yr = "20" . $yr;
        
        $hr = $m[4];
        $mn = $m[5];
        return sprintf("%04d-%02d-%02d %02d:%02d", $yr, $mo, $da, $hr, $mn);
    }

    $ts = strtotime($time);
    if (!$ts) return false;
    return date('Y-m-d H:i', $ts); // Minute precision
}

// --- 1. Load Pipeline Data (The "Reality") ---
echo "1. Indexing Pipeline Data...\n";
$pipelineIndex = [];
$h = fopen($pipelineFile, 'r');
fgetcsv($h); // Skip Header

$pCount = 0;
while (($row = fgetcsv($h)) !== false) {
    if (count($row) < 3) continue;
    
    // Format: Badge (0), UserID (1), Name (2), Time (3)
    // We Index BOTH Badge and UserID to be safe!
    $badge = normalizeId($row[0]);
    $userId = normalizeId($row[1]);
    $time = normalizeTime($row[3]); // Time is now Col 3 in new export
    
    if ($time) {
        // Index by Badge
        if ($badge) {
            $keyB = $badge . '|' . $time;
            $pipelineIndex[$keyB] = true;
            if ($pCount < 3) echo "   [DEBUG] Pipeline Key (Badge): $keyB\n";
        }
        // Index by UserID
        if ($userId) {
            $keyU = $userId . '|' . $time;
            $pipelineIndex[$keyU] = true;
            if ($pCount < 3) echo "   [DEBUG] Pipeline Key (UID):   $keyU\n";
        }
    }
    $pCount++;
    if ($pCount % 50000 == 0) echo "   Indexed $pCount records...\n";
}
fclose($h);
echo "   Total Pipeline Records: " . number_format($pCount) . "\n\n";

// --- 2. Scan Manager Data (The "Expectation") ---
echo "2. Scanning Manager Data...\n";
$h = fopen($managerFile, 'r');
// Heuristic: Check if header exists
$header = fgetcsv($h);

$missingCount = 0;
$checkedCount = 0;
$missingByDate = [];
$missingByDevice = [];

// Output File
$outFile = 'missing_in_pipeline_report.csv';
$fpOut = fopen($outFile, 'w');
fputcsv($fpOut, ['User_ID', 'Name', 'Time', 'Device', 'Reason']);

$startTs = strtotime('2026-01-21 00:00:00');
$endTs = strtotime('2026-02-06 23:59:59');

while (($row = fgetcsv($h)) !== false) {
    // Expected Format check
    if (count($row) < 3) continue;

    $id = normalizeId($row[0]);
    $timeStr = $row[2]; // Assume Col 2 is Time
    
    // Basic validation
    $ts = strtotime($timeStr);
    if (!$ts) continue;
    
    // Filter Date Range
    if ($ts < $startTs || $ts > $endTs) continue;
    
    $checkedCount++;
    $normTime = normalizeTime($timeStr); // Use SAME normalization as pipeline
    if (!$normTime) { 
        // fallback if regex match failed but strtotime passed earlier? 
        // normalizeTime falls back to strtotime anyway.
        continue;
    }
    
    $key = $id . '|' . $normTime;

    if ($checkedCount < 3) echo "   [DEBUG] Manager Key:  $key\n";
    
    // Check Existence
    if (!isset($pipelineIndex[$key])) {
        $missingCount++;
        
        $name = isset($row[1]) ? $row[1] : 'Unknown';
        $device = isset($row[3]) ? $row[3] : 'Unknown';
        
        fputcsv($fpOut, [$id, $name, $timeStr, $device, 'Missing']);
        
        // Stats
        $dKey = date('Y-m-d', $ts);
        if (!isset($missingByDate[$dKey])) $missingByDate[$dKey] = 0;
        $missingByDate[$dKey]++;
        
        if (!isset($missingByDevice[$device])) $missingByDevice[$device] = 0;
        $missingByDevice[$device]++;
        
        if ($missingCount <= 5) {
             echo "   [MISSING] $id @ $timeStr (Dev: $device)\n";
        }
    }
}
fclose($h);
fclose($fpOut);

echo "\n============================================\n";
echo " FINAL REPORT\n";
echo "============================================\n";
echo " Range: Jan 21 - Feb 6\n";
echo " Checked Records: " . number_format($checkedCount) . "\n";
echo " Missing Records: " . number_format($missingCount) . "\n";
echo " Output File:     $outFile\n";
echo "============================================\n";

if ($missingCount > 0) {
    echo "\nTop Missing Dates:\n";
    arsort($missingByDate);
    $i=0;
    foreach($missingByDate as $k=>$v) {
        echo " - $k: $v\n";
        if (++$i >= 5) break;
    }
    
    echo "\nTop Missing Devices:\n";
    arsort($missingByDevice);
    $i=0;
    foreach($missingByDevice as $k=>$v) {
        echo " - $k: $v\n";
        if (++$i >= 5) break;
    }
}
?>
