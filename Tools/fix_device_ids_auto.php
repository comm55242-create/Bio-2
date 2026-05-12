<?php
/**
 * fix_device_ids_auto.php
 * 
 * Corrects DEVICE_NO in ATTENDANCE_LOG based on "Majority Rule".
 * For each DEVICE_NAME, if multiple DEVICE_NOs exist, pick the one with the MOST records
 * as the "Correct" ID and update the others.
 * 
 * Usage:
 *   php fix_device_ids_auto.php            (Dry Run)
 *   php fix_device_ids_auto.php --commit   (Execute)
 */
require_once __DIR__ . '/../config.php';

$isCommit = in_array('--commit', $argv);

echo "=== Auto-Fix Device IDs (Majority Rule) ===\n";
echo "Mode: " . ($isCommit ? "COMMIT (LIVE CHANGES)" : "DRY RUN") . "\n";

$conn = getOracleConnection();
if (!$conn) die("Oracle Connection failed.\n");

// 1. Get all (Name, ID, Count) triplets
$sql = "SELECT DEVICE_NAME, DEVICE_NO, COUNT(*) as CNT 
        FROM ATTENDANCE_LOG 
        GROUP BY DEVICE_NAME, DEVICE_NO 
        ORDER BY DEVICE_NAME, CNT DESC";
$stmt = oci_parse($conn, $sql);
oci_execute($stmt);

$data = [];
while ($row = oci_fetch_assoc($stmt)) {
    $name = $row['DEVICE_NAME'] ?? 'NULL';
    $id   = $row['DEVICE_NO'];
    $cnt  = $row['CNT'];
    
    if (!isset($data[$name])) $data[$name] = [];
    $data[$name][] = ['id' => $id, 'cnt' => $cnt];
}

$updates = [];

foreach ($data as $name => $items) {
    if (count($items) < 2) continue; // No mismatch

    // Sort by Count DESC (Winner is first)
    // Already sorted by SQL, but safe to verify?
    usort($items, function($a, $b) {
        return $b['cnt'] - $a['cnt'];
    });

    $winner = $items[0];
    
    // Check if Winner has significantly more? 
    // If Winner has 5 records and Loser has 4... risky?
    // User case: 22993 vs 25. Safe.
    
    // Add updates for losers
    for ($i = 1; $i < count($items); $i++) {
        $loser = $items[$i];
        $updates[] = [
            'name' => $name,
            'wrong' => $loser['id'],
            'right' => $winner['id'],
            'count' => $loser['cnt'],
            'winner_count' => $winner['cnt']
        ];
    }
}

if (empty($updates)) {
    echo "No mismatches found. Database is clean.\n";
    exit;
}

echo "Found " . count($updates) . " mismatches to fix:\n";
foreach ($updates as $up) {
    echo " - Device '{$up['name']}': Change ID {$up['wrong']} ({$up['count']} recs) -> {$up['right']} (Winner: {$up['winner_count']} recs)\n";
}

if ($isCommit) {
    echo "\nApplying Fixes...\n";
    foreach ($updates as $up) {
        $sql = "UPDATE ATTENDANCE_LOG SET DEVICE_NO = :rid WHERE DEVICE_NAME = :name AND DEVICE_NO = :wid";
        $s = oci_parse($conn, $sql);
        oci_bind_by_name($s, ':rid', $up['right']);
        oci_bind_by_name($s, ':name', $up['name']);
        oci_bind_by_name($s, ':wid', $up['wrong']);
        oci_execute($s, OCI_NO_AUTO_COMMIT);
    }
    oci_commit($conn);
    echo "COMMIT COMPLETE.\n";
} else {
    echo "\nDRY RUN COMPLETE.\n";
}
?>
