<?php
/**
 * Dump Server 23 Logs to Oracle ATTENDANCE_DATA Table
 * 
 * Logic:
 * 1. Creates ATTENDANCE_DATA in Oracle if not exists.
 * 2. Fetches logs from Server 23 (SQL Server) for the last 2 months.
 * 3. Uses Badgenumber as requested.
 * 4. Inserts everything into Oracle.
 */

require_once __DIR__ . '/config.php';
ini_set('memory_limit', '2G');
set_time_limit(0);

// Server 23 Config (SQL Server) - constants S23_* imported from config.php

echo "============================================\n";
echo " SERVER 23 -> ORACLE DATA DUMP\n";
echo " Table: ATTENDANCE_DATA\n";
echo "============================================\n\n";

// --- STEP 1: CONNECT TO ORACLE ---
echo "1. Connecting to Oracle... ";
$oraConn = getOracleConnection();
if (!$oraConn) die("Failed.\n");
echo "OK.\n";

// --- STEP 2: CREATE TABLE IF NOT EXISTS ---
echo "2. Ensuring ATTENDANCE_DATA table exists... ";
$createTableSql = "
    DECLARE
        cnt NUMBER;
    BEGIN
        SELECT count(*) INTO cnt FROM user_tables WHERE table_name = 'ATTENDANCE_DATA';
        IF cnt = 0 THEN
            EXECUTE IMMEDIATE 'CREATE TABLE ATTENDANCE_DATA (
                BADGENUMBER VARCHAR2(50),
                NAME VARCHAR2(200),
                CHECKTIME DATE,
                MACHINENUMBER NUMBER,
                MACHINEALIAS VARCHAR2(100),
                SYNC_TIME DATE DEFAULT SYSDATE,
                CHECKSUM VARCHAR2(100)
            )';
        END IF;
    END;
";
$stmt = oci_parse($oraConn, $createTableSql);
if (!oci_execute($stmt)) {
    $e = oci_error($stmt);
    die("FAILED: " . $e['message'] . "\n");
}
echo "OK.\n";

// --- STEP 3: CONNECT TO SERVER 23 (READ-ONLY) ---
echo "3. Connecting to Server 23 (SQL Server)... ";
try {
    $connStr = "odbc:Driver={ODBC Driver 17 for SQL Server};Server=" . S23_SERVER . ";Database=" . S23_DB . ";UID=" . S23_USER . ";PWD=" . S23_PASS . ";";
    $db23 = new PDO($connStr);
    $db23->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    echo "OK.\n";
} catch (Exception $e) {
    die("FAILED: " . $e['message'] . "\n");
}

// --- STEP 4: FETCH DATA (READ-ONLY) ---
echo "4. Fetching logs from Server 23 (Last 3 Days)... ";
$sql23 = "
    SELECT 
        u.Badgenumber, 
        u.Name, 
        c.CheckTime, 
        m.MachineNumber, 
        m.MachineAlias 
    FROM userinfo u
    INNER JOIN checkinout c ON u.USERID = c.USERID 
    INNER JOIN Machines m ON c.SENSORID = m.MachineNumber 
    WHERE c.CheckTime >= DATEADD(day, -3, GETDATE())
    ORDER BY c.CheckTime ASC
";

$stmt23 = $db23->query($sql23);
$records = [];
echo "Reading... ";
while ($row = $stmt23->fetch(PDO::FETCH_ASSOC)) {
    $records[] = $row;
}
echo "OK (" . count($records) . " records found).\n";

if (empty($records)) {
    die("No records found to migrate.\n");
}

// --- STEP 5: INSERT INTO ORACLE ---
echo "5. High-Speed Batch Inserting into Oracle ATTENDANCE_DATA... ";
echo "\n   Cleaning up existing logs for target period (Last 1 Day)... ";
$deleteSql = "DELETE FROM ATTENDANCE_DATA WHERE CHECKTIME >= SYSDATE - 1";
$deleteStmt = oci_parse($oraConn, $deleteSql);
oci_execute($deleteStmt);
echo "OK.\n";

$insertSql = "
    INSERT INTO ATTENDANCE_DATA (BADGENUMBER, NAME, CHECKTIME, MACHINENUMBER, MACHINEALIAS, SYNC_TIME, CHECKSUM)
    VALUES (:badgenum, :name, TO_DATE(:checktime, 'YYYY-MM-DD HH24:MI:SS'), :machinenum, :machinealias, SYSDATE, :checksum)
";
$insertStmt = oci_parse($oraConn, $insertSql);

$batchSize = 500;
$count = 0;
foreach ($records as $r) {
    // Fix ORA-01830: Truncate CheckTime to 19 chars (YYYY-MM-DD HH:MM:SS) 
    // to remove milliseconds from SQL Server ODBC output.
    $checkTime = substr($r['CheckTime'], 0, 19);
    
    oci_bind_by_name($insertStmt, ":badgenum", $r['Badgenumber']);
    oci_bind_by_name($insertStmt, ":name", $r['Name']);
    oci_bind_by_name($insertStmt, ":checktime", $checkTime);
    oci_bind_by_name($insertStmt, ":machinenum", $r['MachineNumber']);
    oci_bind_by_name($insertStmt, ":machinealias", $r['MachineAlias']);
    
    // Generate Checksum (MUST MATCH oracle_sync.php)
    $checksum = md5(trim($r['Badgenumber']) . '|' . $checkTime . '|' . trim($r['MachineNumber']));
    oci_bind_by_name($insertStmt, ":checksum", $checksum);
    
    // Use OCI_NO_AUTO_COMMIT for batch speed
    if (!@oci_execute($insertStmt, OCI_NO_AUTO_COMMIT)) {
        $e = oci_error($insertStmt);
        // Ignore ORA-00001 (Unique constraint) if it happens, but user asked for "including all duplicate"
        // Note: Unless there is a unique index on (Badge, Time, Machine), this won't error.
        if (isset($e['code']) && $e['code'] != 1) {
            echo "\n[!] Error at record $count: " . $e['message'] . " (Badge: {$r['Badgenumber']}, Time: $checkTime)\n";
        }
    }
    
    $count++;
    if ($count % $batchSize == 0) {
        oci_commit($oraConn);
        echo ".";
    }
}
oci_commit($oraConn);
echo " DONE.\n";

oci_free_statement($insertStmt);
oci_close($oraConn);

echo "\n✅ Migration Successful!\n";
echo "   Processed: " . number_format($count) . " records.\n";
echo "   Target Table: ATTENDANCE_DATA (Oracle Server 20)\n";
?>
