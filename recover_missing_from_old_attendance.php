<?php
/**
 * recover_missing_from_old_attendance.php
 *
 * PURPOSE:
 *   Scans through old/existing attendance CSV files to find data for users
 *   who are listed as "missing" in missing_users_report.csv.
 *   
 *   The pipeline's daily exports may have captured the data before the devices
 *   purged it. This script searches those old files to recover it.
 *
 * NOT PART OF THE PIPELINE. Run standalone:
 *   php recover_missing_from_old_attendance.php
 *
 * INPUT:
 *   - missing_users_report.csv (UserID, Date, Device Name)
 *   - ALL.csv (or all.csv - the master combined attendance file)
 *   - Any ATTENDANCE_RANGE_BADGES_*.csv files in the same directory
 *   - Any device_attendance_*.csv files in exports/
 *
 * OUTPUT:
 *   - recovered_missing_data.csv  (All found records)
 *   - recovery_log.txt            (Detailed log)
 */

// =========================================================
//  CONFIGURATION
// =========================================================
$scriptDir = __DIR__;

// Input files
$missingReportFile = $scriptDir . DIRECTORY_SEPARATOR . 'missing_users_report.csv';

// Files to scan (searched in order, all found files are scanned)
$scanPatterns = [
    $scriptDir . DIRECTORY_SEPARATOR . 'ALL.csv',
    $scriptDir . DIRECTORY_SEPARATOR . 'all.csv',
    $scriptDir . DIRECTORY_SEPARATOR . 'ATTENDANCE_RANGE_BADGES_*.csv',
    $scriptDir . DIRECTORY_SEPARATOR . 'compare' . DIRECTORY_SEPARATOR . '*.csv',
    $scriptDir . DIRECTORY_SEPARATOR . 'exports' . DIRECTORY_SEPARATOR . 'device_attendance_*.csv',
    'C:\Users\Administrator\Desktop\Attendance\ATTENDANCE*.csv',
    'C:\Users\Administrator\Desktop\Attendance\attendance*.csv',
];

// Output files
$outputFile = $scriptDir . DIRECTORY_SEPARATOR . 'recovered_missing_data.csv';
$logFile    = $scriptDir . DIRECTORY_SEPARATOR . 'recovery_log.txt';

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

logMsg("=== Recovery Script Started: " . date('Y-m-d H:i:s') . " ===\n");

// =========================================================
//  1. LOAD MISSING TARGETS
// =========================================================
if (!file_exists($missingReportFile)) {
    logMsg("ERROR: Missing report not found: $missingReportFile");
    exit(1);
}

// Build lookup: targets[UserID][Date] = DeviceName
$targets = [];
$totalEntries = 0;
$deviceSummary = [];

$fh = fopen($missingReportFile, 'r');
$headers = fgetcsv($fh, 0, ',', '"', '\\');
while (($row = fgetcsv($fh, 0, ',', '"', '\\')) !== false) {
    if (count($row) < 4) continue;

    // Headers: Name, Missing Count, Date, Device Name, Status
    $userId     = trim($row[0]);
    $date       = trim($row[2]);
    $deviceName = trim($row[3]);

    if ($userId && $date) {
        if (!isset($targets[$userId])) {
            $targets[$userId] = [];
        }
        $targets[$userId][$date] = $deviceName;
        $totalEntries++;

        if (!isset($deviceSummary[$deviceName])) {
            $deviceSummary[$deviceName] = 0;
        }
        $deviceSummary[$deviceName]++;
    }
}
fclose($fh);

$uniqueUsers = count($targets);
logMsg("Loaded $totalEntries missing entries for $uniqueUsers unique users.");
logMsg("Breakdown by device:");
foreach ($deviceSummary as $dev => $count) {
    logMsg("   $dev: $count missing entries");
}
logMsg("");

// =========================================================
//  2. RESOLVE FILES TO SCAN
// =========================================================
$filesToScan = [];
foreach ($scanPatterns as $pattern) {
    $matches = glob($pattern);
    if ($matches) {
        foreach ($matches as $m) {
            if (is_file($m) && !in_array($m, $filesToScan)) {
                $filesToScan[] = $m;
            }
        }
    }
}

logMsg("Files to scan: " . count($filesToScan));
foreach ($filesToScan as $f) {
    logMsg("   " . basename($f) . " (" . number_format(filesize($f)) . " bytes)");
}
logMsg("");

if (empty($filesToScan)) {
    logMsg("ERROR: No attendance files found to scan.");
    exit(1);
}

// =========================================================
//  3. SCAN EACH FILE
// =========================================================
$foundRecords = [];
$filesScanned = 0;

foreach ($filesToScan as $file) {
    $basename = basename($file);
    logMsg("[SCAN] $basename ...");
    $filesScanned++;

    $fh = fopen($file, 'r');
    if (!$fh) {
        logMsg("   ERROR: Could not open file.");
        continue;
    }

    // Read header to detect format
    $header = fgetcsv($fh, 0, ',', '"', '\\');
    if (!$header) {
        logMsg("   ERROR: Empty file or no header.");
        fclose($fh);
        continue;
    }

    // Normalize headers (trim quotes, whitespace)
    $header = array_map(function($h) {
        return trim(str_replace('"', '', $h));
    }, $header);

    // Detect format and map columns
    $userIdCol   = null;
    $nameCol     = null;
    $dateTimeCol = null;
    $deviceCol   = null;
    $format      = 'unknown';

    // Build a header map for easy lookup
    $headerMap = [];
    foreach ($header as $i => $h) {
        $headerMap[strtolower($h)] = $i;
    }

    // Format 1: ALL.csv / ATTENDANCE_RANGE_BADGES = "USER ID", Name, Date/Time, "Device No.", "Device Name"
    //   -> Match on col 1 (Name = badge number) AND col 0 (USER ID)
    // Format 2: device_attendance_*.csv = DeviceID, DeviceName, UserID, Timestamp, Status, Punch
    //   -> Match on UserID column directly
    // Format 3: ATTENDANCE dd-mm-yyyy.csv (similar to ALL.csv)

    // Check for device_attendance format FIRST (has both "deviceid" and "userid" as single words)
    if (isset($headerMap['deviceid']) && isset($headerMap['userid']) && isset($headerMap['timestamp'])) {
        $format = 'device';
        $userIdCol   = $headerMap['userid'];
        $dateTimeCol = $headerMap['timestamp'];
        $deviceCol   = $headerMap['devicename'] ?? null;
        $matchCol    = $userIdCol;
    }
    // Check for oracle/ALL.csv format (has "user id" with space, or "userid" without "deviceid")
    elseif (isset($headerMap['user id'])) {
        $format = 'oracle';
        $userIdCol   = $headerMap['user id'];
        $dateTimeCol = $headerMap['date/time'] ?? $headerMap['datetime'] ?? null;
        $deviceCol   = $headerMap['device name'] ?? $headerMap['devicename'] ?? null;
        // In oracle format: col 0 = USER ID (oracle number), col 1 = Name (badge/employee ID)
        // The missing report "Name" column matches the badge in col 1
        $matchCol = $headerMap['name'] ?? $userIdCol;
    }
    // Fallback: try to find any userid + timestamp columns
    else {
        foreach ($headerMap as $hLower => $i) {
            if ($hLower === 'userid' || $hLower === 'user_id') { $userIdCol = $i; }
            if ($hLower === 'name' && $userIdCol === null) { $nameCol = $i; }
            if (in_array($hLower, ['date/time', 'datetime', 'timestamp', 'date'])) { $dateTimeCol = $i; }
            if (in_array($hLower, ['device name', 'devicename'])) { $deviceCol = $i; }
        }
        $matchCol = $userIdCol ?? $nameCol;
        $format = $matchCol !== null ? 'generic' : 'unknown';
    }

    if ($dateTimeCol === null || $matchCol === null) {
        logMsg("   SKIP: Could not detect required columns. Headers: " . implode(', ', $header));
        fclose($fh);
        continue;
    }

    logMsg("   Format: $format | Match col: $matchCol | DateTime col: $dateTimeCol | Device col: " . ($deviceCol ?? 'N/A'));

    $lineCount = 0;
    $matchCount = 0;

    while (($row = fgetcsv($fh, 0, ',', '"', '\\')) !== false) {
        $lineCount++;

        if (count($row) <= max($matchCol, $dateTimeCol)) continue;

        $fileUserId = trim($row[$matchCol]);
        $fileDateTime = trim($row[$dateTimeCol]);

        // Skip if user not in our targets
        if (!isset($targets[$fileUserId])) {
            // For oracle format, also try matching against USER ID column (col 0)
            if ($format === 'oracle' && $matchCol != $userIdCol && isset($row[$userIdCol]) && isset($targets[trim($row[$userIdCol])])) {
                $fileUserId = trim($row[$userIdCol]);
            } else {
                continue;
            }
        }

        // Parse date from the datetime string
        // Formats seen: "01/21/26 08:48", "2026-01-21 08:48:00", "2026-01-21"
        $fileDate = parseDate($fileDateTime);

        if (!$fileDate) continue;

        // Check if this date is one we're looking for
        if (isset($targets[$fileUserId][$fileDate])) {
            $deviceName = ($deviceCol !== null && isset($row[$deviceCol])) ? trim($row[$deviceCol]) : 'N/A';

            $foundRecords[] = [
                'Source'     => $basename,
                'UserID'     => $fileUserId,
                'DateTime'   => $fileDateTime,
                'Date'       => $fileDate,
                'DeviceName' => $deviceName,
                'FullRow'    => implode(',', $row),
            ];
            $matchCount++;
        }
    }

    fclose($fh);
    logMsg("   Scanned $lineCount rows. Found $matchCount matching records.");
}

logMsg("");

// =========================================================
//  4. SAVE RESULTS
// =========================================================
logMsg("============================================================");
logMsg("  RESULTS  (" . date('Y-m-d H:i:s') . ")");
logMsg("============================================================\n");
logMsg("  Files scanned:    $filesScanned");
logMsg("  Total missing:    $totalEntries");

if (!empty($foundRecords)) {
    $outFh = fopen($outputFile, 'w');
    fputcsv($outFh, ['Source', 'UserID', 'DateTime', 'Date', 'DeviceName', 'FullRow'], ',', '"', '\\');
    foreach ($foundRecords as $rec) {
        fputcsv($outFh, $rec, ',', '"', '\\');
    }
    fclose($outFh);

    // Summary by source file
    $sourceCounts = [];
    $userCounts   = [];
    foreach ($foundRecords as $r) {
        if (!isset($sourceCounts[$r['Source']])) $sourceCounts[$r['Source']] = 0;
        $sourceCounts[$r['Source']]++;
        $userCounts[$r['UserID']] = true;
    }

    logMsg("  Records recovered: " . count($foundRecords));
    logMsg("  Unique users found: " . count($userCounts));
    logMsg("\n  Breakdown by source:");
    foreach ($sourceCounts as $src => $cnt) {
        logMsg("    $src: $cnt records");
    }

    logMsg("\n  Saved to: $outputFile");
} else {
    logMsg("  Records recovered: 0");
    logMsg("  CONCLUSION: The missing data was NOT found in any old attendance file.");
    logMsg("  This confirms the data was never captured by the pipeline.");
}

logMsg("\n=== Recovery Script Finished: " . date('Y-m-d H:i:s') . " ===");
fclose($logHandle);


// =========================================================
//  HELPER: Parse various date formats to YYYY-MM-DD
// =========================================================
function parseDate($dateStr) {
    $dateStr = trim($dateStr, '" ');

    // Format: "01/21/26 08:48" (MM/DD/YY HH:MM)
    if (preg_match('/^(\d{2})\/(\d{2})\/(\d{2})\s/', $dateStr, $m)) {
        $year = (int)$m[3];
        $year = $year < 50 ? 2000 + $year : 1900 + $year;
        return sprintf('%04d-%02d-%02d', $year, (int)$m[1], (int)$m[2]);
    }

    // Format: "2026-01-21 08:48:00" or "2026-01-21"
    if (preg_match('/^(\d{4}-\d{2}-\d{2})/', $dateStr, $m)) {
        return $m[1];
    }

    // Format: "21/01/2026" (DD/MM/YYYY)
    if (preg_match('/^(\d{2})\/(\d{2})\/(\d{4})/', $dateStr, $m)) {
        return sprintf('%s-%s-%s', $m[3], $m[2], $m[1]);
    }

    return null;
}
