<?php
/**
 * device_ping_backend.php
 * 
 * Pings all devices and returns their status as JSON.
 * Also reads the last known status from device_status.csv for days-offline tracking.
 * 
 * Usage: php device_ping_backend.php --json
 *   OR via AJAX: http://localhost:9090/device_ping_backend.php
 */

require_once __DIR__ . '/configApp.php';
set_time_limit(300);

// Load device list
$devices = [];
$devCsv = __DIR__ . DIRECTORY_SEPARATOR . 'exports' . DIRECTORY_SEPARATOR . 'device_master_list_synced.csv';
if (!file_exists($devCsv)) $devCsv = __DIR__ . DIRECTORY_SEPARATOR . 'exports' . DIRECTORY_SEPARATOR . 'device_master_list.csv';

if (file_exists($devCsv)) {
    $h = fopen($devCsv, 'r');
    $hdr = fgetcsv($h);
    $seen = [];
    while (($row = fgetcsv($h)) !== false) {
        if (count($row) >= 3) {
            $name = trim($row[1]);
            $ip = trim($row[2]);
            // Skip duplicates
            $key = $name . '|' . $ip;
            if (isset($seen[$key])) continue;
            $seen[$key] = true;
            
            $devices[] = [
                'id' => trim($row[0]),
                'name' => $name,
                'ip' => $ip,
                'location' => isset($row[3]) ? trim($row[3]) : 'Unknown'
            ];
        }
    }
    fclose($h);
}

// Load previous status for days-offline tracking
$statusFile = __DIR__ . DIRECTORY_SEPARATOR . 'exports' . DIRECTORY_SEPARATOR . 'device_status.csv';
$lastOnline = [];
if (file_exists($statusFile)) {
    $sh = fopen($statusFile, 'r');
    $shdr = fgetcsv($sh);
    while (($srow = fgetcsv($sh)) !== false) {
        // Format: DeviceIP, DeviceName, Status, Ping, LastSuccess, DaysOffline
        if (count($srow) >= 5) {
            $sip = trim($srow[0]);
            $lastOnline[$sip] = [
                'lastSuccess' => trim($srow[4] ?? ''),
                'daysOffline' => trim($srow[5] ?? '')
            ];
        }
    }
    fclose($sh);
}

// Ping devices SEQUENTIALLY with 10-second timeout and retry
function pingDevice($ip) {
    // Ping with 10 second timeout, 1 packet
    $output = [];
    $exitCode = 0;
    exec("ping -n 1 -w 10000 $ip 2>&1", $output, $exitCode);
    $outputStr = implode("\n", $output);
    return (stripos($outputStr, 'TTL=') !== false);
}

$results = [];
$onlineCount = 0;
$offlineCount = 0;

foreach ($devices as $dev) {
    $isOnline = pingDevice($dev['ip']);
    
    // If first ping fails, retry once more to be sure
    if (!$isOnline) {
        sleep(1);
        $isOnline = pingDevice($dev['ip']);
    }
    
    if ($isOnline) {
        $onlineCount++;
        $daysOffline = 0;
        $lastSuccess = date('Y-m-d');
    } else {
        $offlineCount++;
        $history = $lastOnline[$dev['ip']] ?? null;
        $lastSuccess = $history['lastSuccess'] ?? '';
        
        if ($lastSuccess && $lastSuccess !== 'Unknown' && $lastSuccess !== '') {
            try {
                $lastDate = new DateTime($lastSuccess);
                $now = new DateTime();
                $daysOffline = $now->diff($lastDate)->days;
            } catch (Exception $e) {
                $daysOffline = '?';
            }
        } else {
            $daysOffline = 'Unknown';
        }
    }
    
    $results[] = [
        'id' => $dev['id'],
        'name' => $dev['name'],
        'ip' => $dev['ip'],
        'location' => $dev['location'],
        'online' => $isOnline,
        'ping' => $isOnline ? 'OK' : 'FAIL',
        'lastSuccess' => $lastSuccess ?: 'Never',
        'daysOffline' => $daysOffline
    ];
}

// Sort: online first, then by name
usort($results, function($a, $b) {
    if ($a['online'] !== $b['online']) return $b['online'] - $a['online'];
    return strcmp($a['name'], $b['name']);
});

$output = [
    'timestamp' => date('Y-m-d H:i:s'),
    'total' => count($devices),
    'online' => $onlineCount,
    'offline' => $offlineCount,
    'devices' => $results
];

header('Content-Type: application/json');
echo json_encode($output);
