<?php
/**
 * apply_resolution_csv.php
 * 
 * Applies the UserID fixes from `userid_resolution.csv`.
 * 
 * Logic:
 * 1. Read CSV. For each user, target ID = RECOMMENDED_ID.
 * 2. Fetch all Oracle records for that Name.
 * 3. Identify records with Wrong ID.
 * 4. If a record with Correct ID exists for the same timestamp -> DELETE Wrong Record.
 * 5. If no record with Correct ID exists -> UPDATE Wrong Record to Correct ID.
 * 
 * Usage:
 *   php apply_resolution_csv.php            (Dry Run)
 *   php apply_resolution_csv.php --commit   (Execute)
 */
require_once __DIR__ . '/config.php';

$csvFile = __DIR__ . '/userid_resolution.csv';
if (!file_exists($csvFile)) die("CSV not found.\n");

$isCommit = in_array('--commit', $argv);

$conn = getOracleConnection();
if (!$conn) die("DB Connection failed\n");

echo "=== Apply UserID Resolution ===\n";
echo "Mode: " . ($isCommit ? "COMMIT (LIVE CHANGES)" : "DRY RUN") . "\n";
echo "Reading $csvFile...\n\n";

$handle = fopen($csvFile, 'r');
$header = fgetcsv($handle);
$colName = array_search('NAME', $header);
$colRec  = array_search('RECOMMENDED_ID', $header);

if ($colName === false || $colRec === false) die("Invalid CSV format.\n");

$stats = ['updates' => 0, 'deletes' => 0, 'skipped' => 0];

while (($row = fgetcsv($handle, 0, ",", "\"", "\\")) !== false) {
    $name = trim($row[$colName]);
    $targetId = trim($row[$colRec]);
    
    if (!$name || !$targetId) continue;

    // Fetch records for this Name
    $sql = "SELECT ID, USER_ID, TO_CHAR(CHECK_TIME, 'YYYY-MM-DD HH24:MI:SS') as CTIME 
            FROM ATTENDANCE_LOG WHERE NAME = :name";
    $stmt = oci_parse($conn, $sql);
    oci_bind_by_name($stmt, ':name', $name);
    oci_execute($stmt);
    
    $records     = [];
    $goodMap     = []; // CTIME => true for records that already have correct ID

    while ($r = oci_fetch_assoc($stmt)) {
        $records[] = $r;
        if ($r['USER_ID'] === $targetId) {
            $goodMap[$r['CTIME']] = true;
        }
    }

    $toUpdate = [];
    $toDelete = [];

    foreach ($records as $r) {
        if ($r['USER_ID'] === $targetId) continue; // Already correct

        // It's wrong. Do we have a good one?
        if (isset($goodMap[$r['CTIME']])) {
            $toDelete[] = $r['ID'];
        } else {
            $toUpdate[] = $r['ID'];
            $goodMap[$r['CTIME']] = true; // Mark as covered so duplicates get deleted
        }
    }

    if (!empty($toUpdate) || !empty($toDelete)) {
        echo "User: $name -> Fix ID to '$targetId'\n";
        if ($toUpdate) echo " - Plan UPDATE: " . count($toUpdate) . " records\n";
        if ($toDelete) echo " - Plan DELETE: " . count($toDelete) . " duplicates\n";
        
        $stats['updates'] += count($toUpdate);
        $stats['deletes'] += count($toDelete);

        if ($isCommit) {
            // Execute
            foreach ($toDelete as $id) {
                $s = oci_parse($conn, "DELETE FROM ATTENDANCE_LOG WHERE ID = :id");
                oci_bind_by_name($s, ':id', $id);
                oci_execute($s, OCI_NO_AUTO_COMMIT);
            }
            foreach ($toUpdate as $id) {
                $s = oci_parse($conn, "UPDATE ATTENDANCE_LOG SET USER_ID = :tid WHERE ID = :id");
                oci_bind_by_name($s, ':tid', $targetId);
                oci_bind_by_name($s, ':id', $id);
                oci_execute($s, OCI_NO_AUTO_COMMIT);
            }
        }
    }
}
fclose($handle);

if ($isCommit) {
    oci_commit($conn);
    echo "\nCOMMIT COMPLETE.\n";
} else {
    echo "\nDRY RUN COMPLETE.\n";
}
echo "Total Updates: {$stats['updates']}\n";
echo "Total Deletes: {$stats['deletes']}\n";
?>
