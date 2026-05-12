<?php
/**
 * update_oracle_schema.php
 * Adds missing columns (PORT, STATUS) to the DEVICES table if they don't exist.
 */

require_once __DIR__ . '/config.php';

$conn = getOracleConnection();
if (!$conn) die("Failed to connect to Oracle.\n");

echo "Checking Oracle DEVICES table schema...\n";

$queries = [
    "ALTER TABLE DEVICES ADD (PORT NUMBER DEFAULT 4370)",
    "ALTER TABLE DEVICES ADD (STATUS VARCHAR2(50) DEFAULT 'Unknown')",
    "ALTER TABLE DEVICES ADD (LAST_PING DATE)",
    "ALTER TABLE DEVICES RENAME COLUMN DEVICE_NAME TO NAME" // Ensure it matches Python query
];

foreach ($queries as $sql) {
    echo "Executing: $sql... ";
    $stmt = oci_parse($conn, $sql);
    if (@oci_execute($stmt)) {
        echo "SUCCESS.\n";
    } else {
        $e = oci_error($stmt);
        if (strpos($e['message'], 'already exists') !== false || strpos($e['message'], 'name is already used') !== false) {
            echo "ALREADY EXISTS.\n";
        } else {
            echo "FAILED: " . $e['message'] . "\n";
        }
    }
}

oci_close($conn);
echo "\n✅ Schema Update Complete.\n";
?>
