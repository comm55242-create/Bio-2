<?php
/**
 * validate_and_insert_recovered.php
 *
 * PURPOSE:
 *   Validates recovered attendance data, deduplicates it, cross-references
 *   with Oracle, and optionally inserts it into ATTENDANCE_LOG.
 *
 * SAFETY:
 *   - DRY RUN by default (no inserts)
 *   - Only inserts with --commit flag
 *   - Deduplicates across source files
 *   - Checks existing Oracle checksums to prevent duplicates
 *   - Validates UserIDs against Oracle
 *   - Full audit trail in validation_report.csv and validation_log.txt
 *
 * NOT PART OF THE PIPELINE. Run standalone:
 *   php validate_and_insert_recovered.php              (dry run)
 *   php validate_and_insert_recovered.php --commit     (insert)
 *
 * INPUT:
 *   - recovered_missing_data.csv (from recover_missing_from_old_attendance.php)
 *
 * OUTPUT:
 *   - recovery_validation_report.csv   (detailed per-record status)
 *   - validation_log.txt               (summary log)
 */

ini_set('memory_limit', '2G');
set_time_limit(0);

// =========================================================
//  CONFIGURATION
// =========================================================
$scriptDir = __DIR__;
require_once $scriptDir . DIRECTORY_SEPARATOR . 'config.php';

$inputFile  = $scriptDir . DIRECTORY_SEPARATOR . 'recovered_missing_data.csv';
$reportFile = $scriptDir . DIRECTORY_SEPARATOR . 'recovery_validation_report.csv';
$logFile    = $scriptDir . DIRECTORY_SEPARATOR . 'validation_log.txt';

// Check for flags
$commitMode = false;
$includeUnknown = false;
if (isset($argv)) {
    foreach ($argv as $arg) {
        if ($arg === '--commit') {
            $commitMode = true;
        }
        if ($arg === '--include-unknown') {
            $includeUnknown = true;
        }
    }
}

// =========================================================
//  LOGGING
// =========================================================
$logHandle = fopen($logFile, 'w');
function logMsg($msg) {
    global $logHandle;
    $line = $msg . "\n";
    echo $line;
    fwrite($logHandle, $line);
}

$modeLabel = $commitMode ? '*** COMMIT MODE (WILL INSERT) ***' : 'DRY RUN (no inserts)';
$unknownLabel = $includeUnknown ? 'YES (unknown users will be inserted)' : 'NO (unknown users skipped)';
logMsg("=== Validation Script Started: " . date('Y-m-d H:i:s') . " ===");
logMsg("Mode: $modeLabel");
logMsg("Include Unknown Users: $unknownLabel\n");

// =========================================================
//  1. LOAD RECOVERED DATA
// =========================================================
if (!file_exists($inputFile)) {
    logMsg("ERROR: Input file not found: $inputFile");
    logMsg("Run recover_missing_from_old_attendance.php first.");
    exit(1);
}

logMsg("Loading recovered data from: " . basename($inputFile));
$rawRecords = [];
$fh = fopen($inputFile, 'r');
$headers = fgetcsv($fh, 0, ',', '"', '\\');
while (($row = fgetcsv($fh, 0, ',', '"', '\\')) !== false) {
    if (count($row) < 6) continue;
    $rawRecords[] = [
        'Source'     => $row[0],
        'UserID'     => trim($row[1]),
        'DateTime'   => trim($row[2]),
        'Date'       => trim($row[3]),
        'DeviceName' => trim($row[4]),
        'FullRow'    => trim($row[5]),
    ];
}
fclose($fh);
logMsg("  Loaded " . count($rawRecords) . " raw records.\n");

// =========================================================
//  2. PARSE FullRow TO EXTRACT ORACLE FIELDS
// =========================================================
logMsg("Parsing FullRow to extract Oracle-compatible fields...");

// Helper: normalize any date format to YYYY-MM-DD HH:MM:SS
function normalizeDateTime($dateStr) {
    $dateStr = trim($dateStr);
    // Already in YYYY-MM-DD HH:MI:SS format?
    if (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $dateStr)) {
        return $dateStr;
    }
    // Try m/d/y h:i A format (e.g. 01/21/26 07:06 AM)
    $dt = DateTime::createFromFormat('m/d/y h:i A', $dateStr);
    if ($dt) return $dt->format('Y-m-d H:i:s');
    // Try m/d/y h:i:s A format
    $dt = DateTime::createFromFormat('m/d/y h:i:s A', $dateStr);
    if ($dt) return $dt->format('Y-m-d H:i:s');
    // Try m/d/Y h:i A format (4-digit year)
    $dt = DateTime::createFromFormat('m/d/Y h:i A', $dateStr);
    if ($dt) return $dt->format('Y-m-d H:i:s');
    // Try Y-m-d H:i (no seconds)
    $dt = DateTime::createFromFormat('Y-m-d H:i', $dateStr);
    if ($dt) return $dt->format('Y-m-d H:i:s');
    // Fallback: try PHP's strtotime
    $ts = strtotime($dateStr);
    if ($ts !== false) return date('Y-m-d H:i:s', $ts);
    // Cannot parse
    return null;
}

$parsedRecords = [];
$parseErrors = 0;

foreach ($rawRecords as $rec) {
    $source = $rec['Source'];
    $fullRow = $rec['FullRow'];
    $parts = str_getcsv($fullRow, ',', '"', '\\');

    $oracleRecord = null;

    // Detect source format
    if (strpos($source, 'device_attendance') !== false) {
        // Format: DeviceID, DeviceName, UserID, DateTime, Status, Punch
        if (count($parts) >= 4) {
            $oracleRecord = [
                'USER_ID'     => trim($parts[2]),
                'NAME'        => trim($parts[2]), // Same as UserID for device format
                'CHECK_TIME'  => trim($parts[3]),
                'DEVICE_NO'   => trim($parts[0]),
                'DEVICE_NAME' => trim($parts[1]),
                'Source'      => $source,
            ];
        }
    } elseif (strpos($source, 'ATTENDANCE_RANGE_BADGES') !== false) {
        // Format: SeqNo, DBid, Badge, DateTime, DeviceNo, DeviceName (6 columns)
        // OR:     UserID, Name, DateTime, DeviceNo, DeviceName (5 columns)
        if (count($parts) >= 6) {
            // 6-column format: skip SeqNo at index 0
            $oracleRecord = [
                'USER_ID'     => trim($parts[1]),
                'NAME'        => trim($parts[2]),
                'CHECK_TIME'  => trim($parts[3]),
                'DEVICE_NO'   => trim($parts[4]),
                'DEVICE_NAME' => trim($parts[5]),
                'Source'      => $source,
            ];
        } elseif (count($parts) >= 5) {
            $oracleRecord = [
                'USER_ID'     => trim($parts[0]),
                'NAME'        => trim($parts[1]),
                'CHECK_TIME'  => trim($parts[2]),
                'DEVICE_NO'   => trim($parts[3]),
                'DEVICE_NAME' => trim($parts[4]),
                'Source'      => $source,
            ];
        }
    } else {
        // ATTENDANCE dd-mm-yyyy.csv format: DBid, Badge/Name, DateTime, DeviceNo, DeviceName
        if (count($parts) >= 5) {
            $oracleRecord = [
                'USER_ID'     => trim($parts[0]),
                'NAME'        => trim($parts[1]),
                'CHECK_TIME'  => trim($parts[2]),
                'DEVICE_NO'   => trim($parts[3]),
                'DEVICE_NAME' => trim($parts[4]),
                'Source'      => $source,
            ];
        }
    }

    if ($oracleRecord && $oracleRecord['CHECK_TIME']) {
        // Normalize the date format to YYYY-MM-DD HH:MI:SS
        $normalized = normalizeDateTime($oracleRecord['CHECK_TIME']);
        if ($normalized) {
            $oracleRecord['CHECK_TIME'] = $normalized;
            $parsedRecords[] = $oracleRecord;
        } else {
            $parseErrors++;
        }
    } else {
        $parseErrors++;
    }
}

logMsg("  Parsed " . count($parsedRecords) . " records successfully.");
if ($parseErrors > 0) {
    logMsg("  WARNING: $parseErrors records could not be parsed.");
}
logMsg("");

// =========================================================
//  3. DEDUPLICATE
// =========================================================
logMsg("Deduplicating records...");

$uniqueRecords = [];
$dupCount = 0;

foreach ($parsedRecords as $rec) {
    // Key: USER_ID + CHECK_TIME + DEVICE_NO (same as Oracle checksum components)
    $key = $rec['USER_ID'] . '|' . $rec['CHECK_TIME'] . '|' . $rec['DEVICE_NO'];

    if (!isset($uniqueRecords[$key])) {
        $uniqueRecords[$key] = $rec;
    } else {
        $dupCount++;
    }
}

$uniqueList = array_values($uniqueRecords);
logMsg("  Unique records: " . count($uniqueList));
logMsg("  Duplicates removed: $dupCount");
logMsg("");

// =========================================================
//  4. CONNECT TO ORACLE & CROSS-REFERENCE
// =========================================================
logMsg("Connecting to Oracle...");

$oracle = getOracleConnection();
if (!$oracle) {
    logMsg("ERROR: Could not connect to Oracle. Cannot validate.");
    logMsg("Generating report with validation status 'UNVERIFIED'...");
    // Still generate report but mark as unverified
    $oracleAvailable = false;
} else {
    $oracleAvailable = true;
    logMsg("  Connected to Oracle.");

    // Set session date format
    $sess = oci_parse($oracle, "ALTER SESSION SET NLS_DATE_FORMAT = 'YYYY-MM-DD HH24:MI:SS'");
    oci_execute($sess);
}

// =========================================================
//  4a. LOAD EXISTING ORACLE CHECKSUMS
// =========================================================
$existingChecksums = [];
if ($oracleAvailable) {
    logMsg("Loading existing checksums from Oracle ATTENDANCE_LOG...");
    $sql = "SELECT CHECKSUM FROM " . ORACLE_TABLE;
    $stmt = oci_parse($oracle, $sql);
    @oci_execute($stmt);
    while ($row = oci_fetch_assoc($stmt)) {
        $existingChecksums[$row['CHECKSUM']] = true;
    }
    oci_free_statement($stmt);
    logMsg("  Loaded " . count($existingChecksums) . " existing checksums.");
}

// =========================================================
//  4b. LOAD VALID USERIDs FROM ORACLE
// =========================================================
$validUserIds = [];
$validNames = [];
if ($oracleAvailable) {
    logMsg("Loading valid USER_IDs and NAMEs from Oracle...");
    $sql = "SELECT DISTINCT USER_ID, NAME FROM " . ORACLE_TABLE;
    $stmt = oci_parse($oracle, $sql);
    @oci_execute($stmt);
    while ($row = oci_fetch_assoc($stmt)) {
        $uid = trim($row['USER_ID'] ?? '');
        $name = trim($row['NAME'] ?? '');
        if ($uid) $validUserIds[$uid] = true;
        if ($name) $validNames[$name] = true;
    }
    oci_free_statement($stmt);
    logMsg("  Found " . count($validUserIds) . " unique USER_IDs, " . count($validNames) . " unique NAMEs.");
}
logMsg("");

// =========================================================
//  5. VALIDATE EACH RECORD
// =========================================================
logMsg("Validating records...");

$results = []; // Each entry: record + status
$stats = [
    'VALID'          => 0,
    'DUPLICATE'      => 0,
    'UNKNOWN_USER'   => 0,
    'UNVERIFIED'     => 0,
    'INSERTED'       => 0,
    'INSERT_ERROR'   => 0,
];

// Prepare insert statement if in commit mode
$insertStmt = null;
if ($commitMode && $oracleAvailable) {
    $insertSql = "INSERT INTO " . ORACLE_TABLE . "
                  (USER_ID, NAME, CHECK_TIME, DEVICE_NO, DEVICE_NAME, SYNC_TIME, CHECKSUM, ATT_DATE, ATT_TIME)
                  VALUES
                  (:user_id, :name, TO_DATE(:check_time, 'YYYY-MM-DD HH24:MI:SS'), :device_no, :device_name, SYSDATE, :checksum,
                   TRUNC(TO_DATE(:check_time, 'YYYY-MM-DD HH24:MI:SS')),
                   TO_CHAR(TO_DATE(:check_time, 'YYYY-MM-DD HH24:MI:SS'), 'HH:MI AM'))";
    $insertStmt = oci_parse($oracle, $insertSql);
}

$batchCount = 0;

foreach ($uniqueList as $rec) {
    $userId   = $rec['USER_ID'];
    $name     = $rec['NAME'];
    $checkTime = $rec['CHECK_TIME'];
    $deviceNo = $rec['DEVICE_NO'];
    $deviceName = $rec['DEVICE_NAME'];
    $source   = $rec['Source'];

    // Generate checksum (same formula as oracle_sync.php)
    $checksum = md5($userId . '|' . $checkTime . '|' . $deviceNo);

    $status = 'VALID';
    $reason = '';

    if (!$oracleAvailable) {
        $status = 'UNVERIFIED';
        $reason = 'Oracle not connected';
    }
    // Check 1: Is this a duplicate?
    elseif (isset($existingChecksums[$checksum])) {
        $status = 'DUPLICATE';
        $reason = 'Already in Oracle (checksum match)';
    }
    // Check 2: Is the USER_ID known in Oracle?
    elseif (!isset($validUserIds[$userId]) && !isset($validNames[$userId])) {
        // Try matching by NAME too (in case USER_ID vs NAME differs)
        if (!isset($validUserIds[$name]) && !isset($validNames[$name])) {
            if ($includeUnknown) {
                // Include unknown users — they're legitimate employees not yet in Oracle
                $status = 'VALID';
                $reason = 'New user (not previously in Oracle)';
            } else {
                $status = 'UNKNOWN_USER';
                $reason = "UserID '$userId' and Name '$name' not found in Oracle";
            }
        }
    }

    // Record the validation result
    $entry = [
        'UserID'     => $userId,
        'Name'       => $name,
        'CheckTime'  => $checkTime,
        'DeviceNo'   => $deviceNo,
        'DeviceName' => $deviceName,
        'Checksum'   => $checksum,
        'Source'      => $source,
        'Status'     => $status,
        'Reason'     => $reason,
    ];

    // If VALID and commit mode, insert
    if ($status === 'VALID' && $commitMode && $insertStmt) {
        try {
            oci_bind_by_name($insertStmt, ':user_id', $userId);
            oci_bind_by_name($insertStmt, ':name', $name);
            oci_bind_by_name($insertStmt, ':check_time', $checkTime);
            oci_bind_by_name($insertStmt, ':device_no', $deviceNo);
            oci_bind_by_name($insertStmt, ':device_name', $deviceName);
            oci_bind_by_name($insertStmt, ':checksum', $checksum);

            $result = @oci_execute($insertStmt, OCI_NO_AUTO_COMMIT);

            if ($result) {
                $entry['Status'] = 'INSERTED';
                $stats['INSERTED']++;
                $existingChecksums[$checksum] = true; // prevent dups in same batch
                $batchCount++;

                if ($batchCount >= 5000) {
                    oci_commit($oracle);
                    logMsg("  Committed batch at $batchCount records...");
                    $batchCount = 0;
                }
            } else {
                $e = oci_error($insertStmt);
                if (isset($e['code']) && ($e['code'] == 1 || $e['code'] == '00001')) {
                    // Unique constraint = duplicate
                    $entry['Status'] = 'DUPLICATE';
                    $entry['Reason'] = 'ORA-00001: unique constraint (checksum)';
                    $stats['DUPLICATE']++;
                } else {
                    $entry['Status'] = 'INSERT_ERROR';
                    $entry['Reason'] = 'ORA-' . ($e['code'] ?? '?') . ': ' . ($e['message'] ?? 'unknown');
                    $stats['INSERT_ERROR']++;
                }
            }
        } catch (Exception $ex) {
            $entry['Status'] = 'INSERT_ERROR';
            $entry['Reason'] = 'Exception: ' . $ex->getMessage();
            $stats['INSERT_ERROR']++;
        }
    } else {
        $stats[$status]++;
    }

    $results[] = $entry;
}

// Final commit
if ($commitMode && $oracleAvailable && $batchCount > 0) {
    oci_commit($oracle);
    logMsg("  Final commit ($batchCount remaining records).");
}

// =========================================================
//  6. WRITE VALIDATION REPORT
// =========================================================
logMsg("\nWriting validation report...");

$reportFh = fopen($reportFile, 'w');
fputcsv($reportFh, ['UserID', 'Name', 'CheckTime', 'DeviceNo', 'DeviceName', 'Checksum', 'Source', 'Status', 'Reason'], ',', '"', '\\');
foreach ($results as $entry) {
    fputcsv($reportFh, $entry, ',', '"', '\\');
}
fclose($reportFh);

logMsg("  Saved to: $reportFile");

// =========================================================
//  7. SUMMARY
// =========================================================
logMsg("\n============================================================");
logMsg("  SUMMARY  (" . date('Y-m-d H:i:s') . ")");
logMsg("============================================================\n");
logMsg("  Mode: $modeLabel");
logMsg("  Raw records loaded:     " . count($rawRecords));
logMsg("  Duplicates removed:     $dupCount");
logMsg("  Unique records:         " . count($uniqueList));
logMsg("");
logMsg("  Validation results:");
logMsg("    VALID (ready to insert):   " . $stats['VALID']);
logMsg("    DUPLICATE (already in DB): " . $stats['DUPLICATE']);
logMsg("    UNKNOWN_USER (not in DB):  " . $stats['UNKNOWN_USER']);
logMsg("    UNVERIFIED (no Oracle):    " . $stats['UNVERIFIED']);

if ($commitMode) {
    logMsg("");
    logMsg("  Insert results:");
    logMsg("    Successfully inserted:     " . $stats['INSERTED']);
    logMsg("    Insert errors:             " . $stats['INSERT_ERROR']);
}

logMsg("");

if (!$commitMode && $stats['VALID'] > 0) {
    logMsg("  *** To insert the " . $stats['VALID'] . " valid records, re-run with --commit ***");
    logMsg("  php validate_and_insert_recovered.php --commit");
}

if ($stats['UNKNOWN_USER'] > 0) {
    logMsg("");
    logMsg("  WARNING: " . $stats['UNKNOWN_USER'] . " records have UserIDs not found in Oracle.");
    logMsg("  Review the UNKNOWN_USER entries in: $reportFile");
    logMsg("  These may be new employees or old IDs that need remapping.");
}

// Breakdown by source
$sourceCounts = [];
foreach ($results as $r) {
    $src = $r['Source'];
    $st  = $r['Status'];
    if (!isset($sourceCounts[$src])) $sourceCounts[$src] = [];
    if (!isset($sourceCounts[$src][$st])) $sourceCounts[$src][$st] = 0;
    $sourceCounts[$src][$st]++;
}

logMsg("\n  Breakdown by source file:");
foreach ($sourceCounts as $src => $statuses) {
    $parts = [];
    foreach ($statuses as $st => $cnt) {
        $parts[] = "$st: $cnt";
    }
    logMsg("    $src: " . implode(', ', $parts));
}

logMsg("\n  Report saved to: $reportFile");
logMsg("\n=== Validation Script Finished: " . date('Y-m-d H:i:s') . " ===");

// Cleanup
fclose($logHandle);
if ($oracleAvailable) {
    oci_close($oracle);
}
?>
