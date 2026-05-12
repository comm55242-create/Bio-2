<?php
/**
 * recover_missing_stream.php
 * 
 * SSE streaming endpoint for recovery search.
 * Streams progress as each device is searched in real-time.
 */

require_once __DIR__ . '/configApp.php';
set_time_limit(0);
ini_set('memory_limit', '2G');
ini_set('output_buffering', 'off');
ini_set('zlib.output_compression', false);

header('Content-Type: text/event-stream');
header('Cache-Control: no-cache');
header('Connection: keep-alive');
header('X-Accel-Buffering: no');

while (ob_get_level()) ob_end_clean();

function sendSSE($event, $data) {
    echo "event: $event\n";
    echo "data: " . json_encode($data) . "\n\n";
    flush();
}

$source = $_GET['source'] ?? 'devices';

// ============================================================
// Load mismatch report
// ============================================================
$reportFile = __DIR__ . DIRECTORY_SEPARATOR . 'cv_exports' . DIRECTORY_SEPARATOR . 'cross_validation_report.csv';
if (!file_exists($reportFile)) {
    sendSSE('error_event', ['error' => 'No cross_validation_report.csv found in cv_exports. Run cross-validation first.']);
    exit;
}

$missingRecords = [];
$h = fopen($reportFile, 'r');
$hdr = fgetcsv($h);
// New CSV format: Name, Date, DeviceNo, DeviceName, UserID, Status, Count_A, Count_B, Difference
while (($row = fgetcsv($h)) !== false) {
    if (count($row) >= 6 && trim($row[5]) === 'Missing in B') {
        $missingRecords[] = [
            'name' => trim($row[0]),
            'date' => trim($row[1]),
            'deviceNo' => trim($row[2]),
            'deviceName' => trim($row[3]),
            'userId' => trim($row[4]),
            'countA' => (int)($row[6] ?? 0),
            'countB' => (int)($row[7] ?? 0),
        ];
    }
}
fclose($h);

if (empty($missingRecords)) {
    sendSSE('error', ['error' => 'No "Missing in B" records found.']);
    exit;
}

sendSSE('init', [
    'totalMissing' => count($missingRecords),
    'source' => $source
]);

// ============================================================
// Connect to Server 23 for badge lookup
// ============================================================
sendSSE('status', ['message' => 'Connecting to Server 23 for badge lookup...']);

function getServer23Stream() {
    try {
        $db = new PDO("odbc:Driver={ODBC Driver 17 for SQL Server};Server=192.168.0.23\\SQLEXPRESS;Database=att2000SQL23;UID=sa;PWD=sa;");
        $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        return $db;
    } catch (Exception $e) { return null; }
}

$db23 = getServer23Stream();
if (!$db23) {
    sendSSE('error', ['error' => 'Cannot connect to Server 23 for badge lookup']);
    exit;
}

$badgeMap = [];
$sql = "SELECT CAST(Name AS NVARCHAR(200)) AS Name, CAST(Badgenumber AS NVARCHAR(50)) AS Badgenumber FROM userinfo";
$stmt = $db23->query($sql);
while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    $n = strtoupper(trim($row['Name']));
    $b = trim($row['Badgenumber']);
    if ($b) $badgeMap[$n] = $b;
}

sendSSE('status', ['message' => 'Badge lookup complete (' . count($badgeMap) . ' users mapped)']);

// ============================================================
// Group by device
// ============================================================
$byDevice = [];
foreach ($missingRecords as $rec) {
    $dev = strtoupper($rec['deviceName']);
    if (!isset($byDevice[$dev])) $byDevice[$dev] = [];
    $byDevice[$dev][] = $rec;
}

$totalDevices = count($byDevice);
$deviceIdx = 0;
$totalFound = 0;
$totalNotFound = 0;

sendSSE('devices', [
    'totalDevices' => $totalDevices,
    'deviceList' => array_map(function($dev, $recs) { return ['name' => $dev, 'records' => count($recs)]; }, array_keys($byDevice), array_values($byDevice))
]);

// ============================================================
// Search each device
// ============================================================
$allFound = [];
$allNotFound = [];



foreach ($byDevice as $deviceName => $records) {
    $deviceIdx++;
    
    sendSSE('device_start', [
        'device' => $deviceName,
        'index' => $deviceIdx,
        'total' => $totalDevices,
        'recordsToSearch' => count($records),
        'uniqueUsers' => count(array_unique(array_column($records, 'name')))
    ]);
    
    // Build search data
    $searchRecords = [];
    foreach ($records as $rec) {
        $searchRecords[] = [
            'name' => $rec['name'],
            'date' => $rec['date'],
            'deviceName' => $rec['deviceName']
        ];
    }
    
    // Write temp JSON
    $tmpFile = __DIR__ . DIRECTORY_SEPARATOR . 'tmp_search_' . md5($deviceName) . '.json';
    file_put_contents($tmpFile, json_encode([
        'badges' => $badgeMap,
        'records' => $searchRecords
    ]));
    
    // Call bulk_device_search.py
    $script = __DIR__ . DIRECTORY_SEPARATOR . 'bulk_device_search.py';
    $cmd = "python \"$script\" \"$deviceName\" \"$tmpFile\" --json 2>&1";
    $output = shell_exec($cmd);
    
    if (file_exists($tmpFile)) @unlink($tmpFile);
    
    // Parse result
    $jsonStart = strpos($output, '{');
    $pyResult = null;
    if ($jsonStart !== false) {
        $pyResult = json_decode(substr($output, $jsonStart), true);
    }
    
    $devFound = 0;
    $devNotFound = 0;
    $devError = null;
    $devOnline = false;
    
    if ($pyResult && empty($pyResult['error'])) {
        $devOnline = $pyResult['online'] ?? true;
        
        if (!empty($pyResult['found'])) {
            // Build lookup keyed by NAME+TIMESTAMP to avoid badge mixing
            $foundMap = [];
            foreach ($pyResult['found'] as $f) {
                $searchName = strtoupper(trim($f['searchName'] ?? ''));
                $searchDate = substr($f['date'], 0, 16);
                $mapKey = $searchName . '|' . $searchDate;
                $foundMap[$mapKey] = $f;
            }
            
            foreach ($records as $rec) {
                $recName = strtoupper(trim($rec['name'] ?? ''));
                $targetDate = substr($rec['date'], 0, 16);
                $lookupKey = $recName . '|' . $targetDate;
                
                if (isset($foundMap[$lookupKey])) {
                    $devFoundRec = $foundMap[$lookupKey];
                    $rec['foundBadge'] = $devFoundRec['badge'] ?? '';
                    $rec['foundFromDevice'] = $deviceName;
                    $rec['foundTime'] = $devFoundRec['date'] ?? $rec['date'];
                    $rec['foundMachineNo'] = $devFoundRec['deviceNo'] ?? '';
                    $allFound[] = $rec;
                    $devFound++;
                } else {
                    $allNotFound[] = $rec;
                    $devNotFound++;
                }
            }
        } else {
            // Device is online but no records matched
            foreach ($records as $rec) {
                $allNotFound[] = $rec;
                $devNotFound++;
            }
        }
    } else {
        $devError = $pyResult['error'] ?? 'No response from Python script';
        $devOnline = $pyResult['online'] ?? false;
        foreach ($records as $rec) {
            $allNotFound[] = $rec;
            $devNotFound++;
        }
    }
    
    $totalFound += $devFound;
    $totalNotFound += $devNotFound;
    
    sendSSE('device_done', [
        'device' => $deviceName,
        'index' => $deviceIdx,
        'total' => $totalDevices,
        'found' => $devFound,
        'notFound' => $devNotFound,
        'totalRecordsOnDevice' => $pyResult['total_device_records'] ?? 0,
        'error' => $devError,
        'online' => $devOnline,
        'runningTotalFound' => $totalFound,
        'runningTotalNotFound' => $totalNotFound
    ]);
}

// Save found for sync
$syncFile = __DIR__ . DIRECTORY_SEPARATOR . 'recovery_sync_data.json';
file_put_contents($syncFile, json_encode(['source' => 'devices', 'records' => $allFound]));

// Build device summary
$deviceSummary = [];
foreach ($allFound as $r) {
    $dev = $r['deviceName'] ?? $r['foundFromDevice'] ?? 'Unknown';
    if (!isset($deviceSummary[$dev])) $deviceSummary[$dev] = ['device' => $dev, 'found' => 0, 'notFound' => 0];
    $deviceSummary[$dev]['found']++;
}
foreach ($allNotFound as $r) {
    $dev = $r['deviceName'] ?? 'Unknown';
    if (!isset($deviceSummary[$dev])) $deviceSummary[$dev] = ['device' => $dev, 'found' => 0, 'notFound' => 0];
    $deviceSummary[$dev]['notFound']++;
}
usort($deviceSummary, function($a, $b) { return $b['found'] - $a['found']; });

// Send final result
sendSSE('done', [
    'source' => $source,
    'totalMissing' => count($missingRecords),
    'found' => $totalFound,
    'notFound' => $totalNotFound,
    'canSync' => ($totalFound > 0),
    'sampleFound' => array_slice($allFound, 0, 10),
    'sampleNotFound' => array_slice($allNotFound, 0, 10),
    'deviceSummary' => array_values($deviceSummary),
    'error' => null
]);
