<?php
// Extract lines for a specific user from ALL.csv
// Usage: php debug_extract_user.php <Files> <SearchTerm>

$file = 'ALL.csv';
$search = '5960'; // Can be 5960 or AC100

if ($argc > 1) $search = $argv[1];

error_reporting(E_ALL & ~E_DEPRECATED);

echo "Searching '$file' for '$search' in Column 1 (Name)...\n";

$h = fopen($file, 'r');
$header = fgetcsv($h);
echo "Header: " . implode(',', $header) . "\n";

$count = 0;
while (($row = fgetcsv($h)) !== false) {
    // Col 1 is Name
    if (isset($row[1]) && strpos($row[1], $search) !== false) {
        // Also check date (Feb 16)
        if (strpos($row[2], '02/16/26') !== false) {
            echo implode(',', $row) . "\n";
            $count++;
        }
    }
}
fclose($h);
echo "Found $count records.\n";
?>
