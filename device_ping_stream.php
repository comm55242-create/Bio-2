<?php
/**
 * device_ping_stream.php
 * 
 * Server-Sent Events (SSE) endpoint that pings devices one-by-one
 * and streams results in real-time to the browser.
 */

require_once __DIR__ . '/config.php';
set_time_limit(0);
ini_set('output_buffering', 'off');
ini_set('zlib.output_compression', false);

header('Content-Type: text/event-stream');
header('Cache-Control: no-cache');
header('Connection: keep-alive');
header('X-Accel-Buffering: no');

// Disable output buffering
while (ob_get_level()) ob_end_clean();

// CRITICAL: Release session lock so other pages can load while this stream is active.
// This prevents the dashboard from "hanging" when multiple people log in.
if (session_status() === PHP_SESSION_NONE) session_start();
session_write_close();

function sendSSE($event, $data) {
    echo "event: $event\n";
    echo "data: " . json_encode($data) . "\n\n";
    if (ob_get_level() > 0) ob_flush();
    flush();
}

$conn = getOracleConnection();
if (!$conn) {
    sendSSE('error_event', ['error' => 'Oracle Connection Failed']);
    exit;
}

// Load device list from Oracle
$devices = [];
$sql = "SELECT DEVICE_NO as ID, NAME, IP_ADDRESS as IP, STATUS, 
               TO_CHAR(LAST_PING, 'YYYY-MM-DD HH24:MI:SS') as LAST_SUCCESS,
               TO_CHAR(SYNC_TIME, 'YYYY-MM-DD HH24:MI:SS') as LAST_SYNC
        FROM DEVICES 
        ORDER BY NAME ASC";

$stmt = oci_parse($conn, $sql);
oci_execute($stmt);
while (($row = oci_fetch_array($stmt, OCI_ASSOC + OCI_RETURN_NULLS)) !== false) {
    $devices[] = [
        'id'          => $row['ID'],
        'name'        => $row['NAME'],
        'ip'          => $row['IP'],
        'status'      => $row['STATUS'],
        'lastSuccess' => $row['LAST_SUCCESS'] ?: $row['LAST_SYNC'] // Smart Fallback
    ];
}
oci_free_statement($stmt);

// Send initial count
sendSSE('init', ['total' => count($devices)]);

$onlineCount = 0;
$offlineCount = 0;

function pingDevice($ip) {
    $output = [];
    $exitCode = 0;
    // On Windows, -n 1 -w 1500 (1.5s timeout)
    exec("ping -n 1 -w 1500 $ip 2>&1", $output, $exitCode);
    $outputStr = implode("\n", $output);
    return (stripos($outputStr, 'TTL=') !== false);
}

foreach ($devices as $idx => $dev) {
    // Check for "STOP" signal (you can implement a file-based lock if needed, but for now EventSource.close() handles it)
    
    $isOnline = pingDevice($dev['ip']);
    if (!$isOnline) {
        $isOnline = pingDevice($dev['ip']); // Quick retry
    }

    $now = new DateTime();
    $statusText = $isOnline ? 'Online' : 'Offline';
    $offlineDuration = '';
    $lastSuccess = $dev['lastSuccess'];

    if ($isOnline) {
        $onlineCount++;
        $lastSuccess = $now->format('Y-m-d H:i:s');
        
        // Update Oracle: Online status and refresh LAST_PING
        $upd = "UPDATE DEVICES SET STATUS = 'Online', LAST_PING = SYSDATE WHERE DEVICE_NO = :id";
        $ustmt = oci_parse($conn, $upd);
        oci_bind_by_name($ustmt, ":id", $dev['id']);
        oci_execute($ustmt);
        oci_free_statement($ustmt);
    } else {
        $offlineCount++;
        
        // Update Oracle: Only status (don't overwrite LAST_PING)
        $upd = "UPDATE DEVICES SET STATUS = 'Offline' WHERE DEVICE_NO = :id";
        $ustmt = oci_parse($conn, $upd);
        oci_bind_by_name($ustmt, ":id", $dev['id']);
        oci_execute($ustmt);
        oci_free_statement($ustmt);

        // Calculate time since last success
        if ($lastSuccess) {
            try {
                $lastDate = new DateTime($lastSuccess);
                $diff = $now->diff($lastDate);
                $totalHours = ($diff->days * 24) + $diff->h;
                
                if ($totalHours < 1) {
                    $offlineDuration = $diff->i . ' min' . ($diff->i !== 1 ? 's' : '') . ' ago';
                } elseif ($totalHours < 24) {
                    $offlineDuration = $totalHours . ' hour' . ($totalHours !== 1 ? 's' : '') . ' ago';
                } else {
                    $offlineDuration = $diff->days . ' day' . ($diff->days !== 1 ? 's' : '') . ' ago';
                }
            } catch (Exception $e) { $offlineDuration = 'Unknown'; }
        } else {
            $offlineDuration = 'Never seen';
        }
    }

    sendSSE('device', [
        'index'           => $idx,
        'id'              => $dev['id'],
        'name'            => $dev['name'],
        'ip'              => $dev['ip'],
        'online'          => $isOnline,
        'lastSuccess'     => $lastSuccess ?: 'Never',
        'offlineDuration' => $offlineDuration,
        'progress'        => ($idx + 1) . '/' . count($devices),
        'onlineCount'     => $onlineCount,
        'offlineCount'    => $offlineCount
    ]);
}

oci_close($conn);

sendSSE('done', [
    'timestamp' => date('Y-m-d H:i:s'),
    'total'     => count($devices),
    'online'    => $onlineCount,
    'offline'   => $offlineCount
]);
