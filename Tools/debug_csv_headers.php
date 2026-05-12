<?php
// debug_csv_headers.php
// Usage: php debug_csv_headers.php [File1] [File2]

$f1 = isset($argv[1]) ? $argv[1] : '';
$f2 = isset($argv[2]) ? $argv[2] : '';

function dumpFile($file) {
    if (!file_exists($file)) {
        echo "File not found: $file\n";
        return;
    }
    echo "--- HEADER DUMP: " . basename($file) . " ---\n";
    $h = fopen($file, 'r');
    for($i=0; $i<5; $i++) {
        $line = fgets($h);
        if (!$line) break;
        echo trim($line) . "\n";
    }
    fclose($h);
    echo "\n";
}

echo "Date Default: " . date('Y-m-d H:i:s') . "\n\n";

if ($f1) dumpFile($f1);
if ($f2) dumpFile($f2);
?>
