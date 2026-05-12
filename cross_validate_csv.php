<?php
/**
 * Raw Cross-Validation Tool (Occurrence-Based)
 * 
 * Logic:
 * 1. Loads both CSVs into memory maps.
 * 2. Counts occurrences of [UserID|NormalizedTime] signatures.
 * 3. Identifies discrepancies where counts don't match.
 * 4. Supports --json flag for UI integration.
 */

require_once __DIR__ . '/config.php';
ini_set('memory_limit', '2G');

// --- 1. Inputs ---
$fileA = null;
$fileB = null;
$jsonMode = false;

if ($argc > 1) {
    foreach ($argv as $arg) {
        if ($arg === '--json') {
            $jsonMode = true;
            continue;
        }
        if (!$fileA) { $fileA = $arg; continue; }
        if (!$fileB) { $fileB = $arg; continue; }
    }
}

if (!$fileA || !$fileB) {
    if (!$jsonMode) {
        echo "Usage: php cross_validate_csv.php <CSV_A> <CSV_B> [--json]\n";
    } else {
        echo json_encode(['error' => 'Missing input files']);
    }
    exit(1);
}

if (!file_exists($fileA) || !file_exists($fileB)) {
    $err = "One or both files not found: $fileA, $fileB";
    if ($jsonMode) echo json_encode(['error' => $err]);
    else echo "❌ $err\n";
    exit(1);
}

// --- 2. Helper: Normalize Time ---
function normalizeTime($timeStr) {
    $ts = strtotime($timeStr);
    if (!$ts) return null;
    return date('Y-m-d H:i:s', $ts);
}

// --- 3. Process Function ---
function loadCsvIntoMap($filepath) {
    $map = [];
    $rawCount = 0;
    $handle = fopen($filepath, "r");
    if ($handle === false) return null;
    
    // Skip Header
    $header = fgetcsv($handle);
    
    while (($data = fgetcsv($handle)) !== false) {
        if (count($data) < 3) continue;
        
        $userId = trim($data[0]);
        $name = trim($data[1]);
        $timeRaw = trim($data[2]);
        $timeNorm = normalizeTime($timeRaw);
        
        if (!$timeNorm) continue;
        
        $rawCount++;
        $key = $userId . '|' . $timeNorm;
        
        if (!isset($map[$key])) {
            $map[$key] = [
                'count' => 0,
                'name' => $name,
                'time' => $timeNorm,
                'userId' => $userId,
                'raw_time' => $timeRaw
            ];
        }
        $map[$key]['count']++;
    }
    fclose($handle);
    return ['map' => $map, 'total' => $rawCount];
}

if (!$jsonMode) {
    echo "1. Loading File A: " . basename($fileA) . "... ";
}
$dataA = loadCsvIntoMap($fileA);
if (!$jsonMode) echo "Done (" . number_format($dataA['total']) . " records)\n";

if (!$jsonMode) {
    echo "2. Loading File B: " . basename($fileB) . "... ";
}
$dataB = loadCsvIntoMap($fileB);
if (!$jsonMode) echo "Done (" . number_format($dataB['total']) . " records)\n";

// --- 4. Comparison ---
$mismatches = [];
$matched = 0;
$missingInB = 0;
$missingInA = 0;

// Keys from both
$allKeys = array_unique(array_merge(array_keys($dataA['map']), array_keys($dataB['map'])));

foreach ($allKeys as $key) {
    $countA = $dataA['map'][$key]['count'] ?? 0;
    $countB = $dataB['map'][$key]['count'] ?? 0;
    
    $commonName = $dataA['map'][$key]['name'] ?? $dataB['map'][$key]['name'] ?? 'Unknown';
    $commonTime = $dataA['map'][$key]['time'] ?? $dataB['map'][$key]['time'] ?? 'Unknown';
    $commonID = $dataA['map'][$key]['userId'] ?? $dataB['map'][$key]['userId'] ?? 'Unknown';

    if ($countA === $countB) {
        $matched += $countA;
    } else {
        $diff = $countA - $countB;
        if ($diff > 0) {
            // More in A than B
            $missingInB += $diff;
            $mismatches[] = [
                'userId' => $commonID,
                'name' => $commonName,
                'time' => $commonTime,
                'diff' => $diff,
                'type' => 'Missing in B',
                'countA' => $countA,
                'countB' => $countB
            ];
        } else {
            // More in B than A
            $missingInA += abs($diff);
            $mismatches[] = [
                'userId' => $commonID,
                'name' => $commonName,
                'time' => $commonTime,
                'diff' => abs($diff),
                'type' => 'Missing in A',
                'countA' => $countA,
                'countB' => $countB
            ];
        }
        // Count the overlap as matched
        $matched += min($countA, $countB);
    }
}

// Write detailed mismatch report
$cvDir = __DIR__ . DIRECTORY_SEPARATOR . 'cv_exports';
if (!is_dir($cvDir)) { mkdir($cvDir, 0777, true); }
$reportPath = $cvDir . DIRECTORY_SEPARATOR . 'cross_val_mismatch.csv';
$fp = fopen($reportPath, 'w');
fputcsv($fp, ['UserID', 'Name', 'Timestamp', 'Type', 'Count in A', 'Count in B', 'Difference']);
foreach ($mismatches as $m) {
    fputcsv($fp, [$m['userId'], $m['name'], $m['time'], $m['type'], $m['countA'], $m['countB'], $m['diff']]);
}
fclose($fp);

// --- 5. Output ---
$stats = [
    'fileA' => basename($fileA),
    'fileB' => basename($fileB),
    'totalA' => $dataA['total'],
    'totalB' => $dataB['total'],
    'matched' => $matched,
    'missingInA' => $missingInA,
    'missingInB' => $missingInB,
    'mismatch_report' => 'cv_exports/' . basename($reportPath),
    'status' => ($missingInA === 0 && $missingInB === 0) ? 'PASS' : 'FAIL'
];

if ($jsonMode) {
    echo json_encode($stats);
} else {
    echo "\n============================================\n";
    echo " CROSS-VALIDATION SUMMARY\n";
    echo "============================================\n";
    echo " Source A: " . $stats['fileA'] . " (" . number_format($stats['totalA']) . ")\n";
    echo " Source B: " . $stats['fileB'] . " (" . number_format($stats['totalB']) . ")\n";
    echo "--------------------------------------------\n";
    echo " ✅ Matched Records: " . number_format($stats['matched']) . " (" . round(($stats['matched'] / max($stats['totalA'], $stats['totalB'], 1)) * 100, 2) . "%)\n";
    echo " ❌ Missing in A:    " . number_format($stats['missingInA']) . "\n";
    echo " ❌ Missing in B:    " . number_format($stats['missingInB']) . "\n";
    echo "============================================\n";
    echo " Result: " . $stats['status'] . "\n";
    echo " Detailed Mismatches: " . basename($reportPath) . "\n";
}
