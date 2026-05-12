<?php
/**
 * payroll_export_backend.php
 * 
 * Fetches attendance for a user from Server 20 or Server 23
 * and formats in payroll format: BadgeNumber;DD/MM/YYYY HH:MM AM/PM
 *
 * Usage: php payroll_export_backend.php --user <name/badge> [--from Y-m-d] [--to Y-m-d] --source <server20|server23> --json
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
    file_put_contents($logFile, "[$time] [PAYROLL] $msg\n", FILE_APPEND);
}

// Hybrid Parameter Resolution (fix for $argc/Web warnings)
$user = '';
$device = '';
$dateFrom = '';
$dateTo = '';
$source = 'server23';
$jsonMode = false;

if (php_sapi_name() === 'cli') {
    for ($i = 1; $i < $argc; $i++) {
        switch ($argv[$i]) {
            case '--user':   $user     = $argv[++$i] ?? ''; break;
            case '--device': $device   = $argv[++$i] ?? ''; break;
            case '--from':   $dateFrom = $argv[++$i] ?? ''; break;
            case '--to':     $dateTo   = $argv[++$i] ?? ''; break;
            case '--source': $source   = $argv[++$i] ?? ''; break;
            case '--json':   $jsonMode = true; break;
        }
    }
} else {
    // AJAX Parameters
    $user     = $_REQUEST['pay_user'] ?? '';
    $device   = $_REQUEST['pay_device'] ?? '';
    $dateFrom = $_REQUEST['pay_from'] ?? '';
    $dateTo   = $_REQUEST['pay_to'] ?? '';
    $source   = $_REQUEST['pay_source'] ?? 'server23';
    $jsonMode = true;
}

writeDebug("--- BEGIN PAYROLL EXPORT ---");
writeDebug("Mode: " . php_sapi_name() . " | User: '$user' | Device: '$device' | Source: $source | Range: $dateFrom to $dateTo");
writeDebug("Raw POST keys: " . implode(', ', array_keys($_POST ?: [])));

if (empty($user) && empty($device)) {
    echo json_encode(['error' => 'User name/badge or Device name is required']);
    exit(1);
}

$userSearch = strtoupper(trim($user));
$deviceSearch = strtoupper(trim($device));

function queryServer20Payroll($userSearch, $deviceSearch, $dateFrom, $dateTo) {
    $conn = getOracleConnection();
    if (!$conn) {
        writeDebug("Oracle Connection Failed (Payroll)");
        return ['records' => [], 'error' => 'Connection failed: Oracle extension not loaded'];
    }
    
    $where = "1=1";
    $binds = [];

    if ($userSearch) {
        $where = "(UPPER(NAME) LIKE :uname OR BADGENUMBER = :ubadge)";
        $binds[':uname'] = "%$userSearch%";
        $binds[':ubadge'] = trim($userSearch);
    } elseif ($deviceSearch) {
        $where = "UPPER(MACHINEALIAS) = :dname";
        $binds[':dname'] = $deviceSearch;
    }
    
    $sql = "SELECT BADGENUMBER, NAME, TO_CHAR(CHECKTIME, 'YYYY-MM-DD HH24:MI:SS') AS CHECKTIME
            FROM ATTENDANCE_DATA 
            WHERE $where";
    
    if ($dateFrom) $sql .= " AND CHECKTIME >= TO_DATE('$dateFrom', 'YYYY-MM-DD')";
    if ($dateTo)   $sql .= " AND CHECKTIME < TO_DATE('$dateTo', 'YYYY-MM-DD') + 1";
    $sql .= " ORDER BY CHECKTIME ASC";
    
    $stmt = oci_parse($conn, $sql);
    foreach ($binds as $key => $val) {
        oci_bind_by_name($stmt, $key, $val);
    }
    
    $records = [];
    if (@oci_execute($stmt)) {
        while ($row = oci_fetch_assoc($stmt)) {
            $records[] = [
                'badge' => trim($row['BADGENUMBER']),
                'name' => trim($row['NAME']),
                'datetime' => $row['CHECKTIME']
            ];
        }
    }
    oci_free_statement($stmt);
    oci_close($conn);
    return ['records' => $records, 'error' => null];
}

function queryServer23Payroll($userSearch, $deviceSearch, $dateFrom, $dateTo) {
    try {
        $db = getS23Connection();
        if (!$db) throw new Exception("Connection failed");
    } catch (Exception $e) {
        writeDebug("S23 Connection Failed (Payroll): " . $e->getMessage());
        return ['records' => [], 'error' => 'Connection failed: ' . $e->getMessage()];
    }
    
    $uidList = '';
    $mid = null;
    $userMap = [];
    $machName = '';

    if ($userSearch) {
        $safeBadge = str_replace("'", "''", trim($userSearch));
        $safeName = str_replace("'", "''", $userSearch);
        $sqlUsers = "SELECT USERID, Name, Badgenumber FROM userinfo WHERE Badgenumber = '{$safeBadge}' OR UPPER(CAST(Name AS NVARCHAR(200))) LIKE '%{$safeName}%'";
        $userRows = $db->query($sqlUsers)->fetchAll(PDO::FETCH_ASSOC);
        
        $resolvedMap = [];
        foreach ($userRows as $u) {
            $resolvedMap[$u['USERID']] = ['name' => trim($u['Name']), 'badge' => trim($u['Badgenumber'])];
        }
        
        if (empty($resolvedMap)) return ['records' => [], 'error' => 'No matching users found for: ' . $userSearch];
        $uidList = implode(',', array_keys($resolvedMap));
        $userMap = $resolvedMap;
    }

    // Device lookup — runs independently so both filters can combine
    if ($deviceSearch) {
        $safeDev = str_replace("'", "''", $deviceSearch);
        $sqlMach = "SELECT MachineNumber, MachineAlias FROM Machines WHERE UPPER(CAST(MachineAlias AS NVARCHAR(100))) = '{$safeDev}'";
        $m = $db->query($sqlMach)->fetch(PDO::FETCH_ASSOC);
        if (!$m) return ['records' => [], 'error' => 'Device not found: ' . $deviceSearch];
        $mid = $m['MachineNumber'];
        $machName = trim($m['MachineAlias']);
        writeDebug("Resolved Device: $machName (MachineNumber=$mid)");
    }

    $sql = "SELECT USERID, SENSORID, CheckTime FROM checkinout WHERE 1=1";
    if ($uidList) $sql .= " AND USERID IN ($uidList)";
    if ($mid !== null) $sql .= " AND SENSORID = $mid";
    
    if ($dateFrom) {
        $safeFrom = str_replace("'", "''", $dateFrom);
        $sql .= " AND CheckTime >= '{$safeFrom}'";
    }
    if ($dateTo) {
        $safeTo = str_replace("'", "''", $dateTo);
        $sql .= " AND CheckTime < DATEADD(day, 1, CAST('{$safeTo}' AS DATE))";
    }
    $sql .= " ORDER BY CheckTime ASC";
    
    try {
        $stmt = $db->query($sql);
        $records = [];
        
        // If device search, we need a massive user lookup once to fill the map
        if ($deviceSearch && empty($userMap)) {
            $uStmt = $db->query("SELECT USERID, Name, Badgenumber FROM userinfo");
            while ($u = $uStmt->fetch(PDO::FETCH_ASSOC)) {
                $userMap[$u['USERID']] = ['name' => trim($u['Name']), 'badge' => trim($u['Badgenumber'])];
            }
        }

        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $uInfo = $userMap[$row['USERID']] ?? ['name' => 'Unknown (' . $row['USERID'] . ')', 'badge' => 'N/A'];
            $records[] = [
                'badge' => $uInfo['badge'],
                'name' => $uInfo['name'],
                'datetime' => substr($row['CheckTime'], 0, 19)
            ];
        }
        return ['records' => $records, 'error' => null];
    } catch (Exception $e) {
        return ['records' => [], 'error' => 'Query failed: ' . $e->getMessage()];
    }
}

function queryDevices($device, $user, $dateFrom, $dateTo) {
    if (empty($device)) return ['records' => [], 'error' => 'Device name is required for live device pull'];
    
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
            $filepath = $result['filepath'] ?? '';
            if ($filepath && file_exists($filepath)) {
                $h = fopen($filepath, 'r');
                fgetcsv($h); // skip header
                while (($row = fgetcsv($h)) !== false) {
                    if (count($row) >= 5) {
                        $records[] = [
                            'badge' => trim($row[0]),
                            'name' => trim($row[1]),
                            'datetime' => trim($row[2])
                        ];
                    }
                }
                fclose($h);
            }
            return ['records' => $records, 'error' => null];
        }
        return ['records' => [], 'error' => $result['error'] ?? 'Unknown device error'];
    }
    return ['records' => [], 'error' => 'Failed to connect to device scanner.'];
}

// Execute
switch ($source) {
    case 'server20':
        $result = queryServer20Payroll($userSearch, $deviceSearch, $dateFrom, $dateTo);
        break;
    case 'server23':
        $result = queryServer23Payroll($userSearch, $deviceSearch, $dateFrom, $dateTo);
        break;
    case 'devices':
        $result = queryDevices($deviceSearch, $userSearch, $dateFrom, $dateTo);
        break;
    default:
        $result = ['records' => [], 'error' => 'Unknown source: ' . $source];
}

if ($result['error']) {
    echo json_encode(['error' => $result['error']]);
    exit(1);
}

// Format as payroll: Name;DD/MM/YYYY HH:MM AM/PM
$payrollLines = [];
foreach ($result['records'] as $r) {
    $ts = strtotime($r['datetime']);
    if ($ts) {
        $formatted = date('d/m/Y h:i A', $ts);
        $payrollLines[] = ($r['badge'] ?: $r['name']) . ';' . $formatted;
    }
}

// Write payroll file
$cvDir = __DIR__ . DIRECTORY_SEPARATOR . 'cv_exports';
if (!is_dir($cvDir)) { mkdir($cvDir, 0777, true); }
$ident = $user ? $user : $device;
$outFile = $cvDir . DIRECTORY_SEPARATOR . 'payroll_' . preg_replace('/[^a-zA-Z0-9]/', '_', $ident) . '.txt';
file_put_contents($outFile, implode("\n", $payrollLines));

// Also write CSV version
$csvFile = $cvDir . DIRECTORY_SEPARATOR . 'payroll_' . preg_replace('/[^a-zA-Z0-9]/', '_', $ident) . '.csv';
$cf = fopen($csvFile, 'w');
foreach ($payrollLines as $line) {
    fwrite($cf, $line . "\n");
}
fclose($cf);

// Determine display name
$displayName = 'System Search';
if ($device) {
    $displayName = "Device: $device";
} elseif (!empty($result['records'])) {
    $displayName = $result['records'][0]['name'] ?? $user;
} else {
    $displayName = $user ?: 'Unknown';
}
if ($source === 'devices') $displayName = "Live Device: " . ($device ?: 'Combined');

$output = [
    'user' => $user,
    'device' => $device,
    'displayName' => $displayName,
    'source' => $source,
    'date_from' => $dateFrom ?: 'all',
    'date_to' => $dateTo ?: 'all',
    'total_records' => count($result['records']),
    'payroll_file' => 'cv_exports/' . basename($outFile),
    'csv_file' => 'cv_exports/' . basename($csvFile),
    'sample' => array_slice($payrollLines, 0, 20)
];

echo json_encode($output);
