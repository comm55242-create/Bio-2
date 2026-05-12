<?php
/**
 * update_schema.php
 * Purpose: Update Oracle schema to include STATUS and EMPLOYEES table.
 */

// Use config.php which contains the actual Oracle credentials
require_once __DIR__ . '/config.php';

try {
    // Correct constants from config.php
    $conn = oci_connect(ORACLE_USERNAME, ORACLE_PASSWORD, ORACLE_CONNECTION_STRING);
    
    if (!$conn) {
        $e = oci_error();
        throw new Exception($e['message']);
    }

    echo "Verifying Oracle Schema...\n";

    // 1. Add STATUS column to DEVICES (Online/Offline)
    $checkStatus = oci_parse($conn, "SELECT column_name FROM user_tab_columns WHERE table_name = 'DEVICES' AND column_name = 'STATUS'");
    oci_execute($checkStatus);
    if (!oci_fetch($checkStatus)) {
        $alter = oci_parse($conn, "ALTER TABLE DEVICES ADD (STATUS VARCHAR2(20) DEFAULT 'Unknown')");
        if (@oci_execute($alter)) {
            echo "SUCCESS: Added STATUS column to DEVICES.\n";
        } else {
            $e = oci_error($alter);
            echo "ERROR adding STATUS: " . $e['message'] . "\n";
        }
    } else {
        echo "INFO: STATUS column already exists in DEVICES.\n";
    }

    // 2. Create EMPLOYEES table for mapping
    $checkEmp = oci_parse($conn, "SELECT table_name FROM user_tables WHERE table_name = 'EMPLOYEES'");
    oci_execute($checkEmp);
    if (!oci_fetch($checkEmp)) {
        $create = oci_parse($conn, "CREATE TABLE EMPLOYEES (
            BADGENUMBER VARCHAR2(50) PRIMARY KEY,
            NAME VARCHAR2(255)
        )");
        if (@oci_execute($create)) {
            echo "SUCCESS: Created EMPLOYEES table.\n";
        } else {
            $e = oci_error($create);
            echo "ERROR creating EMPLOYEES: " . $e['message'] . "\n";
        }
    } else {
        echo "INFO: EMPLOYEES table already exists.\n";
    }

    oci_close($conn);
} catch (Exception $e) {
    echo "CRITICAL ERROR: " . $e->getMessage() . "\n";
}
?>
