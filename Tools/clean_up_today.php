<?php
require_once __DIR__ . '/../config.php';

echo "=========== ORACLE DATA CLEANUP (BY SYNC TIME) ===========\n";

$conn = getOracleConnection();
if (!$conn) {
    die("❌ Connection Failed. Check config.php\n");
}

echo "Checking records with SYNC_TIME = TODAY...\n";

// 1. Count Records based on SYNC_TIME (When they were inserted)
$sqlCount = "SELECT COUNT(*) AS C FROM ATTENDANCE_LOG WHERE TRUNC(SYNC_TIME) = TRUNC(SYSDATE)";
$stmt = oci_parse($conn, $sqlCount);
oci_execute($stmt);
$row = oci_fetch_assoc($stmt);
$count = $row['C'];

echo "Found $count records SYNCED TODAY.\n";

if ($count > 0) {
    // 2. Delete based on SYNC_TIME
    echo "Deleting... ";
    $sqlDelete = "DELETE FROM ATTENDANCE_LOG WHERE TRUNC(SYNC_TIME) = TRUNC(SYSDATE)";
    $stmtDel = oci_parse($conn, $sqlDelete);
    $res = @oci_execute($stmtDel); 
    
    if ($res) {
        $rowsDeleted = oci_num_rows($stmtDel);
        echo "✅ DELETED $rowsDeleted records.\n";
        oci_commit($conn);
    } else {
        $e = oci_error($stmtDel);
        echo "❌ DELETE FAILED: " . $e['message'] . "\n";
    }
} else {
    echo "⚠️  No records to delete.\n";
}

oci_close($conn);
echo "==========================================================\n";
?>
