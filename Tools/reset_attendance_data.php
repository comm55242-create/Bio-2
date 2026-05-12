<?php
/**
 * Reset Attendance Data Script (v2.0)
 * 
 * Logic:
 * 1. Connects to Oracle.
 * 2. DROPS the ATTENDANCE_DATA table.
 * 3. RE-CREATES the table WITHOUT the UNIQUE constraint to allow all raw punches.
 * 4. Confirms reset.
 */

require_once __DIR__ . '/../config.php';

echo "============================================\n";
echo " RESETTING ATTENDANCE DATA TABLE (RAW MODE)\n";
echo "============================================\n\n";

$conn = getOracleConnection();
if (!$conn) die("❌ Oracle connection failed.\n");

echo "⚠️  WARNING: This will DROP and RE-CREATE " . ORACLE_TABLE . ".\n";
echo "This will remove all constraints (like UNIQUE Checksum) to allow 100% raw data.\n";
echo "Are you sure? (Type 'yes' to proceed): ";

$handle = fopen ("php://stdin","r");
$line = fgets($handle);
if(trim($line) != 'yes'){
    echo "Aborting.\n";
    exit;
}

echo "Dropping table... ";
$dropSql = "DROP TABLE " . ORACLE_TABLE;
$stmt = oci_parse($conn, $dropSql);
@oci_execute($stmt); // Might fail if table doesn't exist, ignore
echo "OK.\n";

echo "Creating table (New Schema - No Unique Constraint)... ";
$createSql = "
    CREATE TABLE ATTENDANCE_DATA (
        BADGENUMBER VARCHAR2(50),
        NAME VARCHAR2(200),
        CHECKTIME DATE,
        MACHINENUMBER NUMBER,
        MACHINEALIAS VARCHAR2(100),
        SYNC_TIME DATE DEFAULT SYSDATE,
        CHECKSUM VARCHAR2(100)
    )
";
$stmt = oci_parse($conn, $createSql);

if (oci_execute($stmt)) {
    echo "SUCCESS. Table is now fresh and has no unique constraints.\n";
} else {
    $e = oci_error($stmt);
    echo "FAILED: " . $e['message'] . "\n";
}

oci_close($conn);
echo "\n✅ Database is now ready for a 100% RAW sync.\n";
?>
