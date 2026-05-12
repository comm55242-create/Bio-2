<?php
/**
 * Add Performance Index to Oracle ATTENDANCE_LOG
 * 
 * Creates index on CHECKSUM column for fast duplicate detection
 */

require_once __DIR__ . '/../../config.php';

echo "=== Adding Oracle Performance Index ===\n";
echo "Date: " . date('Y-m-d H:i:s') . "\n\n";

$oracle = getOracleConnection();
if (!$oracle) {
    die("Failed to connect to Oracle\n");
}
echo "Connected to Oracle\n\n";

// Check if index already exists
$sql = "SELECT index_name FROM user_indexes WHERE table_name = 'ATTENDANCE_LOG' AND index_name = 'IDX_ATTENDANCE_CHECKSUM'";
$stmt = oci_parse($oracle, $sql);
oci_execute($stmt);
$existing = oci_fetch_assoc($stmt);

if ($existing) {
    echo "Index IDX_ATTENDANCE_CHECKSUM already exists.\n";
} else {
    echo "Creating index IDX_ATTENDANCE_CHECKSUM...\n";
    $sql = "CREATE INDEX IDX_ATTENDANCE_CHECKSUM ON ATTENDANCE_LOG(CHECKSUM)";
    $stmt = oci_parse($oracle, $sql);
    
    if (oci_execute($stmt)) {
        echo "✓ Index created successfully!\n";
    } else {
        $e = oci_error($stmt);
        echo "✗ Failed to create index: " . $e['message'] . "\n";
    }
}

// Also add index on CHECK_TIME for date range queries
echo "\nChecking CHECK_TIME index...\n";
$sql = "SELECT index_name FROM user_indexes WHERE table_name = 'ATTENDANCE_LOG' AND index_name = 'IDX_ATTENDANCE_CHECKTIME'";
$stmt = oci_parse($oracle, $sql);
oci_execute($stmt);
$existing = oci_fetch_assoc($stmt);

if ($existing) {
    echo "Index IDX_ATTENDANCE_CHECKTIME already exists.\n";
} else {
    echo "Creating index IDX_ATTENDANCE_CHECKTIME...\n";
    $sql = "CREATE INDEX IDX_ATTENDANCE_CHECKTIME ON ATTENDANCE_LOG(CHECK_TIME)";
    $stmt = oci_parse($oracle, $sql);
    
    if (oci_execute($stmt)) {
        echo "✓ Index created successfully!\n";
    } else {
        $e = oci_error($stmt);
        echo "✗ Failed to create index: " . $e['message'] . "\n";
    }
}

// Show current record count
echo "\nCurrent record count: ";
$sql = "SELECT COUNT(*) as CNT FROM ATTENDANCE_LOG";
$stmt = oci_parse($oracle, $sql);
oci_execute($stmt);
$row = oci_fetch_assoc($stmt);
echo number_format($row['CNT']) . " records\n";

oci_close($oracle);
echo "\nDone.\n";
?>
