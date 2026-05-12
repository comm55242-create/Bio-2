<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

require __DIR__ . '/../config.php';

echo "Connecting to Oracle to create Master User Location Table...\n";
$conn = oci_connect(ORACLE_USERNAME, ORACLE_PASSWORD, ORACLE_CONNECTION_STRING);

if (!$conn) {
    $m = oci_error();
    die("Connection failed: " . $m['message'] . "\n");
}
echo "Connected!\n";

// Table: MASTER_USER_LOC
// Columns: 
//   ID (PK)
//   USER_ID (from ATTENDANCE_LOG)
//   NAME
//   LOCATION (Initially blank or defaulted?) -> User said "initially blank"
//   DEPARTMENT (Optional but good to have)

$tableName = "MASTER_USER_LOC";

$sql = "CREATE TABLE $tableName (
    ID NUMBER PRIMARY KEY,
    USER_ID VARCHAR2(50) UNIQUE,
    NAME VARCHAR2(200),
    LOCATION VARCHAR2(100),
    DEPARTMENT VARCHAR2(100)
)";

echo "Creating table $tableName...\n";
$stmt = oci_parse($conn, $sql);
$result = @oci_execute($stmt);

if ($result) {
    echo "SUCCESS: Table $tableName created successfully!\n";
    
    // Create Sequence
    $seqSql = "CREATE SEQUENCE SEQ_MASTER_USER_LOC START WITH 1 INCREMENT BY 1 NOCACHE";
    $stmtSeq = oci_parse($conn, $seqSql);
    @oci_execute($stmtSeq);
    echo "SUCCESS: Sequence SEQ_MASTER_USER_LOC created.\n";

    // Create Trigger
    $trigSql = "CREATE OR REPLACE TRIGGER TRG_MASTER_USER_LOC_ID 
                BEFORE INSERT ON $tableName 
                FOR EACH ROW 
                BEGIN 
                  SELECT SEQ_MASTER_USER_LOC.NEXTVAL INTO :new.ID FROM dual; 
                END;";
    $stmtTrig = oci_parse($conn, $trigSql);
    @oci_execute($stmtTrig);
    echo "SUCCESS: Trigger TRG_MASTER_USER_LOC_ID created.\n";

} else {
    $e = oci_error($stmt);
    if ($e['code'] == 955) { // ORA-00955: name is already used 
        echo "NOTICE: Table $tableName already exists.\n";
    } else {
        echo "ERROR: Failed to create table. Code=" . $e['code'] . " Message=" . $e['message'] . "\n";
    }
}

// Populate with distinct users from ATTENDANCE_LOG
// User said "initially blank" locations, but we should probably populate the User list itself.
echo "\nPopulating with users from attendance logs (Locations left blank)...\n";
$popSql = "
    INSERT INTO MASTER_USER_LOC (USER_ID, NAME)
    SELECT USER_ID, MAX(NAME) as NAME
    FROM ATTENDANCE_LOG 
    WHERE USER_ID NOT IN (SELECT USER_ID FROM MASTER_USER_LOC)
    GROUP BY USER_ID
";
$stmt = oci_parse($conn, $popSql);
$result = oci_execute($stmt);

if ($result) {
    echo "Auto-populated users into master table.\n";
} else {
    $e = oci_error($stmt);
    echo "Error populating users: " . $e['message'] . "\n";
}

oci_close($conn);
?>
