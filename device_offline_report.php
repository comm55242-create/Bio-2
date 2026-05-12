<?php
/**
 * device_offline_report.php
 * 
 * Standalone script that pings all devices sequentially in the console,
 * calculates days offline from historical status cache,
 * and prints ALL devices with statuses to console and CSV.
 */

// Load config for paths
require_once __DIR__ . '/config.php';
set_time_limit(0);

echo "============================================\n";
echo "       ALL DEVICES STATUS & HISTORY          \n";
echo "============================================\n\n";

// CSV File Setup
$exportDir = EXPORT_ATT_DIR;
if (!is_dir($exportDir)) {
    mkdir($exportDir, 0777, true);  
}
$filename = "ALL_DEVICES_STATUS_REPORT_" . date('Y-m-d') . ".csv";
$filepath = $exportDir . DIRECTORY_SEPARATOR . $filename;
$fp = fopen($filepath, 'w');

if ($fp) {
    fputcsv($fp, ['IP', 'Device Name', 'Status', 'Ping', 'Last Success', 'Days Offline']);
}

// 1. Load device list
$devices = [];
$devCsv = __DIR__ . '/exports/device_master_list_synced.csv';
if (!file_exists($devCsv)) $devCsv = __DIR__ . '/exports/device_master_list.csv';

if (file_exists($devCsv)) {
    $h = fopen($devCsv, 'r');
    $hdr = fgetcsv($h);
    $seen = [];
    while (($row = fgetcsv($h)) !== false) {
        if (count($row) >= 3) {
            $name = trim($row[1]);
            $ip = trim($row[2]);
            if (isset($seen[$ip])) continue;
            $seen[$ip] = true;
            $devices[] = ['name' => $name, 'ip' => $ip];
        }
    }
    fclose($h);
}

// 2. Load previous successes
$statusFile = __DIR__ . '/exports/device_status.csv';
$lastOnline = [];
if (file_exists($statusFile)) {
    $sh = fopen($statusFile, 'r');
    $shdr = fgetcsv($sh);
    while (($srow = fgetcsv($sh)) !== false) {
        if (count($srow) >= 5) {
            $sip = trim($srow[0]);
            $lastOnline[$sip] = trim($srow[4] ?? '');
        }
    }
    fclose($sh);
}

function pingDevice($ip) {
    $output = [];
    $exitCode = 0;
    exec("ping -n 1 -w 1000 $ip 2>&1", $output, $exitCode);
    $outputStr = implode("\n", $output);
    return (stripos($outputStr, 'TTL=') !== false);
}

echo "Scanning " . count($devices) . " devices sequentially (please wait)...\n";
echo str_pad("IP", 16) . " | " . str_pad("Device Name", 25) . " | Status  | " . str_pad("Last Success", 19) . " | Days Offline\n";
echo str_repeat("-", 90) . "\n";

$onlineCount = 0;
$offlineCount = 0;
$now = new DateTime();

foreach ($devices as $idx => $dev) {
    $ip = $dev['ip'];
    $isOnline = pingDevice($ip);
    
    // retry once if failed
    if (!$isOnline) {
        sleep(1);
        $isOnline = pingDevice($ip);
    }
    
    $lastSuccess = $lastOnline[$ip] ?? 'Never';
    $daysOffline = '0';

    if ($isOnline) {
         $daysOffline = '0';
         $lastSuccess = $now->format('Y-m-d H:i:s');
         $onlineCount++;
    } else {
         $offlineCount++;
         if ($lastSuccess && $lastSuccess != 'Never' && $lastSuccess != 'Unknown' && $lastSuccess != '') {
              try {
                   $lastDate = new DateTime($lastSuccess);
                   $diff = $now->diff($lastDate);
                   $daysOffline = $diff->days;
              } catch (Exception $e) {
                   $daysOffline = 'Unknown';
              }
         } else {
              $daysOffline = 'Never Online';
         }
    }

    $statusStr = $isOnline ? 'Online' : 'Offline';
    $pingStr = $isOnline ? 'OK' : 'FAIL';

    // Print ALL rows (No Filters)
    echo str_pad($ip, 16) . " | " . str_pad($dev['name'], 25) . " | " . str_pad($statusStr, 7) . " | " . str_pad($lastSuccess, 19) . " | " . $daysOffline . "\n";
    
    // Write ALL to CSV
    if ($fp) {
         fputcsv($fp, [$ip, $dev['name'], $statusStr, $pingStr, $lastSuccess, $daysOffline]);
    }
}

if ($fp) fclose($fp);

echo str_repeat("-", 90) . "\n";
echo "✅ Scan complete!\n";
echo "   Online:  $onlineCount\n";
echo "   Offline: $offlineCount\n";
echo "📂 CSV Saved: " . $filepath . "\n";
?>
