<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

require __DIR__ . '/../config.php';

echo "Connecting to Oracle to create Master Location Table...\n";
$conn = oci_connect(ORACLE_USERNAME, ORACLE_PASSWORD, ORACLE_CONNECTION_STRING);

if (!$conn) {
    $m = oci_error();
    die("Connection failed: " . $m['message'] . "\n");
}
echo "Connected!\n";

// Table: MASTER_DEVICES_LOC
// Columns: 
//   ID (PK)
//   NAME (The original Device Name from logs)
//   LOCATION (The new Location Name)

$tableName = "MASTER_DEVICES_LOC";

$sql = "CREATE TABLE $tableName (
    ID NUMBER PRIMARY KEY,
    NAME VARCHAR2(100) UNIQUE,
    LOCATION VARCHAR2(100)
)";

echo "Creating table $tableName...\n";
$stmt = oci_parse($conn, $sql);
$result = @oci_execute($stmt);

if ($result) {
    echo "SUCCESS: Table $tableName created successfully!\n";
    
    // Create Sequence for 11g compatibility (Identity columns are 12c+)
    $seqSql = "CREATE SEQUENCE SEQ_MASTER_LOC START WITH 1 INCREMENT BY 1 NOCACHE";
    $stmtSeq = oci_parse($conn, $seqSql);
    @oci_execute($stmtSeq);
    echo "SUCCESS: Sequence SEQ_MASTER_LOC created.\n";

    // Create Trigger for auto-increment
    $trigSql = "CREATE OR REPLACE TRIGGER TRG_MASTER_LOC_ID 
                BEFORE INSERT ON $tableName 
                FOR EACH ROW 
                BEGIN 
                  SELECT SEQ_MASTER_LOC.NEXTVAL INTO :new.ID FROM dual; 
                END;";
    $stmtTrig = oci_parse($conn, $trigSql);
    @oci_execute($stmtTrig);
    echo "SUCCESS: Trigger TRG_MASTER_LOC_ID created.\n";

} else {
    $e = oci_error($stmt);
    if ($e['code'] == 955) { // ORA-00955: name is already used 
        echo "NOTICE: Table $tableName already exists.\n";
    } else {
        echo "ERROR: Failed to create table. Code=" . $e['code'] . " Message=" . $e['message'] . "\n";
    }
}

// Optional: Pre-populate with known device names from ATTENDANCE_LOG to save time
echo "\nPopulating with existing device names from attendance logs...\n";
$popSql = "
    INSERT INTO MASTER_DEVICES_LOC (NAME, LOCATION)
    SELECT DISTINCT DEVICE_NAME, DEVICE_NAME 
    FROM ATTENDANCE_LOG 
    WHERE DEVICE_NAME NOT IN (SELECT NAME FROM MASTER_DEVICES_LOC)
";
$stmt = oci_parse($conn, $popSql);
$result = oci_execute($stmt);

if ($result) {
    echo "Auto-populated existing devices into master table. (Location set to Device Name by default)\n";
}

oci_close($conn);
?>
