<?php
/**
 * Verification Script: FULL Data Integrity Check
 * 
 * 1. Loads ALL Oracle records into memory (HASH Map).
 * 2. Streams the CSV and checks EVERY row.
 * 3. Reports detailed stats.
 * 
 * Optimized for ~350k records.
 */

require_once __DIR__ . '/config.php';
ini_set('memory_limit', '2G'); // Need RAM for 350k array

function verifyIntegrity($csvFile = null) {
    $results = [
        'success' => false,
        'isLocked' => false,
        'totalCsv' => 0,
        'foundCount' => 0,
        'missing' => 0,
        'errors' => [],
        'reportPath' => null
    ];

    // --- 1. Find CSV ---
    $searchDirs = [
        EXPORT_DIR,
        'C:\Users\Administrator\Desktop\Attendance',
        EXPORT_ATT_DIR
    ];

    $latestFile = null;

    if ($csvFile) {
        if (file_exists($csvFile)) {
            $latestFile = $csvFile;
        } else {
            foreach ($searchDirs as $dir) {
                $tryPath = $dir . DIRECTORY_SEPARATOR . basename($csvFile);
                if (file_exists($tryPath)) {
                    $latestFile = $tryPath;
                    break;
                }
            }
        }
    } else {
        // AUTO-DETECT LATEST
        $latestTime = 0;
        foreach ($searchDirs as $dir) {
            if (!is_dir($dir)) continue;
            $files = glob($dir . DIRECTORY_SEPARATOR . '*.csv');
            foreach ($files as $file) {
                $mtime = filemtime($file);
                if ($mtime > $latestTime) {
                    $latestTime = $mtime;
                    $latestFile = $file;
                }
            }
        }
    }

    if (!$latestFile) {
        throw new Exception("No CSV files found to check.");
    }

    // Connect to Oracle
    $conn = getOracleConnection();
    if (!$conn) throw new Exception("Oracle connection failed.");

    // Check Index Status
    $idxCheck = oci_parse($conn, "SELECT count(*) FROM user_indexes WHERE index_name = 'UQ_ATTENDANCE_CHECKSUM'");
    oci_execute($idxCheck);
    $results['isLocked'] = oci_fetch_array($idxCheck)[0] > 0;

    // Load Oracle Data
    if (preg_match('/(\d{4}-\d{2}-\d{2})\s+-\s+(\d{4}-\d{2}-\d{2})/', basename($latestFile), $m)) {
        $qStart = $m[1];
        $qEnd = $m[2];
    } else {
        $qStart = date('Y-m-d', strtotime('-30 days'));
        $qEnd = date('Y-m-d');
    }

    $sql = "SELECT BADGENUMBER, TO_CHAR(CHECKTIME, 'YYYY-MM-DD HH24:MI:SS') as CTIME
            FROM " . ORACLE_TABLE . "
            WHERE CHECKTIME >= TO_DATE(:qStart, 'YYYY-MM-DD')
              AND CHECKTIME < TO_DATE(:qEnd, 'YYYY-MM-DD') + 1";

    $stmt = oci_parse($conn, $sql);
    oci_bind_by_name($stmt, ":qStart", $qStart);
    oci_bind_by_name($stmt, ":qEnd", $qEnd);
    oci_execute($stmt);

    $dbMap = [];
    while ($row = oci_fetch_assoc($stmt)) {
        $key = trim($row['BADGENUMBER']) . '|' . date('Y-m-d H:i:s', strtotime($row['CTIME']));
        if (!isset($dbMap[$key])) $dbMap[$key] = 0;
        $dbMap[$key]++;
    }
    oci_free_statement($stmt);

    // Stream CSV
    $handle = fopen($latestFile, "r");
    if (!$handle) throw new Exception("Error opening CSV.");
    
    $header = fgetcsv($handle); // Skip header
    $missingRecords = [];

    while (($data = fgetcsv($handle)) !== false) {
        if (count($data) < 5) continue;
        $results['totalCsv']++;
        
        $userId = trim($data[0]);
        $csvTime = date('Y-m-d H:i:s', strtotime(trim($data[2])));
        $key = $userId . '|' . $csvTime;
        
        if (isset($dbMap[$key]) && $dbMap[$key] > 0) {
            $dbMap[$key]--;
            $results['foundCount']++;
        } else {
            $results['missing']++;
            if (count($results['errors']) < 10) {
                $results['errors'][] = "Missing: [$userId] @ $csvTime (" . trim($data[4]) . ")";
            }
            $missingRecords[] = $data;
        }
    }
    fclose($handle);

    if ($results['missing'] > 0) {
        $reportPath = EXPORT_DIR . DIRECTORY_SEPARATOR . 'INTEGRITY_MISMATCH_REPORT.csv';
        $rfp = fopen($reportPath, 'w');
        if ($rfp) {
            fputcsv($rfp, ['USER ID', 'NAME', 'Date/Time', 'Device No.', 'Device Name']);
            foreach ($missingRecords as $mrow) fputcsv($rfp, $mrow);
            fclose($rfp);
            $results['reportPath'] = $reportPath;
        }
    }

    $results['success'] = ($results['missing'] === 0);
    oci_close($conn);
    return $results;
}

// Run logic
if (basename(__FILE__) === basename($_SERVER['PHP_SELF'] ?? $_SERVER['SCRIPT_FILENAME'] ?? '')) {
    if (php_sapi_name() !== 'cli') header('Content-Type: application/json');
    
    try {
        $res = verifyIntegrity($_GET['file'] ?? (isset($argv[1]) ? $argv[1] : null));
        
        if (php_sapi_name() === 'cli') {
            echo "============================================\n";
            echo " FINAL REPORT\n";
            echo "============================================\n";
            echo " Status:          " . ($res['success'] ? "🏆 PERFECT" : "⚠️  MISMATCH") . "\n";
            echo " Database Lock:   " . ($res['isLocked'] ? "PROTECTED" : "UNPROTECTED") . "\n";
            echo " Total CSV:       " . number_format($res['totalCsv']) . "\n";
            echo " Verified:        " . number_format($res['foundCount']) . "\n";
            echo " MISSING:         " . number_format($res['missing']) . "\n";
            if ($res['reportPath']) echo " Report:          " . $res['reportPath'] . "\n";
            echo "============================================\n";
        } else {
            echo json_encode($res, JSON_PRETTY_PRINT);
        }
    } catch (Exception $e) {
        if (php_sapi_name() === 'cli') echo "ERROR: " . $e->getMessage() . "\n";
        else echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    }
}
?>
