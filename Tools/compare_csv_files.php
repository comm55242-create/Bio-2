<?php
/**
 * Compare Two CSV Files (v3 - Daily Breakdown)
 * 
 * Usage: php compare_csv_files.php <ManagerFile> <MyFile>
 */

ini_set('memory_limit', '4G');

if ($argc < 3) {
    die("Usage: php compare_csv_files.php <ManagerFile> <MyFile>\n");
}

$fileA = $argv[1]; // Manager
$fileB = $argv[2]; // Mine

if (!file_exists($fileA)) die("❌ Source file not found: $fileA\n");
if (!file_exists($fileB)) {
    if (file_exists($fileB . '.csv')) $fileB .= '.csv';
    else die("❌ Comparison file not found: $fileB\n");
}

echo "=== CSV Comparison Tool (v3 - Daily Stats) ===\n";
echo "File A (Manager): " . basename($fileA) . "\n";
echo "File B (Mine):    " . basename($fileB) . "\n\n";

function scanFile($path) {
    if (($handle = fopen($path, "r")) === FALSE) {
        die("Could not open $path\n");
    }
    
    // Auto-detect columns
    $header = fgetcsv($handle);
    $colIndex = 2; // Default for Manager (Date/Time)
    
    // Check if header has 'Date/Time' or 'Time' or 'Date'
    // Actually, both files have Date/Time at Index 2 by default.
    
    $stats = [
        'count' => 0,
        'min_date' => '9999-99-99',
        'max_date' => '0000-00-00',
        'daily' => [],
        'example_date' => ''
    ];

    while (($data = fgetcsv($handle, 0, ",", "\"", "\\")) !== false) {
        // Manager CSV: UserID, Name, Date/Time (Index 2)
        // My CSV:      USERID, Name, Date/Time (Index 2)
        // Both have Date/Time at Index 2!
        $dtRaw = trim($data[2] ?? '');
        if (!$stats['example_date'] && $dtRaw && $dtRaw !== 'Date/Time') $stats['example_date'] = $dtRaw;
        
        $dateOnly = parseDate($dtRaw);
        if ($dateOnly) {
            if ($dateOnly < $stats['min_date']) $stats['min_date'] = $dateOnly;
            if ($dateOnly > $stats['max_date']) $stats['max_date'] = $dateOnly;
            
            if (!isset($stats['daily'][$dateOnly])) $stats['daily'][$dateOnly] = 0;
            $stats['daily'][$dateOnly]++;
        }
        $stats['count']++;
    }
    fclose($handle);

    return $stats;
}

function parseDate($dateStr) {
    // 1. Try ISO (YYYY-MM-DD)
    if (strpos($dateStr, '-') !== false && strlen($dateStr) >= 10) {
       $try = substr($dateStr, 0, 10);
       $ts = strtotime($try);
       if ($ts) return date('Y-m-d', $ts);
    }
    // 2. Try US (M/D/Y)
    $ts = strtotime($dateStr);
    if (!$ts) {
        $clean = str_replace('/', '-', $dateStr);
        $ts = strtotime($clean);
    }
    return $ts ? date('Y-m-d', $ts) : false;
}





echo "Scanning File A (Manager)... ";
$statsA = scanFile($fileA);
echo "Done ({$statsA['count']} rows). Range: {$statsA['min_date']} to {$statsA['max_date']}\n";

echo "Scanning File B (Mine)... ";
$statsB = scanFile($fileB);
echo "Done ({$statsB['count']} rows). Range: {$statsB['min_date']} to {$statsB['max_date']}\n";

echo "--- DAILY BREAKDOWN ---\n";
echo "Date       | Manager | Mine    | Diff\n";
echo "-----------|---------|---------|-----\n";

$allDates = array_unique(array_merge(array_keys($statsA['daily']), array_keys($statsB['daily'])));
sort($allDates);

$significantDiffs = 0;

foreach ($allDates as $date) {
    $cA = $statsA['daily'][$date] ?? 0;
    $cB = $statsB['daily'][$date] ?? 0;
    $diff = $cA - $cB;
    
    // Only show if diff is notable or it's the start/end
    if ($diff != 0) {
        $significantDiffs++;
        $diffStr = ($diff > 0) ? "+$diff (Mgr)" : "$diff (Mine)";
        echo "$date | " . str_pad($cA, 7) . " | " . str_pad($cB, 7) . " | $diffStr\n";
    }
}

if ($significantDiffs == 0) {
    echo "✅ No daily differences found!\n";
} else {
    echo "\n🔎 Analysis:\n";
    echo "Check if the huge difference is concentrated on a specific day (like the last day).\n";
}

?>
