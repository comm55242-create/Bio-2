<?php
/**
 * Read device_status.csv and list devices offline >= 1 day
 */

$statusFile = __DIR__ . '/exports/device_status.csv';

if (!file_exists($statusFile)) {
    die("Offline status file not found: $statusFile\nRun device_ping_backend.php first to generate it.\n");
}

echo "--- DEVICES OFFLINE REFORTS ---\n";
echo "Listing devices offline for 1 or more days:\n\n";

$h = fopen($statusFile, 'r');
$header = fgetcsv($h);

// Format: DeviceIP, DeviceName, Status, Ping, LastSuccess, DaysOffline
echo str_pad("IP", 16) . " | " . str_pad("Name", 25) . " | " . str_pad("Last Success", 12) . " | Days Offline\n";
echo str_repeat("-", 70) . "\n";

$count = 0;
while (($row = fgetcsv($h)) !== false) {
    if (count($row) >= 6) {
        $ip = trim($row[0]);
        $name = trim($row[1]);
        $status = trim($row[2]);
        $lastSuccess = trim($row[4]);
        $daysOffline = trim($row[5]);
        
        if ($daysOffline !== 'Unknown' && $daysOffline !== '?' && (int)$daysOffline >= 1) {
            echo str_pad($ip, 16) . " | " . str_pad($name, 25) . " | " . str_pad($lastSuccess, 12) . " | " . $daysOffline . "\n";
            $count++;
        }
    }
}
fclose($h);

echo "\nTotal Offline Devices found: $count\n";
?>
