<?php
/**
 * verify_name_updates.php
 * 
 * DRY RUN script that checks both Server 23 (SQL Server) AND Oracle
 * against Excel changes with strict matching and skip rules.
 */

ini_set('memory_limit', '2G');
set_time_limit(0);

require_once __DIR__ . '/../config.php';

// Server 23 Configuration
define('S23_SERVER', '192.168.0.23\\SQLEXPRESS');
define('S23_DB', 'att2000SQL23');
define('S23_USER', 'sa');
define('S23_PASS', 'sa');

$scriptDir = __DIR__;
$excelFiles = [
    $scriptDir . '/cv_exports/CODE CORRECTION.xlsx',
    $scriptDir . '/cv_exports/Copy of CODE CORRECTION----.xlsx'
];
$reportFile = $scriptDir . '/logs/name_update_validation_report.csv';

echo "=========================================================\n";
echo "   RECOVERED LOGS ORACLE NAME VERIFIER (DRY RUN v2)\n";
echo "=========================================================\n\n";

$rows = [];
$pythonBin = "c:\\Users\\USER\\Workspaces\\htdocs\\bio-2\\.venv\\Scripts\\python.exe"; 
$pythonHelper = $scriptDir . '/tmp_parse_excel_json.py';

// 1. Process all spreadsheets
foreach ($excelFiles as $excelFile) {
    if (!file_exists($excelFile)) {
        echo "⚠️  Warning: File '$excelFile' not found, skipping.\n";
        continue;
    }
    
    echo "📖 Reading: " . basename($excelFile) . "...\n";
    $cmd = "\"$pythonBin\" \"$pythonHelper\" \"$excelFile\" 2>&1";
    $output = shell_exec($cmd);

    $data = json_decode($output, true);
    if (!$data || isset($data['error'])) {
        echo "❌ Error parsing " . basename($excelFile) . ": " . ($data['error'] ?? 'No valid JSON') . "\n";
        continue;
    }

    $fileRows = $data['rows'] ?? [];
    echo "   => Found " . count($fileRows) . " valid rows.\n";
    $rows = array_merge($rows, $fileRows);
}

echo "\n📊 Grand Total Excel Rows To Verify: " . count($rows) . "\n\n";

// 2. Connect to Databases
echo "⚙️  Connecting to Server 23 (SQL Server)....\n";
try {
    $s23Str = "odbc:Driver={ODBC Driver 17 for SQL Server};Server=" . S23_SERVER . ";Database=" . S23_DB . ";UID=" . S23_USER . ";PWD=" . S23_PASS . ";";
    $s23 = new PDO($s23Str);
    $s23->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    echo "✅ Connected to Server 23.\n";
} catch (Exception $e) {
    die("❌ Error: Server 23 connection failed: " . $e->getMessage() . "\n");
}

echo "⚙️  Connecting to Oracle Central DB...\n";
$oracle = getOracleConnection();
if (!$oracle) {
    die("❌ Oracle Connection failed via config.php\n");
}
echo "✅ Connected to Oracle.\n\n";

// Prep Report
$handle = fopen($reportFile, 'w');
fputcsv($handle, ['User_Id', 'Employee Code', 'Location', 'Correction', 'Status', 'Reason', 'Oracle_Name', 'Oracle_Alias']);

$stats = [
    'TOTAL'             => count($rows),
    'VALID_MATCH'       => 0,
    'S23_MISMATCH'      => 0,
    'MISMATCH_NAME'     => 0,
    'MISMATCH_LOCATION' => 0,
    'NOT_FOUND'         => 0,
    'SKIPPED'           => 0,
];

// Prep SQL Queries
$sqlUserS23 = "SELECT count(*) as cnt FROM userinfo WHERE Badgenumber = :uid";
$stmtUserS23 = $s23->prepare($sqlUserS23);

$sqlMachS23 = "SELECT count(*) as cnt FROM Machines WHERE MachineAlias = :alias";
$stmtMachS23 = $s23->prepare($sqlMachS23);

$sqlOracle = "SELECT DISTINCT NAME, MACHINEALIAS 
              FROM ATTENDANCE_DATA 
              WHERE BADGENUMBER = :bnum AND ROWNUM <= 1";

echo "🔍 Validating records...\n";
foreach ($rows as $index => $row) {
    $userId    = trim($row['User_Id'] ?? '');
    $empCode   = trim($row['Employee Code'] ?? '');
    $location  = trim($row['Location'] ?? '');
    $correction = trim($row['CORECTION'] ?? $row['Correction'] ?? '');

    // --- SAFETY SKIP CHECKS ---
    if (empty($userId) || empty($empCode)) {
        logEntry($handle, $userId, $empCode, $location, $correction, 'SKIPPED', 'Empty critical user column');
        $stats['SKIPPED']++; continue;
    }

    if (empty($correction) || strtoupper($correction) === 'NONE' || strtoupper($correction) === 'N/A') {
        logEntry($handle, $userId, $empCode, $location, $correction, 'SKIPPED', 'Correction is empty or N/A');
        $stats['SKIPPED']++; continue;
    }

    if (empty($location) || strtoupper($location) === 'N/A') {
        logEntry($handle, $userId, $empCode, $location, $correction, 'SKIPPED', 'Location is empty or N/A');
        $stats['SKIPPED']++; continue;
    }

    // --- 🌍 PHASE 1: SERVER 23 DOUBLE-CHECK ---
    try {
        // 1. Validate User
        $stmtUserS23->execute([':uid' => $userId]);
        $uCount = $stmtUserS23->fetch(PDO::FETCH_ASSOC)['cnt'] ?? 0;

        // 2. Validate Machine
        $stmtMachS23->execute([':alias' => $location]);
        $mCount = $stmtMachS23->fetch(PDO::FETCH_ASSOC)['cnt'] ?? 0;

        if ($uCount == 0 || $mCount == 0) {
            $s23Reasons = [];
            if ($uCount == 0) $s23Reasons[] = "User not found on S23";
            if ($mCount == 0) $s23Reasons[] = "Machine location '$location' not on S23";
            
            logEntry($handle, $userId, $empCode, $location, $correction, 'S23_MISMATCH', implode(' | ', $s23Reasons), 'N/A', 'N/A');
            $stats['S23_MISMATCH']++;
            continue; // Skip to next row
        }
    } catch (Exception $e) {
        logEntry($handle, $userId, $empCode, $location, $correction, 'ERROR', "S23 Query error: " . $e->getMessage(), 'N/A', 'N/A');
        $stats['SKIPPED']++;
        continue;
    }

    // --- 🏛️ PHASE 2: ORACLE VALIDATION ---
    $oStmt = oci_parse($oracle, $sqlOracle);
    oci_bind_by_name($oStmt, ':bnum', $userId);
    $r = @oci_execute($oStmt);
    
    if (!$r) {
        $e = oci_error($oStmt);
        logEntry($handle, $userId, $empCode, $location, $correction, 'ERROR', 'Oracle Execute Fail: ' . ($e['message'] ?? 'Unknown'), 'N/A', 'N/A');
        $stats['SKIPPED']++;
        oci_free_statement($oStmt);
        continue;
    }
    
    $oraRow = oci_fetch_assoc($oStmt);
    if ($oraRow) {
        $oraName = trim($oraRow['NAME'] ?? '');
        $oraAlias = trim($oraRow['MACHINEALIAS'] ?? '');

        // STRICT MATCH 🥇
        $nameMatch = (strcasecmp($oraName, $empCode) === 0);
        $locMatch = (strcasecmp($oraAlias, $location) === 0);

        if ($nameMatch && $locMatch) {
            logEntry($handle, $userId, $empCode, $location, $correction, 'MATCH', 'Ready to Update', $oraName, $oraAlias);
            $stats['VALID_MATCH']++;
        } else {
            $eReason = [];
            if (!$nameMatch) { $eReason[] = "Name ('$empCode' != '$oraName')"; $stats['MISMATCH_NAME']++; }
            if (!$locMatch) { $eReason[] = "Loc ('$location' != '$oraAlias')"; $stats['MISMATCH_LOCATION']++; }
            logEntry($handle, $userId, $empCode, $location, $correction, 'MISMATCH', implode(' | ', $eReason), $oraName, $oraAlias);
        }
    } else {
        logEntry($handle, $userId, $empCode, $location, $correction, 'NOT_FOUND', 'Badge not found in Oracle', 'N/A', 'N/A');
        $stats['NOT_FOUND']++;
    }
    oci_free_statement($oStmt);
}

fclose($handle);
oci_close($oracle);

$summaryText = "\n=========================================================\n" .
               " ✅ DRY RUN COMPLETE (Server 23 + Oracle checked)\n" .
               "=========================================================\n" .
               " TOTAL ROWS:       " . number_format($stats['TOTAL']) . "\n" .
               "---------------------------------------------------------\n" .
               " ✅ SAFE MATCHES:   " . number_format($stats['VALID_MATCH']) . "\n" .
               " ⏭️  SKIPPED:        " . number_format($stats['SKIPPED']) . "\n" .
               " ❌ SERVER 23 MISS: " . number_format($stats['S23_MISMATCH']) . " (Fail Safe Triggered)\n" .
               " ❌ MISMATCH (Name):" . number_format($stats['MISMATCH_NAME']) . "\n" .
               " ❌ MISMATCH (Loc): " . number_format($stats['MISMATCH_LOCATION']) . "\n" .
               " ❌ NOT FOUND:      " . number_format($stats['NOT_FOUND']) . "\n" .
               "=========================================================\n" .
               " 📤 Report Saved To: " . $reportFile . "\n\n";

echo $summaryText;
file_put_contents($scriptDir . '/logs/name_update_summary.txt', $summaryText);

function logEntry($fh, $uid, $code, $loc, $corr, $status, $reason, $oraName = '', $oraAlias = '') {
    fputcsv($fh, [$uid, $code, $loc, $corr, $status, $reason, $oraName, $oraAlias]);
}
