<?php
// analyze_csv_dates.php
$file = 'exports/device_attendance_2026-02-04.csv';

if (!file_exists($file)) die("File not found: $file\n");

$h = fopen($file, 'r');
$header = fgetcsv($h); // DeviceID, DeviceName, UserID, Timestamp

$stats = []; // [DeviceName => ['max_date' => '0000-00-00', 'counts' => []]]

echo "Analyzing data distribution...\n";

while (($row = fgetcsv($h)) !== false) {
    // Assuming Header: DeviceID, DeviceName, UserID, Timestamp, Status, Punch
    $devName = $row[1];
    $time = $row[3];
    $date = substr($time, 0, 10);
    
    if (!isset($stats[$devName])) {
        $stats[$devName] = ['max_date' => '', 'total' => 0];
    }
    
    // Update Max Date
    if ($date > $stats[$devName]['max_date']) {
        $stats[$devName]['max_date'] = $date;
    }
    $stats[$devName]['total']++;
}
fclose($h);

// Output Table
echo str_pad("Device", 15) . " | " . str_pad("Max Date", 12) . " | " . "Total Rows\n";
echo str_repeat("-", 45) . "\n";

foreach ($stats as $name => $data) {
    echo str_pad(substr($name, 0, 14), 15) . " | " . 
         str_pad($data['max_date'], 12) . " | " . 
         $data['total'] . "\n";
}
?>
