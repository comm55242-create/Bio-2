<?php
// Compare two CSV files

$file1 = 'C:\Users\USER\Desktop\cmf\ATTENDANCE 20-01-2026.csv';
$file2 = 'C:\Users\USER\Desktop\cmf\ATTENDANCE_REPORT_20251221_to_20260121.csv';

echo "=== CSV FILE COMPARISON ===\n\n";

// Get file sizes
echo "File 1: " . basename($file1) . "\n";
echo "  Size: " . number_format(filesize($file1)) . " bytes\n";

echo "\nFile 2: " . basename($file2) . "\n";
echo "  Size: " . number_format(filesize($file2)) . " bytes\n";

echo "\nSize difference: " . number_format(filesize($file2) - filesize($file1)) . " bytes\n";

// Count lines and get first/last dates
function analyzeFile($filepath) {
    $handle = fopen($filepath, 'r');
    if (!$handle) return null;
    
    $lineCount = 0;
    $header = null;
    $firstDate = null;
    $lastDate = null;
    $firstRow = null;
    $lastRow = null;
    
    while (($line = fgets($handle)) !== false) {
        $lineCount++;
        $row = str_getcsv($line);
        
        if ($lineCount == 1) {
            $header = $row;
            continue;
        }
        
        if ($lineCount == 2) {
            $firstRow = $row;
            $firstDate = isset($row[2]) ? $row[2] : 'N/A';
        }
        
        $lastRow = $row;
        $lastDate = isset($row[2]) ? $row[2] : 'N/A';
    }
    
    fclose($handle);
    
    return [
        'lines' => $lineCount,
        'firstDate' => $firstDate,
        'lastDate' => $lastDate,
        'header' => $header,
        'firstRow' => $firstRow,
        'lastRow' => $lastRow
    ];
}

echo "\n=== Analyzing File 1 ===\n";
$analysis1 = analyzeFile($file1);
echo "Lines: " . number_format($analysis1['lines']) . "\n";
echo "First date: " . $analysis1['firstDate'] . "\n";
echo "Last date: " . $analysis1['lastDate'] . "\n";

echo "\n=== Analyzing File 2 ===\n";
$analysis2 = analyzeFile($file2);
echo "Lines: " . number_format($analysis2['lines']) . "\n";
echo "First date: " . $analysis2['firstDate'] . "\n";
echo "Last date: " . $analysis2['lastDate'] . "\n";

echo "\n=== DIFFERENCE ===\n";
echo "Line difference: " . ($analysis2['lines'] - $analysis1['lines']) . " lines\n";

echo "\n=== First Row of Each File ===\n";
echo "File 1: " . implode(", ", $analysis1['firstRow']) . "\n";
echo "File 2: " . implode(", ", $analysis2['firstRow']) . "\n";

echo "\n=== Last Row of Each File ===\n";
echo "File 1: " . implode(", ", $analysis1['lastRow']) . "\n";
echo "File 2: " . implode(", ", $analysis2['lastRow']) . "\n";
