<?php
/**
 * Simple Oracle Insert Test
 */
error_reporting(E_ALL);
ini_set('display_errors', 1);

require_once __DIR__ . '/../config.php';

echo "=== Oracle Insert Test ===\n\n";

// Test connection
echo "1. Connecting to Oracle...\n";
$conn = getOracleConnection();
if (!$conn) {
    die("   FAILED: Cannot connect to Oracle\n");
}
echo "   SUCCESS: Connected!\n\n";

// Test single insert
echo "2. Testing single INSERT...\n";

$testData = [
    'user_id' => '99999',
    'name' => 'TEST USER',
    'check_time' => '01/17/26 12:00 PM',
    'device_no' => '9999',
    'device_name' => 'TEST_DEVICE',
    'checksum' => md5('99999|01/17/26 12:00 PM|9999')
];

$sql = "INSERT INTO ATTENDANCE_LOG 
        (USER_ID, NAME, CHECK_TIME, DEVICE_NO, DEVICE_NAME, SYNC_TIME, CHECKSUM) 
        VALUES 
        (:user_id, :name, TO_DATE(:check_time, 'MM/DD/YY HH:MI AM'), :device_no, :device_name, SYSDATE, :checksum)";

echo "   SQL: $sql\n";
echo "   Data: " . json_encode($testData) . "\n\n";

$stmt = oci_parse($conn, $sql);
if (!$stmt) {
    $e = oci_error($conn);
    die("   FAILED to parse: " . $e['message'] . "\n");
}

oci_bind_by_name($stmt, ':user_id', $testData['user_id']);
oci_bind_by_name($stmt, ':name', $testData['name']);
oci_bind_by_name($stmt, ':check_time', $testData['check_time']);
oci_bind_by_name($stmt, ':device_no', $testData['device_no']);
oci_bind_by_name($stmt, ':device_name', $testData['device_name']);
oci_bind_by_name($stmt, ':checksum', $testData['checksum']);

echo "3. Executing INSERT...\n";
$result = oci_execute($stmt, OCI_NO_AUTO_COMMIT);

if ($result) {
    echo "   SUCCESS: Insert executed!\n\n";
    
    echo "4. Committing...\n";
    $commitResult = oci_commit($conn);
    if ($commitResult) {
        echo "   SUCCESS: Committed!\n\n";
    } else {
        $e = oci_error($conn);
        echo "   FAILED to commit: " . $e['message'] . "\n";
    }
} else {
    $e = oci_error($stmt);
    echo "   FAILED: " . $e['message'] . "\n";
    echo "   Error code: " . $e['code'] . "\n";
}

// Verify
echo "5. Verifying data...\n";
$checkSql = "SELECT COUNT(*) as CNT FROM ATTENDANCE_LOG";
$checkStmt = oci_parse($conn, $checkSql);
oci_execute($checkStmt);
$row = oci_fetch_assoc($checkStmt);
echo "   Total records in ATTENDANCE_LOG: " . $row['CNT'] . "\n\n";

// Show the test record
$selectSql = "SELECT * FROM ATTENDANCE_LOG WHERE USER_ID = '99999'";
$selectStmt = oci_parse($conn, $selectSql);
oci_execute($selectStmt);
$testRow = oci_fetch_assoc($selectStmt);
if ($testRow) {
    echo "   Test record found:\n";
    print_r($testRow);
} else {
    echo "   Test record NOT found!\n";
}

oci_close($conn);
echo "\n=== Test Complete ===\n";
?>
