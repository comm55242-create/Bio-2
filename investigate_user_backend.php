<?php
/**
 * investigate_user_backend.php
 * 
 * Multi-source user investigation backend.
 * Sources: Devices (pyzk), Server 20 (Oracle), Server 23 (SQL Server)
 * 
 * POST params: inv_user, inv_device, inv_from, inv_to, inv_source
 * Returns JSON via shell_exec from cross_validate_app.php
 * 
 * Usage: php investigate_user_backend.php --user <name> --device <dev> [--from Y-m-d] [--to Y-m-d] --source <devices|server20|server23|devices+server20> --json
 */

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/configApp.php';
ini_set('memory_limit', '2G');
set_time_limit(300);

/**
 * STABILITY SHIELD: Capture fatals to prevent server crash
 */
register_shutdown_function(function() {
    $error = error_get_last();
    if ($error && ($error['type'] === E_ERROR || $error['type'] === E_PARSE || $error['type'] === E_COMPILE_ERROR)) {
        $msg = "CRITICAL FATAL: " . $error['message'] . " in " . $error['file'] . ":" . $error['line'];
        $logFile = __DIR__ . '/logs/backend.log';
        if (!is_dir(__DIR__ . '/logs')) @mkdir(__DIR__ . '/logs', 0777, true);
        file_put_contents($logFile, "[" . date('Y-m-d H:i:s') . "] [STABILITY] $msg\n", FILE_APPEND);
        @header('Content-Type: application/json');
        @ob_clean();
        echo json_encode(['error' => 'Backend crashed. Process protected. See automation/logs/backend.log']);
    }
});

function writeDebug($msg) {
    $logFile = __DIR__ . '/logs/backend.log';
    if (!is_dir(__DIR__ . '/logs')) @mkdir(__DIR__ . '/logs', 0777, true);
    $time = date('Y-m-d H:i:s');
    file_put_contents($logFile, "[$time] [INVESTIGATE] $msg\n", FILE_APPEND);
}

// Hybrid Parameter Resolution (fix for $argc/Web warnings)
$user = '';
$device = '';
$dateFrom = '';
$dateTo = '';
$source = 'devices';
$jsonMode = false;

if (php_sapi_name() === 'cli') {
    for ($i = 1; $i < $argc; $i++) {
        switch ($argv[$i]) {
            case '--user':   $user   = $argv[++$i] ?? ''; break;
            case '--device': $device = $argv[++$i] ?? ''; break;
            case '--from':   $dateFrom = $argv[++$i] ?? ''; break;
            case '--to':     $dateTo   = $argv[++$i] ?? ''; break;
            case '--source': $source   = $argv[++$i] ?? ''; break;
            case '--json':   $jsonMode = true; break;
        }
    }
} else {
    // Browser/AJAX parameters (from invForm)
    $user     = $_REQUEST['inv_user'] ?? '';
    $device   = $_REQUEST['inv_device'] ?? '';
    $dateFrom = $_REQUEST['inv_from'] ?? '';
    $dateTo   = $_REQUEST['inv_to'] ?? '';
    $source   = $_REQUEST['inv_source'] ?? 'devices';
    $jsonMode = true; // Always JSON for web
}

writeDebug("--- BEGIN INVESTIGATION ---");
writeDebug("Mode: " . php_sapi_name() . " | User: $user | Source: $source | Range: $dateFrom to $dateTo");

if (empty($user)) {
    echo json_encode(['error' => 'User name/ID is required']);
    exit(1);
}

$userSearch = strtoupper(trim($user));
$allRecords = [];
$sourceInfo = [];

// ============================================================
// SOURCE: ZKTeco Devices (via Python pyzk)
// ============================================================
function queryDevices($device, $user, $dateFrom, $dateTo) {
    $script = __DIR__ . DIRECTORY_SEPARATOR . 'investigate_user.py';
    $python = PYTHON_EXECUTABLE;
    $cmd = "\"$python\" \"$script\" \"$device\" \"$user\"";
    if ($dateFrom) $cmd .= " --from $dateFrom";
    if ($dateTo) $cmd .= " --to $dateTo";
    $cmd .= " --json 2>&1";
    
    $output = shell_exec($cmd);
    $jsonStart = strpos($output, '{');
    if ($jsonStart !== false) {
        $result = json_decode(substr($output, $jsonStart), true);
        if ($result && !isset($result['error'])) {
            $records = [];
            // Convert pyzk format to unified format
            $filepath = $result['filepath'] ?? '';
            if ($filepath && file_exists($filepath)) {
                $h = fopen($filepath, 'r');
                $hdr = fgetcsv($h); // skip header
                while (($row = fgetcsv($h)) !== false) {
                    if (count($row) >= 5) {
                        $records[] = [
                            'USERID' => trim($row[0]),
                            'Name' => trim($row[1]),
                            'DateTime' => trim($row[2]),
                            'DeviceNo' => trim($row[3]),
                            'DeviceName' => trim($row[4]),
                            'Source' => 'Device'
                        ];
                    }
                }
                fclose($h);
            }
            writeDebug("Device Search: Success. Found " . count($records) . " records.");
            return [
                'records' => $records,
                'info' => [
                    'source' => 'Devices',
                    'count' => count($records)
                ]
            ];
        }
        return ['records' => [], 'info' => ['source' => 'Devices', 'error' => $result['error'] ?? 'Unknown error']];
    }
    
    writeDebug("Python execution failed. cmd: $cmd, output: " . ($output ?? 'NULL'));
    return ['records' => [], 'info' => ['source' => 'Devices', 'error' => 'Failed to execute Python script. Check automation/logs/backend.log']];
}

// ============================================================
// SOURCE: Server 20 Oracle (ATTENDANCE_DATA table)
// ============================================================
function queryServer20($userSearch, $device, $dateFrom, $dateTo) {
    $conn = getOracleConnection();
    if (!$conn) {
        writeDebug("Oracle Connection Failed: " . json_encode(oci_error()));
        return ['records' => [], 'info' => ['source' => 'Server 20 (Oracle)', 'error' => 'Connection failed: Oracle extension not loaded']];
    }
    
    $where = "(UPPER(NAME) LIKE :uname OR BADGENUMBER = :ubadge)";
    $binds = [':uname' => "%$userSearch%", ':ubadge' => trim($userSearch)];
    
    if ($device) {
        $where .= " AND UPPER(MACHINEALIAS) = :devname";
        $binds[':devname'] = strtoupper(trim($device));
    }
    
    $sql = "SELECT BADGENUMBER, NAME, TO_CHAR(CHECKTIME, 'YYYY-MM-DD HH24:MI:SS') AS CHECKTIME, MACHINENUMBER, MACHINEALIAS 
            FROM ATTENDANCE_DATA 
            WHERE $where";
            
    if ($dateFrom) {
        $sql .= " AND CHECKTIME >= TO_DATE(:dfrom, 'YYYY-MM-DD')";
        $binds[':dfrom'] = $dateFrom;
    }
    if ($dateTo) {
        $sql .= " AND CHECKTIME < TO_DATE(:dto, 'YYYY-MM-DD') + 1";
        $binds[':dto'] = $dateTo;
    }
    $sql .= " ORDER BY CHECKTIME ASC";
    
    $stmt = oci_parse($conn, $sql);
    foreach ($binds as $k => $v) {
        oci_bind_by_name($stmt, $k, $binds[$k]);
    }
    
    $records = [];
    if (@oci_execute($stmt)) {
        while ($row = oci_fetch_assoc($stmt)) {
            $records[] = [
                'USERID' => trim($row['BADGENUMBER']),
                'Name' => trim($row['NAME']),
                'DateTime' => $row['CHECKTIME'],
                'DeviceNo' => $row['MACHINENUMBER'] ?? '',
                'DeviceName' => $row['MACHINEALIAS'] ?? '',
                'Source' => 'Server20'
            ];
        }
    }
    oci_free_statement($stmt);
    oci_close($conn);
    writeDebug("Oracle Search: Success. Found " . count($records) . " records.");
    return ['records' => $records, 'info' => ['source' => 'Server 20 (Oracle)', 'count' => count($records)]];
}

// ============================================================
// SOURCE: Server 23 SQL Server (att2000SQL23)
// ============================================================
function queryServer23($userSearch, $device, $dateFrom, $dateTo) {
    try {
        $db = getS23Connection();
        if (!$db) throw new Exception("Connection failed");
    } catch (Exception $e) {
        writeDebug("S23 Connection Error: " . $e->getMessage());
        return ['records' => [], 'info' => ['source' => 'Server 23 (SQL Server)', 'error' => $e->getMessage()]];
    }
    
    $safeBadge = str_replace("'", "''", trim($userSearch));
    $safeName = str_replace("'", "''", $userSearch);
    $userMap = [];
    $uidList = '';
    $mid = null;

    // Step 1: Resolve Users
    $sqlUsers = "SELECT USERID, Name, Badgenumber FROM userinfo WHERE Badgenumber = '{$safeBadge}' OR UPPER(CAST(Name AS NVARCHAR(200))) LIKE '%{$safeName}%'";
    $userRows = $db->query($sqlUsers)->fetchAll(PDO::FETCH_ASSOC);
    
    foreach ($userRows as $u) {
        $userMap[$u['USERID']] = ['name' => trim($u['Name']), 'badge' => trim($u['Badgenumber'])];
    }
    
    if (empty($userMap)) return ['records' => [], 'info' => ['source' => 'Server 23 (SQL Server)', 'error' => 'No matching users found']];
    $uidList = implode(',', array_keys($userMap));

    // Step 2: Resolve Device if needed
    if ($device) {
        $safeDev = str_replace("'", "''", $device);
        $sqlMach = "SELECT MachineNumber, MachineAlias FROM Machines WHERE UPPER(CAST(MachineAlias AS NVARCHAR(100))) = '{$safeDev}'";
        $m = $db->query($sqlMach)->fetch(PDO::FETCH_ASSOC);
        if ($m) {
            $mid = $m['MachineNumber'];
        } else {
            return ['records' => [], 'info' => ['source' => 'Server 23 (SQL Server)', 'total_found' => 0]];
        }
    }

    // Step 3: Query Logs
    $sql = "SELECT USERID, SENSORID, CheckTime FROM checkinout WHERE USERID IN ($uidList)";
    if ($mid !== null) $sql .= " AND SENSORID = $mid";
    
    if ($dateFrom) $sql .= " AND CheckTime >= '{$dateFrom}'";
    if ($dateTo)   $sql .= " AND CheckTime < DATEADD(day, 1, CAST('{$dateTo}' AS DATE))";
    $sql .= " ORDER BY CheckTime ASC";
    
    try {
        $stmt = $db->query($sql);
        $records = [];
        $machMap = []; // Cache machines for display
        
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $uInfo = $userMap[$row['USERID']] ?? ['name' => 'Unknown', 'badge' => 'N/A'];
            
            // Lazy load machine name
            $sn = $row['SENSORID'];
            if (!isset($machMap[$sn])) {
                $mStmt = $db->query("SELECT MachineAlias FROM Machines WHERE MachineNumber = $sn");
                $mRow = $mStmt->fetch(PDO::FETCH_ASSOC);
                $machMap[$sn] = $mRow ? trim($mRow['MachineAlias']) : "Dev $sn";
            }

            $records[] = [
                'USERID' => $uInfo['badge'],
                'Name' => $uInfo['name'],
                'DateTime' => substr($row['CheckTime'], 0, 19),
                'DeviceNo' => $sn,
                'DeviceName' => $machMap[$sn],
                'Source' => 'Server23'
            ];
        }
        writeDebug("S23 Search: Success. Found " . count($records) . " records.");
        return ['records' => $records, 'info' => ['source' => 'Server 23 (SQL Server)', 'count' => count($records)]];
    } catch (Exception $e) {
        return ['records' => [], 'info' => ['source' => 'Server 23 (SQL Server)', 'error' => $e->getMessage()]];
    }
}

// ============================================================
// EXECUTE based on source selection
// ============================================================
switch ($source) {
    case 'devices':
        if (empty($device)) { echo json_encode(['error' => 'Device name is required for device source']); exit(1); }
        $devResult = queryDevices($device, $user, $dateFrom, $dateTo);
        $allRecords = $devResult['records'];
        $sourceInfo[] = $devResult['info'];
        break;
        
    case 'server20':
        $s20Result = queryServer20($userSearch, $device, $dateFrom, $dateTo);
        $allRecords = $s20Result['records'];
        $sourceInfo[] = $s20Result['info'];
        break;
        
    case 'server23':
        $s23Result = queryServer23($userSearch, $device, $dateFrom, $dateTo);
        $allRecords = $s23Result['records'];
        $sourceInfo[] = $s23Result['info'];
        break;
        
    case 'devices+server20':
        if (empty($device)) { echo json_encode(['error' => 'Device name is required for device source']); exit(1); }
        $devResult = queryDevices($device, $user, $dateFrom, $dateTo);
        $s20Result = queryServer20($userSearch, $device, $dateFrom, $dateTo);
        $allRecords = array_merge($devResult['records'], $s20Result['records']);
        $sourceInfo[] = $devResult['info'];
        $sourceInfo[] = $s20Result['info'];
        break;
        
    default:
        echo json_encode(['error' => "Unknown source: $source"]);
        exit(1);
}

// Write CSV output
$cvDir = __DIR__ . DIRECTORY_SEPARATOR . 'cv_exports';
if (!is_dir($cvDir)) { mkdir($cvDir, 0777, true); }
$outFile = $cvDir . DIRECTORY_SEPARATOR . "investigation_{$source}_" . preg_replace('/[^a-zA-Z0-9]/', '_', $user) . ".csv";
$rf = fopen($outFile, 'w');
fputcsv($rf, ['USER ID', 'Name', 'Date/Time', 'Device No.', 'Device Name', 'Source']);
foreach ($allRecords as $r) {
    fputcsv($rf, [$r['USERID'], $r['Name'], $r['DateTime'], $r['DeviceNo'], $r['DeviceName'], $r['Source']]);
}
fclose($rf);

// Build output
$output = [
    'user' => $user,
    'source' => $source,
    'date_from' => $dateFrom ?: 'all',
    'date_to' => $dateTo ?: 'all',
    'matched_records' => count($allRecords),
    'file' => 'cv_exports/' . basename($outFile),
    'filepath' => $outFile,
    'sources' => $sourceInfo,
    'sample' => $allRecords
];

if ($jsonMode) {
    echo json_encode($output);
} else {
    echo "\n=== Investigation Results ===\n";
    echo "User: $user\n";
    echo "Source: $source\n";
    echo "Records Found: " . count($allRecords) . "\n";
    echo "CSV: " . basename($outFile) . "\n";
    foreach ($sourceInfo as $si) {
        echo "  " . $si['source'] . ": " . (isset($si['error']) ? "ERROR - " . $si['error'] : ($si['total_found'] ?? $si['total_on_device'] ?? 0) . " records") . "\n";
    }
    echo "============================\n";
}
