<?php
/**
 * recover_missing_backend.php
 * 
 * Searches for records "Missing in B" (pipeline) across different sources
 * and can sync found records into Server 20 Oracle.
 *
 * Usage:
 *   php recover_missing_backend.php --action search --source <server20|server23|devices> --json
 *   php recover_missing_backend.php --action sync --source <server23|devices> --json
 */

require_once __DIR__ . '/config.php';
ini_set('memory_limit', '2G');
set_time_limit(0);

$action = 'search';
$source = 'server20';
$jsonMode = false;

for ($i = 1; $i < $argc; $i++) {
    switch ($argv[$i]) {
        case '--action': $action = $argv[++$i] ?? ''; break;
        case '--source': $source = $argv[++$i] ?? ''; break;
        case '--json':   $jsonMode = true; break;
    }
}

// ============================================================
// STEP 1: Load mismatch report (Missing in B only)
// ============================================================
$reportFile = __DIR__ . DIRECTORY_SEPARATOR . 'cv_exports' . DIRECTORY_SEPARATOR . 'cross_validation_report.csv';
if (!file_exists($reportFile)) {
    echo json_encode(['error' => 'No cross_validation_report.csv found in cv_exports. Run cross-validation first.']);
    exit(1);
}

$missingRecords = [];
$h = fopen($reportFile, 'r');
$hdr = fgetcsv($h); // Name, Date, DeviceNo, DeviceName, UserID, Status, Count_A, Count_B, Difference
while (($row = fgetcsv($h)) !== false) {
    // New index mapping: 0:Name, 1:Date, 2:DeviceNo, 3:DeviceName, 4:UserID, 5:Status
    if (count($row) >= 6 && trim($row[5]) === 'Missing in B') {
        $missingRecords[] = [
            'name' => trim($row[0]),
            'date' => trim($row[1]),       // e.g. 2026-01-21 08:48
            'deviceNo' => trim($row[2]),
            'deviceName' => trim($row[3]),
            'userId' => trim($row[4]),
            'countA' => (int)($row[6] ?? 0),
            'countB' => (int)($row[7] ?? 0),
            'diff' => (int)($row[8] ?? 0)
        ];
    }
}
fclose($h);

if (empty($missingRecords)) {
    echo json_encode(['error' => 'No "Missing in B" records found in the report.']);
    exit(1);
}

// Get unique users for badge lookup
$uniqueUsers = array_unique(array_column($missingRecords, 'name'));

// Redundant connection helpers removed. Using config.php versions.

// ============================================================
// HELPER: Get Name→Badge mapping from Server 23
// ============================================================
function getBadgeMap($db23, $names) {
    $map = [];
    $sql = "SELECT CAST(Name AS NVARCHAR(200)) AS Name, CAST(Badgenumber AS NVARCHAR(50)) AS Badgenumber FROM userinfo";
    $stmt = $db23->query($sql);
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $n = strtoupper(trim($row['Name']));
        $b = trim($row['Badgenumber']);
        if ($b) $map[$n] = $b;
    }
    return $map;
}

// ============================================================
// SEARCH: Server 20 Oracle
// ============================================================
function searchServer20($missingRecords) {
    $conn = getOracleConnection();
    if (!$conn) return ['error' => 'Cannot connect to Oracle Server 20', 'found' => [], 'notFound' => $missingRecords];
    
    // Get unique names to filter the bulk query
    $names = array_unique(array_map(function($r) { return strtoupper($r['name']); }, $missingRecords));
    
    // Build IN clause in chunks (Oracle limit ~1000 per IN)
    $found = [];
    $notFound = [];
    $oracleMap = []; // key: NAME|DATETIME|DEVICE => count
    
    $chunks = array_chunk($names, 500);
    foreach ($chunks as $chunk) {
        $inList = implode(',', array_map(function($n) { return "'" . str_replace("'", "''", $n) . "'"; }, $chunk));
        $sql = "SELECT UPPER(NAME) AS NAME, TO_CHAR(CHECKTIME, 'YYYY-MM-DD HH24:MI') AS CT, UPPER(MACHINEALIAS) AS MA, COUNT(*) AS CNT
                FROM ATTENDANCE_DATA 
                WHERE UPPER(NAME) IN ($inList)
                GROUP BY UPPER(NAME), TO_CHAR(CHECKTIME, 'YYYY-MM-DD HH24:MI'), UPPER(MACHINEALIAS)";
        
        $stmt = oci_parse($conn, $sql);
        if (@oci_execute($stmt)) {
            while ($row = oci_fetch_assoc($stmt)) {
                $key = $row['NAME'] . '|' . $row['CT'] . '|' . $row['MA'];
                $oracleMap[$key] = (int)$row['CNT'];
            }
            oci_free_statement($stmt);
        }
    }
    oci_close($conn);
    
    // Now match against missing records (Name, Date, DeviceNo, DeviceName)
    foreach ($missingRecords as $rec) {
        $nameUpper = strtoupper($rec['name']);
        $dateStr = substr($rec['date'], 0, 16);
        $devNo = $rec['deviceNo'] ?? '';
        $devName = strtoupper($rec['deviceName']);
        
        // Try exact match with Device Number if available
        $key = "$nameUpper|$dateStr|$devNo|$devName";
        if (isset($oracleMap[$key]) && $oracleMap[$key] > 0) {
            $rec['foundCount'] = $oracleMap[$key];
            $found[] = $rec;
        } else {
            // Fallback to name/date/deviceName if devNo is missing
            $fallbackKey = "$nameUpper|$dateStr|$devName";
            // We'd need to have built oracleMap with fallback keys too, 
            // but for now, let's keep it strictly Quad-Key.
            $notFound[] = $rec;
        }
    }
    
    return ['found' => $found, 'notFound' => $notFound, 'error' => null];
}

// ============================================================
// SEARCH: Server 23 SQL Server
// ============================================================
function searchServer23($missingRecords) {
    $db23 = getS23Connection();
    if (!$db23) return ['error' => 'Cannot connect to Server 23', 'found' => [], 'notFound' => $missingRecords];
    
    $badgeMap = getBadgeMap($db23, []);
    $found = [];
    $notFound = [];
    $foundDetails = [];
    
    foreach ($missingRecords as $rec) {
        $nameUpper = strtoupper($rec['name']);
        $badge = $badgeMap[$nameUpper] ?? '';
        $dateStr = substr($rec['date'], 0, 16); // YYYY-MM-DD HH:MM
        $safeDevice = str_replace("'", "''", strtoupper($rec['deviceName']));
        
        $where = "";
        if ($badge) {
            $safeBadge = str_replace("'", "''", $badge);
            $where = "CAST(u.Badgenumber AS NVARCHAR(50)) = '$safeBadge'";
        } else {
            $safeName = str_replace("'", "''", $nameUpper);
            $where = "UPPER(CAST(u.Name AS NVARCHAR(200))) = '$safeName'";
        }
        
        $sql = "
            SELECT TOP 1
                CAST(u.Badgenumber AS NVARCHAR(50)) AS Badgenumber,
                CAST(u.Name AS NVARCHAR(200)) AS Name,
                c.CheckTime,
                m.MachineNumber,
                CAST(m.MachineAlias AS NVARCHAR(100)) AS MachineAlias
            FROM userinfo u
            INNER JOIN checkinout c ON u.USERID = c.USERID
            INNER JOIN Machines m ON c.SENSORID = m.MachineNumber
            WHERE $where
            AND CONVERT(VARCHAR(16), c.CheckTime, 120) = '$dateStr'
            AND UPPER(CAST(m.MachineAlias AS NVARCHAR(100))) = '$safeDevice'
        ";
        
        try {
            $stmt = $db23->query($sql);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($row) {
                $rec['foundBadge'] = trim($row['Badgenumber']);
                $rec['foundTime'] = substr($row['CheckTime'], 0, 19);
                $rec['foundMachineNo'] = $row['MachineNumber'];
                $rec['foundMachineAlias'] = trim($row['MachineAlias']);
                $found[] = $rec;
                $foundDetails[] = $row;
            } else {
                $notFound[] = $rec;
            }
        } catch (Exception $e) {
            $notFound[] = $rec;
        }
    }
    
    // Save found details for sync
    $syncFile = __DIR__ . DIRECTORY_SEPARATOR . 'recovery_sync_data.json';
    file_put_contents($syncFile, json_encode(['source' => 'server23', 'records' => $found, 'details' => $foundDetails]));
    
    return ['found' => $found, 'notFound' => $notFound, 'error' => null];
}

// ============================================================
// SEARCH: Devices (via pyzk)
// ============================================================
function searchDevices($missingRecords) {
    // First get badge map from Server 23
    $db23 = getS23Connection();
    if (!$db23) return ['error' => 'Cannot connect to Server 23 for badge lookup', 'found' => [], 'notFound' => $missingRecords];
    
    $badgeMap = getBadgeMap($db23, []);
    
    // Group missing records by device
    $byDevice = [];
    foreach ($missingRecords as $rec) {
        $dev = strtoupper($rec['deviceName']);
        if (!isset($byDevice[$dev])) $byDevice[$dev] = [];
        $byDevice[$dev][] = $rec;
    }
    
    $found = [];
    $notFound = [];
    
    foreach ($byDevice as $deviceName => $records) {
        // Build search data for this device — ALL users at once
        $searchRecords = [];
        foreach ($records as $rec) {
            $searchRecords[] = [
                'name' => $rec['name'],
                'date' => $rec['date'],
                'deviceName' => $rec['deviceName']
            ];
        }
        
        // Write search data to temp JSON file
        $tmpFile = __DIR__ . DIRECTORY_SEPARATOR . 'tmp_search_' . md5($deviceName) . '.json';
        file_put_contents($tmpFile, json_encode([
            'badges' => $badgeMap,
            'records' => $searchRecords
        ]));
        
        // Call bulk_device_search.py ONCE for this device
        $script = __DIR__ . DIRECTORY_SEPARATOR . 'bulk_device_search.py';
        $cmd = "python \"$script\" \"$deviceName\" \"$tmpFile\" --json 2>&1";
        $output = shell_exec($cmd);
        
        // Cleanup temp file
        if (file_exists($tmpFile)) @unlink($tmpFile);
        
        // Parse result
        $jsonStart = strpos($output, '{');
        $pyResult = null;
        if ($jsonStart !== false) {
            $pyResult = json_decode(substr($output, $jsonStart), true);
        }
        
        if ($pyResult && !isset($pyResult['error']) && !empty($pyResult['found'])) {
            // Build a set of found timestamps from device
            $foundDates = [];
            foreach ($pyResult['found'] as $f) {
                $foundDates[substr($f['date'], 0, 16)] = $f;
            }
            
            // Match each missing record against found data
            foreach ($records as $rec) {
                $targetDate = substr($rec['date'], 0, 16);
                if (isset($foundDates[$targetDate])) {
                    $devFound = $foundDates[$targetDate];
                    $rec['foundBadge'] = $devFound['badge'] ?? '';
                    $rec['foundFromDevice'] = $deviceName;
                    $rec['foundTime'] = $devFound['date'] ?? $rec['date'];
                    $rec['foundMachineNo'] = $devFound['deviceNo'] ?? '';
                    $found[] = $rec;
                } else {
                    $notFound[] = $rec;
                }
            }
        } elseif ($pyResult && isset($pyResult['error'])) {
            // Device unreachable — all records for this device are notFound
            foreach ($records as $rec) {
                $notFound[] = $rec;
            }
        } else {
            foreach ($records as $rec) {
                $notFound[] = $rec;
            }
        }
    }
    
    // Save found for sync
    $syncFile = __DIR__ . DIRECTORY_SEPARATOR . 'recovery_sync_data.json';
    file_put_contents($syncFile, json_encode(['source' => 'devices', 'records' => $found]));
    
    return ['found' => $found, 'notFound' => $notFound, 'error' => null];
}

// ============================================================
// SYNC: Push found records into Server 20 Oracle
// (Matches pipeline logic from export_device_data_to_oracle.py)
// ============================================================
function syncToServer20() {
    $syncFile = __DIR__ . DIRECTORY_SEPARATOR . 'recovery_sync_data.json';
    if (!file_exists($syncFile)) {
        return ['error' => 'No sync data found. Search first.', 'synced' => 0];
    }
    
    $syncData = json_decode(file_get_contents($syncFile), true);
    if (!$syncData || empty($syncData['records'])) {
        return ['error' => 'No records to sync.', 'synced' => 0];
    }
    
    $conn = getOracleConnection();
    if (!$conn) return ['error' => 'Cannot connect to Oracle Server 20', 'synced' => 0];
    
    // ⚡ EXACT PIPELINE LOGIC:
    // 1. Badge = device user_id (foundBadge)
    // 2. Name = COALESCE(EMPLOYEES lookup, 'User ' + badge)  
    // 3. Checksum = md5(badge|checktime|machineNumber) — same as Python pipeline
    // 4. Duplicate prevention via CHECKSUM unique constraint
    $insertSql = "INSERT INTO ATTENDANCE_DATA (BADGENUMBER, NAME, CHECKTIME, MACHINENUMBER, MACHINEALIAS, SYNC_TIME, CHECKSUM)
                  VALUES (:badgenum, COALESCE((SELECT NAME FROM EMPLOYEES WHERE BADGENUMBER = :badgelookup), :fallbackname), TO_DATE(:checktime, 'YYYY-MM-DD HH24:MI:SS'), :machinenum, :machinealias, SYSDATE, :checksum)";
    $stmt = oci_parse($conn, $insertSql);
    
    $synced = 0;
    $errors = 0;
    $skipped = 0;
    $duplicates = 0;
    $source = $syncData['source'];
    
    foreach ($syncData['records'] as $idx => $rec) {
        // Get badge from device data (this is the real device user_id)
        $badge = trim($rec['foundBadge'] ?? '');
        if (empty($badge)) {
            $skipped++;
            continue;
        }
        
        // Fallback name if not found in EMPLOYEES table
        $fallbackName = 'User ' . $badge;
        
        // Machine number from device lookup
        $machineNum = trim($rec['foundMachineNo'] ?? '0');
        $machineAlias = trim($rec['deviceName'] ?? $rec['foundFromDevice'] ?? '');
        
        // Get the datetime — use the precise time from device
        if (isset($rec['foundTime']) && !empty($rec['foundTime'])) {
            $checkTime = $rec['foundTime'];
        } else {
            $dt = $rec['date'] ?? '';
            if (strlen($dt) <= 16) $dt .= ':00';
            $checkTime = $dt;
        }
        
        if (empty($checkTime)) {
            $skipped++;
            continue;
        }
        
        $checksum = generateRecordChecksum(
            $badge, 
            $rec['name'], 
            $checkTime, 
            $machineNum, 
            $machineAlias
        );
        
        oci_bind_by_name($stmt, ':badgenum', $badge);
        oci_bind_by_name($stmt, ':badgelookup', $badge);
        oci_bind_by_name($stmt, ':fallbackname', $fallbackName);
        oci_bind_by_name($stmt, ':checktime', $checkTime);
        oci_bind_by_name($stmt, ':machinenum', $machineNum);
        oci_bind_by_name($stmt, ':machinealias', $machineAlias);
        oci_bind_by_name($stmt, ':checksum', $checksum);
        
        if (@oci_execute($stmt, OCI_DEFAULT)) {
            $synced++;
        } else {
            $e = oci_error($stmt);
            // ORA-00001 = duplicate key (checksum already exists) — safe to skip
            if (isset($e['code']) && $e['code'] == 1) {
                $duplicates++;
            } else {
                $errors++;
            }
        }
        
        // Commit every 500 records for performance
        if ($synced % 500 == 0) oci_commit($conn);
    }
    
    oci_commit($conn);
    oci_free_statement($stmt);
    oci_close($conn);
    
    // Clean up sync file after successful sync
    @unlink($syncFile);
    
    return [
        'synced' => $synced, 
        'errors' => $errors, 
        'duplicates' => $duplicates,
        'skipped' => $skipped,
        'total' => count($syncData['records']), 
        'source' => $source, 
        'error' => null
    ];
}

// ============================================================
// EXECUTE
// ============================================================
if ($action === 'search') {
    switch ($source) {
        case 'server20':
            $result = searchServer20($missingRecords);
            break;
        case 'server23':
            $result = searchServer23($missingRecords);
            break;
        case 'devices':
            $result = searchDevices($missingRecords);
            break;
        default:
            echo json_encode(['error' => "Unknown source: $source"]);
            exit(1);
    }
    
    // Build per-device breakdown
    $deviceSummary = [];
    foreach ($result['found'] as $r) {
        $dev = $r['deviceName'] ?? $r['foundFromDevice'] ?? 'Unknown';
        if (!isset($deviceSummary[$dev])) $deviceSummary[$dev] = ['device' => $dev, 'found' => 0, 'notFound' => 0];
        $deviceSummary[$dev]['found']++;
    }
    foreach ($result['notFound'] as $r) {
        $dev = $r['deviceName'] ?? 'Unknown';
        if (!isset($deviceSummary[$dev])) $deviceSummary[$dev] = ['device' => $dev, 'found' => 0, 'notFound' => 0];
        $deviceSummary[$dev]['notFound']++;
    }
    // Sort by found desc
    usort($deviceSummary, function($a, $b) { return $b['found'] - $a['found']; });
    
    $output = [
        'action' => 'search',
        'source' => $source,
        'totalMissing' => count($missingRecords),
        'found' => count($result['found']),
        'notFound' => count($result['notFound']),
        'canSync' => ($source !== 'server20' && count($result['found']) > 0),
        'sampleFound' => array_slice($result['found'], 0, 10),
        'sampleNotFound' => array_slice($result['notFound'], 0, 10),
        'deviceSummary' => array_values($deviceSummary),
        'error' => $result['error'] ?? null
    ];
    
    echo json_encode($output);
    
} elseif ($action === 'preview') {
    // Show exactly what will be inserted, for user review
    $syncFile = __DIR__ . DIRECTORY_SEPARATOR . 'recovery_sync_data.json';
    if (!file_exists($syncFile)) {
        echo json_encode(['error' => 'No sync data found. Search first.']);
        exit(1);
    }
    $syncData = json_decode(file_get_contents($syncFile), true);
    if (!$syncData || empty($syncData['records'])) {
        echo json_encode(['error' => 'No records to preview.']);
        exit(1);
    }
    
    $preview = [];
    foreach ($syncData['records'] as $rec) {
        $badge = $rec['foundBadge'] ?? $rec['userId'] ?? '';
        $name = $rec['name'] ?? '';
        $machineAlias = $rec['deviceName'] ?? '';
        $machineNum = $rec['foundMachineNo'] ?? '0';
        
        if (isset($rec['foundTime'])) {
            $checkTime = $rec['foundTime'];
        } else {
            $dt = $rec['date'];
            if (strlen($dt) <= 16) $dt .= ':00';
            $checkTime = $dt;
        }
        
        $checksum = generateRecordChecksum($badge, $name, $checkTime, $machineNum, $machineAlias);
        
        $preview[] = [
            'badge' => $badge,
            'name' => $name,
            'checkTime' => $checkTime,
            'machineNo' => $machineNum,
            'machineAlias' => $machineAlias,
            'checksum' => substr($checksum, 0, 12) . '...'
        ];
    }
    
    echo json_encode([
        'action' => 'preview',
        'source' => $syncData['source'],
        'totalRecords' => count($preview),
        'records' => $preview,
        'error' => null
    ]);

} elseif ($action === 'sync') {
    $result = syncToServer20();
    echo json_encode(array_merge(['action' => 'sync'], $result));
    
} else {
    echo json_encode(['error' => "Unknown action: $action"]);
    exit(1);
}
