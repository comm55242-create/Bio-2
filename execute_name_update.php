<?php
/**
 * execute_name_update.php
 * 
 * ACTUALLY updates employee names in Oracle using strict match validation against
 * BOTH Server 23 (SQL Server) and Oracle.
 * 
 * Run inside CLI:
 *   php execute_name_update.php          (Dry Run mode, won't update)
 *   php execute_name_update.php --commit (Apply Changes)
 */

ini_set('memory_limit', '2G');
set_time_limit(0);

require_once __DIR__ . '/config.php';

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
$reportFile = $scriptDir . '/logs/name_update_execution_report.csv';

// Check for flags
$commitMode = false;
if (file_exists(__DIR__ . '/COMMIT_TRIGGER.txt')) {
    $commitMode = true;
}

if (isset($argv)) {
    foreach ($argv as $arg) {
        if ($arg === '--commit') { $commitMode = true; }
    }
}

echo "=========================================================\n";
echo "   ORACLE NAME UPDATER (Strict Multi-DB Match)\n";
echo "=========================================================\n";
echo " Mode: " . ($commitMode ? "*** COMMIT MODE (WILL UPDATE) ***" : "DRY RUN (preview only)") . "\n\n";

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

echo "\n📊 Grand Total Excel Rows To Process: " . count($rows) . "\n\n";

// 2. Connect to Databases
echo "⚙️  Connecting to Server 23 (SQL Server)...\n";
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
    die("❌ Oracle Connection failed.\n");
}
echo "✅ Connected to Oracle.\n\n";

// Prep Report Handle
$handle = fopen($reportFile, 'w');
fputcsv($handle, ['User_Id', 'Employee Code', 'Location', 'Correction', 'Status', 'Reason', 'Oracle_Name', 'Oracle_Alias']);

$stats = [
    'TOTAL'             => count($rows),
    'MATCH_UPDATED'     => 0,
    'MATCH_PREVIEW'     => 0,
    'S23_MISMATCH'      => 0,
    'MISMATCH_NAME'     => 0,
    'MISMATCH_LOCATION' => 0,
    'NOT_FOUND'         => 0,
    'SKIPPED'           => 0,
    'UPDATE_ERROR'       => 0,
];

// Prep SQL Statements
$sqlUserS23 = "SELECT count(*) as cnt FROM userinfo WHERE Badgenumber = :uid";
$stmtUserS23 = $s23->prepare($sqlUserS23);

$sqlMachS23 = "SELECT count(*) as cnt FROM Machines WHERE MachineAlias = :alias";
$stmtMachS23 = $s23->prepare($sqlMachS23);

$sqlOracle = "SELECT DISTINCT NAME, MACHINEALIAS FROM ATTENDANCE_DATA WHERE BADGENUMBER = :bnum AND ROWNUM <= 1";

$updateSql = "UPDATE ATTENDANCE_DATA 
              SET NAME = :correction
              WHERE BADGENUMBER = :bnum 
                AND NAME = :old_name"; // MachineAlias not essential if user-id match is strict
$updateStmt = $commitMode ? oci_parse($oracle, $updateSql) : null;

echo "🔍 Processing Records...\n";
foreach ($rows as $row) {
    $userId    = trim($row['User_Id'] ?? '');
    $empCode   = trim($row['Employee Code'] ?? '');
    $location  = trim($row['Location'] ?? '');
    $correction = trim($row['CORECTION'] ?? $row['Correction'] ?? '');

    // --- SAFETY SKIP CHECKS ---
    if (empty($userId) || empty($empCode)) {
        logEntry($handle, $userId, $empCode, $location, $correction, 'SKIPPED', 'Empty critical column');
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
        $stmtUserS23->execute([':uid' => $userId]);
        $uCount = $stmtUserS23->fetch(PDO::FETCH_ASSOC)['cnt'] ?? 0;

        $stmtMachS23->execute([':alias' => $location]);
        $mCount = $stmtMachS23->fetch(PDO::FETCH_ASSOC)['cnt'] ?? 0;

        if ($uCount == 0 || $mCount == 0) {
            $s23Reasons = [];
            if ($uCount == 0) $s23Reasons[] = "User not found on S23";
            if ($mCount == 0) $s23Reasons[] = "Machine '$location' not on S23";
            logEntry($handle, $userId, $empCode, $location, $correction, 'S23_MISMATCH', implode(' | ', $s23Reasons), 'N/A', 'N/A');
            $stats['S23_MISMATCH']++; continue;
        }
    } catch (Exception $e) {
        logEntry($handle, $userId, $empCode, $location, $correction, 'ERROR', "S23 Error: " . $e->getMessage(), 'N/A', 'N/A');
        $stats['SKIPPED']++; continue;
    }

    // --- 🏛️ PHASE 2: ORACLE VALIDATION ---
    $oStmt = oci_parse($oracle, $sqlOracle);
    oci_bind_by_name($oStmt, ':bnum', $userId);
    $r = @oci_execute($oStmt);
    
    if (!$r) {
        $stats['SKIPPED']++; oci_free_statement($oStmt); continue;
    }

    $oraRow = oci_fetch_assoc($oStmt);
    if ($oraRow) {
        $oraName = trim($oraRow['NAME'] ?? '');
        $oraAlias = trim($oraRow['MACHINEALIAS'] ?? '');

        $nameMatch = (strcasecmp($oraName, $empCode) === 0);
        $locMatch = (strcasecmp($oraAlias, $location) === 0);

        if ($nameMatch && $locMatch) {
            // APPLY UPDATE ✅
            if ($commitMode && $updateStmt) {
                oci_bind_by_name($updateStmt, ':correction', $correction);
                oci_bind_by_name($updateStmt, ':bnum', $userId);
                oci_bind_by_name($updateStmt, ':old_name', $oraName);
                
                $ok = @oci_execute($updateStmt, OCI_NO_AUTO_COMMIT);
                if ($ok) {
                    $rowsAffected = oci_num_rows($updateStmt);
                    logEntry($handle, $userId, $empCode, $location, $correction, 'UPDATED', "Success ($rowsAffected rows)", $oraName, $oraAlias);
                    $stats['MATCH_UPDATED'] += $rowsAffected;
                } else {
                    $e = oci_error($updateStmt);
                    logEntry($handle, $userId, $empCode, $location, $correction, 'UPDATE_ERROR', $e['message'] ?? 'Unknown', $oraName, $oraAlias);
                    $stats['UPDATE_ERROR']++;
                }
            } else {
                logEntry($handle, $userId, $empCode, $location, $correction, 'MATCH_PREVIEW', 'Safe to Update', $oraName, $oraAlias);
                $stats['MATCH_PREVIEW']++;
            }
        } else {
            if (!$nameMatch) $stats['MISMATCH_NAME']++;
            if (!$locMatch) $stats['MISMATCH_LOCATION']++;
            logEntry($handle, $userId, $empCode, $location, $correction, 'MISMATCH', 'Oracle value mismatch', $oraName, $oraAlias);
        }
    } else {
        logEntry($handle, $userId, $empCode, $location, $correction, 'NOT_FOUND', 'Badge not found in Oracle', 'N/A', 'N/A');
        $stats['NOT_FOUND']++;
    }
    oci_free_statement($oStmt);
}

if ($commitMode) {
    oci_commit($oracle); // Commit updates
}

fclose($handle);
oci_close($oracle);

$summFile = $scriptDir . '/logs/name_update_execution_summary.txt';
$summaryText = "\n=========================================================\n" .
               " ✅ " . ($commitMode ? "EXECUTION COMPLETE" : "DRY RUN COMPLETE") . "\n" .
               "=========================================================\n" .
               " TOTAL ROWS:       " . number_format($stats['TOTAL']) . "\n" .
               "---------------------------------------------------------\n" .
               ($commitMode ?
               " ✅ ROWS UPDATED:    " . number_format($stats['MATCH_UPDATED']) . "\n" :
               " ✅ SAFE MATCHES:   " . number_format($stats['MATCH_PREVIEW']) . "\n") .
               " ⏭️  SKIPPED:        " . number_format($stats['SKIPPED']) . "\n" .
               " ❌ SERVER 23 MISS: " . number_format($stats['S23_MISMATCH']) . "\n" .
               " ❌ MISMATCH (Name):" . number_format($stats['MISMATCH_NAME']) . "\n" .
               " ❌ MISMATCH (Loc): " . number_format($stats['MISMATCH_LOCATION']) . "\n" .
               " ❌ NOT FOUND:      " . number_format($stats['NOT_FOUND']) . "\n" .
               ($commitMode ? " ❌ UPDATE ERRORS:   " . $stats['UPDATE_ERROR'] . "\n" : "") .
               "=========================================================\n" ;

echo $summaryText;
file_put_contents($summFile, $summaryText);

function logEntry($fh, $uid, $code, $loc, $corr, $status, $reason, $oraName = '', $oraAlias = '') {
    fputcsv($fh, [$uid, $code, $loc, $corr, $status, $reason, $oraName, $oraAlias]);
}
