<?php
/**
 * Raw Attendance Cross-Validator (Occurrence-Based, No Dedup)
 * 
 * Counts every punch (including duplicates) using key: (Name, DateTime, DeviceName)
 * Compares occurrence counts between both files.
 * 
 * Usage: php cross_validate_raw.php <FileA.csv> <FileB.csv> [--json]
 */

require_once __DIR__ . '/configApp.php';
ini_set('memory_limit', '2G');

$fileA = null;
$fileB = null;
$jsonMode = false;

if ($argc > 1) {
    foreach ($argv as $arg) {
        if ($arg === '--json') { $jsonMode = true; continue; }
        if ($arg === $argv[0]) continue;
        if (!$fileA) { $fileA = $arg; continue; }
        if (!$fileB) { $fileB = $arg; continue; }
    }
}

if (!$fileA || !$fileB) {
    if ($jsonMode) echo json_encode(['error' => 'Missing input files']);
    else echo "Usage: php cross_validate_raw.php <FileA.csv> <FileB.csv> [--json]\n";
    exit(1);
}

if (!file_exists($fileA) || !file_exists($fileB)) {
    $err = "Files not found: " . basename($fileA) . " and/or " . basename($fileB);
    if ($jsonMode) echo json_encode(['error' => $err]);
    else echo "Error: $err\n";
    exit(1);
}

// ============================================================
// SMART COLUMN DETECTION
// ============================================================
// ============================================================
// SMART COLUMN DETECTION
// ============================================================
function detectColumns($headerRow) {
    $cols = ['name' => -1, 'time' => -1, 'devName' => -1, 'devNo' => -1, 'userId' => -1];
    foreach ($headerRow as $i => $h) {
        $h = strtoupper(trim($h));
        // Name: "Name" but not "Device Name"
        if ($cols['name'] === -1 && preg_match('/\bNAME\b/', $h) && !preg_match('/DEVICE|DEV|MACHINE/', $h))
            $cols['name'] = $i;
        
        // Time: "Date/Time", "Date", "CheckTime", etc.
        if ($cols['time'] === -1 && preg_match('/\b(CHECK.?TIME|DATE.?TIME|DATE.?\/?.?TIME|DATE|TIME|PUNCH|LOG.?TIME)\b/', $h))
            $cols['time'] = $i;
            
        // Device Name: "Device Name", "DeviceName", "MachineAlias"
        if ($cols['devName'] === -1 && preg_match('/\b(DEV.?NAME|DEVICE.?NAME|MACHINE.?ALIAS|ALIAS)\b/', $h))
            $cols['devName'] = $i;
            
        // Device No: "Device No.", "DeviceNo", "MachineNumber", etc.
        if ($cols['devNo'] === -1 && preg_match('/\b(DEV.?NO|DEVICE.?NO|MACHINE.?NUM|DEV.?NUM|DEVICE.?NUM|MACHINENUMBER)\b/', $h))
            $cols['devNo'] = $i;
            
        // UserID: "USERID", "USER ID", "Badge", "ID"
        if ($cols['userId'] === -1 && preg_match('/\b(USER.?ID|EMP.?ID|BADGE|ID)\b/', $h))
            $cols['userId'] = $i;
    }
    return $cols;
}

// ============================================================
// NORMALIZE HELPERS
// ============================================================
function normalizeName($name) {
    return preg_replace('/\s+/', ' ', strtoupper(trim($name)));
}

function normalizeDeviceNo($no) {
    // Strips leading zeros so "1" and "01" match
    return ltrim(trim($no), '0');
}

function parseDateTime($dateStr) {
    $dateStr = trim($dateStr);
    if (empty($dateStr)) return 'INVALID';
    
    // Clean up separators
    $dateStr = str_replace(['/', '.', ':'], '-', $dateStr);
    
    // Try standard strtotime first
    $ts = strtotime($dateStr);
    if ($ts && $ts > 100000) {
        return date('Y-m-d H:i', $ts);
    }
    
    // Fallback for tricky D-M-Y or M-D-Y formats
    $parts = preg_split('/[-\s]+/', $dateStr);
    if (count($parts) >= 3) {
        $v1 = intval($parts[0]);
        $v2 = intval($parts[1]);
        $v3 = intval($parts[2]);
        $h = isset($parts[3]) ? intval($parts[3]) : 0;
        $i = isset($parts[4]) ? intval($parts[4]) : 0;
        
        // Year normalization
        if ($v3 < 100) $v3 += 2000;
        
        // We try to find a valid date.
        // If v1 > 12, it MUST be the day (D-M-Y logic)
        if ($v1 > 12 && $v1 <= 31 && $v2 <= 12) {
            return sprintf('%04d-%02d-%02d %02d:%02d', $v3, $v2, $v1, $h, $i);
        }
        // Otherwise, assume M-D-Y as default
        if ($v1 <= 12 && $v2 <= 31) {
            return sprintf('%04d-%02d-%02d %02d:%02d', $v3, $v1, $v2, $h, $i);
        }
    }
    
    return 'INVALID';
}

// ============================================================
// LOAD CSV — counts occurrences of each (Name, Date, DeviceNo, DeviceName)
// ============================================================
function loadOccurrenceMap($filepath) {
    $map = [];
    $totalRaw = 0;
    $skipped = 0;
    $sampleRows = [];
    $handle = @fopen($filepath, "r");
    if (!$handle) return null;

    $header = fgetcsv($handle);
    $cols = detectColumns($header);
    
    // Safety Fallbacks if detection fails
    if ($cols['name'] === -1)   $cols['name']   = 1;
    if ($cols['time'] === -1)   $cols['time']   = 2;
    if ($cols['devNo'] === -1)  $cols['devNo']  = 3;
    if ($cols['devName'] === -1) $cols['devName'] = 4;
    if ($cols['userId'] === -1) $cols['userId'] = 0;
    
    while (($row = fgetcsv($handle)) !== false) {
        $maxCol = max($cols['name'], $cols['time'], $cols['devNo']);
        if (count($row) <= $maxCol) { $skipped++; continue; }

        $totalRaw++;
        $name    = normalizeName($row[$cols['name']]);
        $date    = parseDateTime($row[$cols['time']]);
        $devNo   = normalizeDeviceNo($row[$cols['devNo']]);
        $devName = ($cols['devName'] >= 0 && isset($row[$cols['devName']])) ? strtoupper(trim($row[$cols['devName']])) : '';
        $userId  = ($cols['userId'] >= 0 && isset($row[$cols['userId']])) ? trim($row[$cols['userId']]) : '';

        if (empty($name) || $date === 'INVALID') { $skipped++; continue; }

        // 🛡️ REFINED KEY: (Name, DateMinute, DeviceNo, DeviceName)
        $key = "$name|$date|$devNo|$devName";
        if (!isset($map[$key])) {
            $map[$key] = [
                'count'   => 0, 
                'name'    => $name, 
                'date'    => $date, 
                'devNo'   => $devNo,
                'devName' => $devName, 
                'userId'  => $userId
            ];
        }
        $map[$key]['count']++;
    }
    fclose($handle);
    
    return [
        'map'      => $map,
        'totalRaw' => $totalRaw, 
        'skipped'  => $skipped,
        'cols'     => $cols,
        'header'   => $header,
        'samples'  => $sampleRows
    ];
}

// ============================================================
// EXECUTE — occurrence-based comparison (raw, no dedup)
// ============================================================
$dataA = loadOccurrenceMap($fileA);
$dataB = loadOccurrenceMap($fileB);

$allKeys = array_unique(array_merge(array_keys($dataA['map']), array_keys($dataB['map'])));
$matchedCount = 0;
$missingInA = 0;
$missingInB = 0;
$mismatches = [];

foreach ($allKeys as $key) {
    $countA = isset($dataA['map'][$key]) ? $dataA['map'][$key]['count'] : 0;
    $countB = isset($dataB['map'][$key]) ? $dataB['map'][$key]['count'] : 0;
    $info = isset($dataA['map'][$key]) ? $dataA['map'][$key] : $dataB['map'][$key];

    $matchedCount += min($countA, $countB);
    $diff = $countA - $countB;

    if ($diff > 0) {
        $missingInB += $diff;
        $mismatches[] = [
            'name' => $info['name'], 
            'date' => $info['date'], 
            'devNo' => $info['devNo'],
            'devName' => $info['devName'], 
            'type' => 'Missing in B', 
            'a' => $countA, 
            'b' => $countB, 
            'diff' => $diff
        ];
    } elseif ($diff < 0) {
        $missingInA += abs($diff);
        $mismatches[] = [
            'name' => $info['name'], 
            'date' => $info['date'], 
            'devNo' => $info['devNo'],
            'devName' => $info['devName'], 
            'type' => 'Missing in A', 
            'a' => $countA, 
            'b' => $countB, 
            'diff' => abs($diff)
        ];
    }
}

// Generate Report CSV
$cvDir = __DIR__ . DIRECTORY_SEPARATOR . 'cv_exports';
if (!is_dir($cvDir)) { mkdir($cvDir, 0777, true); }
$reportFile = $cvDir . DIRECTORY_SEPARATOR . 'cross_validation_report.csv';
$rf = fopen($reportFile, 'w');
fputcsv($rf, ['Name', 'Date', 'DeviceNo', 'DeviceName', 'UserID', 'Status', 'Count_A', 'Count_B', 'Difference']);
usort($mismatches, function($a, $b) { 
    $c = strcmp($a['name'], $b['name']); 
    return $c !== 0 ? $c : strcmp($a['date'], $b['date']); 
});
foreach ($mismatches as $m) {
    fputcsv($rf, [
        $m['name'], 
        $m['date'], 
        $m['devNo'], 
        $m['devName'], 
        $m['userId'] ?? '', 
        $m['type'], 
        $m['a'], 
        $m['b'], 
        $m['diff']
    ]);
}
fclose($rf);

$sampleMismatches = array_slice($mismatches, 0, 10);

$stats = [
    'fileA'        => basename($fileA),
    'fileB'        => basename($fileB),
    'totalA'       => $dataA['totalRaw'],
    'totalB'       => $dataB['totalRaw'],
    'matched'      => $matchedCount,
    'missingInA'   => $missingInA,
    'missingInB'   => $missingInB,
    'report'       => 'cv_exports/' . basename($reportFile),
    'status'       => ($missingInA == 0 && $missingInB == 0) ? 'PASS' : 'FAIL',
    'timestamp'    => date('Y-m-d H:i:s'),
    'headersA'     => $dataA['header'],
    'headersB'     => $dataB['header'],
    'columnsA'     => $dataA['cols'],
    'columnsB'     => $dataB['cols'],
    'samplesA'     => $dataA['samples'],
    'samplesB'     => $dataB['samples'],
    'sampleMismatches' => $sampleMismatches
];

if ($jsonMode) {
    echo json_encode($stats);
} else {
    echo "\n============================================\n";
    echo " RAW PUNCH RECONCILIATION (No Dedup)\n";
    echo "============================================\n";
    echo " File A: " . $stats['fileA'] . " (" . number_format($stats['totalA']) . " punches)\n";
    echo " File B: " . $stats['fileB'] . " (" . number_format($stats['totalB']) . " punches)\n";
    echo "--------------------------------------------\n";
    echo " Key: (Name, Date, DeviceName)\n";
    echo " Matched:      " . number_format($stats['matched']) . "\n";
    echo " Missing in A: " . number_format($stats['missingInA']) . "\n";
    echo " Missing in B: " . number_format($stats['missingInB']) . "\n";
    echo " Result:       " . $stats['status'] . "\n";
    echo "============================================\n";
}
