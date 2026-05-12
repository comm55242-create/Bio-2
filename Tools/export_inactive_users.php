<?php
/**
 * export_inactive_users.php
 * 
 * Exports Unique Users whose absolute LAST attendance record (max date) 
 * falls on or BEFORE March 18h, 2026.
 */

require_once __DIR__ . '/../config.php';
ini_set('memory_limit', '1G');

$startDate = '2026-02-21';
$lastPunchLimit = '2026-03-18'; // strictly before March 18 (excludes 18th)

$exportDir = EXPORT_ATT_DIR;
if (!is_dir($exportDir)) {
    mkdir($exportDir, 0777, true);  
}
$filename = "USERS_LAST_RECORD_ON_OR_BEFORE_MARCH_18_" . date('Y-m-d') . ".csv";
$filepath = $exportDir . DIRECTORY_SEPARATOR . $filename;
$fp = fopen($filepath, 'w');

echo "============================================\n";
echo "  USERS WHOSE LAST RECORD IS ON/BEFORE 18 MAR \n";
echo " Scan Starting: $startDate\n";
echo "============================================\n\n";

// --- STEP 1: Connect to Oracle ---
echo "1. Connecting to Oracle... ";
$conn = getOracleConnection();
if (!$conn) die("Failed.\n");
echo "OK.\n";

// --- STEP 2: Fetch Data ---
echo "2. Querying Users... ";
$sql = "
    SELECT 
        BADGENUMBER, 
        NAME,
        TO_CHAR(MAX(CHECKTIME), 'YYYY-MM-DD HH24:MI:SS') as LAST_RECORD,
        MAX(MACHINEALIAS) as TYPICAL_LOCATION
    FROM ATTENDANCE_DATA 
    WHERE CHECKTIME >= TO_DATE(:StartDate, 'YYYY-MM-DD') 
    GROUP BY BADGENUMBER, NAME
    HAVING MAX(CHECKTIME) < TO_DATE(:LastLimit, 'YYYY-MM-DD')
    ORDER BY MAX(CHECKTIME) DESC, NAME ASC
";

$stmt = oci_parse($conn, $sql);
oci_bind_by_name($stmt, ":StartDate", $startDate);
oci_bind_by_name($stmt, ":LastLimit", $lastPunchLimit);

if (!@oci_execute($stmt)) {
    $e = oci_error($stmt);
    die("❌ Error in Query: " . ($e['message'] ?? 'Unknown Error') . "\n");
}
echo "OK.\n";

// --- STEP 3: Write CSV ---
echo "3. Writing to CSV: " . basename($filepath) . "\n";
if ($fp) {
    fputcsv($fp, ['USERID', 'Name', 'Last Record Date', 'Location']);
}

$count = 0;
while ($row = oci_fetch_assoc($stmt)) {
    fputcsv($fp, [
        strtoupper(trim($row['BADGENUMBER'])),
        strtoupper(trim($row['NAME'])),
        $row['LAST_RECORD'],
        strtoupper(trim($row['TYPICAL_LOCATION'] ?: 'Unknown'))
    ]);
    $count++;
}

if ($fp) fclose($fp);
oci_free_statement($stmt);
oci_close($conn);

echo "\n✅ Export Complete!\n";
echo "   Total Users found: " . number_format($count) . "\n";
echo "   File saved: $filepath\n";
?>
