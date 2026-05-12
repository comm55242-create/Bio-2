<?php
/**
 * Clear Today's Log
 * Allows re-syncing of today's corrected data.
 */
require_once __DIR__ . '/../config.php';

echo "----------------------------------------\n";
echo " CLEARING TODAY'S ORACLE LOGS\n";
echo "----------------------------------------\n";

$conn = getOracleConnection();
if (!$conn) {
    die("❌ Connection Failed.\n");
}

// 1. Count records for today
$sqlCount = "SELECT COUNT(*) AS CNT FROM ATTENDANCE_LOG WHERE ATT_DATE = TRUNC(SYSDATE)";
$stmt = oci_parse($conn, $sqlCount);
oci_execute($stmt);
$row = oci_fetch_assoc($stmt);
$count = $row['CNT'];

echo "Found $count records for TODAY (" . date('Y-m-d') . ").\n";

if ($count > 0) {
    // 2. Delete
    echo "Deleting... ";
    $sqlDelete = "DELETE FROM ATTENDANCE_LOG WHERE ATT_DATE = TRUNC(SYSDATE)";
    $stmtDel = oci_parse($conn, $sqlDelete);
    $res = oci_execute($stmtDel);
    
    if ($res) {
        echo "✅ DONE.\n";
        echo "Committed changes.\n";
    } else {
        $e = oci_error($stmtDel);
        echo "❌ FAILED: " . $e['message'] . "\n";
    }
} else {
    echo "⚠️  No records to delete.\n";
}

oci_close($conn);
echo "----------------------------------------\n";
echo "Now run: php run_pipeline.php\n";
?>
