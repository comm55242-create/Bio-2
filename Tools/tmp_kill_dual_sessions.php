<?php
/**
 * Kill Sessions 8 and 130 to release parallel write locks
 */
require_once __DIR__ . '/../config.php';
$oracle = getOracleConnection();

// Sessions to kill
$sessions = [
    ['sid' => 8, 'serial' => 2745, 'desc' => 'DEV-SERVER (Background Sync)'],
    ['sid' => 130, 'serial' => 7375, 'desc' => 'DESKTOP (User workstation)']
];

echo "Killing Parallel Sessions...\n";

foreach ($sessions as $s) {
    $sid = $s['sid'];
    $serial = $s['serial'];
    $desc = $s['desc'];
    
    echo "Running kill for $desc (SID=$sid, Serial=$serial)...\n";
    $sql = "ALTER SYSTEM KILL SESSION '$sid,$serial'";
    $stmt = oci_parse($oracle, $sql);
    
    if (@oci_execute($stmt)) {
         echo "✅ SUCCESS: Session $sid killed.\n";
    } else {
         $e = oci_error($stmt);
         echo "❌ FAILED: " . ($e['message'] ?? 'Unknown Error') . "\n";
    }
    oci_free_statement($stmt);
}

oci_close($oracle);
?>
