<?php
/**
 * Import Device Locations from CSV (Allowing Duplicates)
 * 
 * Target Table: MASTER_DEVICES_LOC
 * Columns: DEVICE_NAME, LOCATION
 * 
 * LOGIC: Drops table, recreates without UNIQUE constraint, inserts ALL rows.
 */

error_reporting(E_ALL);
ini_set('display_errors', 1);

require_once __DIR__ . '/../../config.php';

// Check args
if (php_sapi_name() === 'cli' && $argc < 2) {
    die("Usage: php import_device_locations.php <path_to_csv>\n");
}

$csvFile = $argv[1];
if (!file_exists($csvFile)) {
    die("Error: File not found: $csvFile\n");
}

echo "Connecting to Oracle...\n";
$conn = oci_connect(ORACLE_USERNAME, ORACLE_PASSWORD, ORACLE_CONNECTION_STRING);
if (!$conn) {
    $e = oci_error();
    die("Connection failed: " . $e['message'] . "\n");
}

$tableName = "MASTER_DEVICES_LOC";

echo "Resetting table $tableName to allow duplicates...\n";

// DROP TABLE to clear data and schema constraints
$dropSql = "BEGIN EXECUTE IMMEDIATE 'DROP TABLE $tableName'; EXCEPTION WHEN OTHERS THEN NULL; END;";
$stmt = oci_parse($conn, $dropSql);
oci_execute($stmt);

// CREATE TABLE (No UNIQUE constraint on DEVICE_NAME)
$createSql = "CREATE TABLE $tableName (
    ID NUMBER PRIMARY KEY,
    DEVICE_NAME VARCHAR2(100),
    LOCATION VARCHAR2(100)
)";
$stmt = oci_parse($conn, $createSql);
if (oci_execute($stmt)) {
    echo "Table recreated successfully.\n";
} else {
    $e = oci_error($stmt);
    die("Failed to create table: " . $e['message'] . "\n");
}

// Sequence/Trigger
$seqSql = "CREATE SEQUENCE SEQ_MASTER_LOC START WITH 1 INCREMENT BY 1 NOCACHE";
@oci_execute(oci_parse($conn, $seqSql)); // Might exist, ignore error if it does

$trigSql = "CREATE OR REPLACE TRIGGER TRG_MASTER_LOC_ID 
            BEFORE INSERT ON $tableName 
            FOR EACH ROW 
            BEGIN 
              IF :new.ID IS NULL THEN
                SELECT SEQ_MASTER_LOC.NEXTVAL INTO :new.ID FROM dual; 
              END IF;
            END;";
@oci_execute(oci_parse($conn, $trigSql));


echo "Reading CSV: $csvFile\n";
$handle = fopen($csvFile, "r");
$header = fgetcsv($handle); 

// Find indices
$nameIdx = -1;
$locIdx = -1;

foreach ($header as $i => $col) {
    $c = strtoupper(trim($col));
    if (strpos($c, 'DEVICE_NAME') !== false || $c === 'NAME' || $c === 'DEVICE NAME') $nameIdx = $i;
    if (strpos($c, 'LOCATION') !== false) $locIdx = $i;
}

if ($nameIdx === -1) {
    $nameIdx = 0; // Default fallback
}

// Prepare INSERT Statement (Simple Insert, no Merge)
$sql = "INSERT INTO $tableName (DEVICE_NAME, LOCATION) VALUES (:name, :loc)";
$stmt = oci_parse($conn, $sql);

$count = 0;
while (($row = fgetcsv($handle)) !== false) {
    $name = isset($row[$nameIdx]) ? trim($row[$nameIdx]) : '';
    
    $loc = '';
    if ($locIdx !== -1 && isset($row[$locIdx])) {
        $loc = trim($row[$locIdx]);
    } elseif (count($row) >= 3) {
        $loc = trim($row[2]); 
    } elseif (count($row) == 2) {
        $loc = trim($row[1]); 
    }

    if (empty($name)) continue;

    oci_bind_by_name($stmt, ':name', $name);
    oci_bind_by_name($stmt, ':loc', $loc);
    
    if (oci_execute($stmt, OCI_NO_AUTO_COMMIT)) {
        $count++;
    } else {
        $e = oci_error($stmt);
        echo "Failed to import $name: " . $e['message'] . "\n";
    }
}

oci_commit($conn);
fclose($handle);
oci_close($conn);

echo "Import complete. Imported $count records (All duplicates included).\n";
?>
