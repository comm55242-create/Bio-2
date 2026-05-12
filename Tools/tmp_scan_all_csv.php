<?php
/**
 * Analyze All.csv records
 */
$f = "C:\\Users\\USER\\Workspaces\\htdocs\\bio-2\\automation\\cv_exports\\All.csv";

if (!file_exists($f)) {
    die("File not found: $f\n");
}

echo "--- Analyzing All.csv ---\n";
$handle = fopen($f, "r");
$count = 0;
$minDate = '9999-12-31';
$maxDate = '0001-01-01';

while (($data = fgetcsv($handle, 1000, ",")) !== FALSE) {
    if ($count == 0) { // Header
        print_r($data);
        $count++;
        continue;
    }
    
    // Find Date column index
    // Normally USERID, Name, Date, DeviceNo...
    $dateStr = $data[2] ?? ''; // Assume index 2
    if ($dateStr && strtotime($dateStr)) {
         $time = strtotime($dateStr);
         $dateIso = date('Y-m-d', $time);
         if ($dateIso < $minDate) $minDate = $dateIso;
         if ($dateIso > $maxDate) $maxDate = $dateIso;
    }
    
    $count++;
}
fclose($handle);

echo "\nTotal Rows In CSV: " . number_format($count - 1) . "\n";
echo "Earliest Date found: " . $minDate . "\n";
echo "Latest Date found: " . $maxDate . "\n";
?>
