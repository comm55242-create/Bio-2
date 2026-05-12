<?php
/**
 * repull_3_months_from_s23.php
 * 
 * Repulls official attendance data from Server 23 (SQL Server) 
 * for the last 3 months and inserts into Server 20 (Oracle).
 * 
 * Target Table: ATTENDANCE_DATA (Server 20)
 * Source Table: CHECKINOUT (Server 23)
 */

require_once __DIR__ . '/../config.php';
ini_set('memory_limit', '2G');
set_time_limit(0);

// Server 23 Config
define('S23_SERVER', '192.168.0.23\\SQLEXPRESS');
define('S23_DB', 'att2000SQL23');
define('S23_USER', 'sa');
define('S23_PASS', 'sa');

echo "============================================\n";
echo " REPULL: SERVER 23 -> SERVER 20 ORACLE\n";
echo " Period: Dec 2025 - Present\n";
echo "============================================\n\n";

// --- STEP 1: CONNECT TO ORACLE ---
echo "1. Connecting to Server 20 Oracle... ";
$oraConn = getOracleConnection();
if (!$oraConn) die("Failed.\n");
echo "OK.\n";

// --- STEP 2: CONNECT TO SERVER 23 ---
echo "2. Connecting to Server 23 (SQL Server)... ";
try {
    $connStr = "odbc:Driver={ODBC Driver 17 for SQL Server};Server=" . S23_SERVER . ";Database=" . S23_DB . ";UID=" . S23_USER . ";PWD=" . S23_PASS . ";";
    $db23 = new PDO($connStr);
    $db23->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    echo "OK.\n";
} catch (Exception $e) {
    die("FAILED: " . $e->getMessage() . "\n");
}

// --- STEP 3: FETCH DATA ---
$startDate = '2025-12-01';
echo "3. Fetching logs from Server 23 (Since $startDate)... ";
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
    WHERE c.CheckTime >= '$startDate'
    ORDER BY c.CheckTime ASC
";

$stmt23 = $db23->query($sql23);
$records = [];
echo "Reading... ";
while ($row = $stmt23->fetch(PDO::FETCH_ASSOC)) {
    $records[] = $row;
}
echo "OK (" . number_format(count($records)) . " records found).\n";

if (empty($records)) {
    die("No records found to migrate.\n");
}

// --- STEP 4: INSERT INTO ORACLE ---
echo "4. High-Speed Batch Inserting into Oracle ATTENDANCE_DATA... ";

$insertSql = "
    INSERT INTO " . ORACLE_TABLE . " (BADGENUMBER, NAME, CHECKTIME, MACHINENUMBER, MACHINEALIAS, SYNC_TIME, CHECKSUM)
    VALUES (:badgenum, :name, TO_DATE(:checktime, 'YYYY-MM-DD HH24:MI:SS'), :machinenum, :machinealias, SYSDATE, :checksum)
";
$insertStmt = oci_parse($oraConn, $insertSql);

$batchSize = 2500;
$count = 0;
$errors = 0;

foreach ($records as $r) {
    // Truncate milliseconds (YYYY-MM-DD HH:MM:SS)
    $checkTime = substr($r['CheckTime'], 0, 19);
    
    // Checksum for duplicate prevention (MUST MATCH standard pipeline)
    $checksum = md5(trim($r['Badgenumber']) . '|' . $checkTime . '|' . trim($r['MachineNumber']));
    
    oci_bind_by_name($insertStmt, ":badgenum", $r['Badgenumber']);
    oci_bind_by_name($insertStmt, ":name", $r['Name']);
    oci_bind_by_name($insertStmt, ":checktime", $checkTime);
    oci_bind_by_name($insertStmt, ":machinenum", $r['MachineNumber']);
    oci_bind_by_name($insertStmt, ":machinealias", $r['MachineAlias']);
    oci_bind_by_name($insertStmt, ":checksum", $checksum);
    
    if (!@oci_execute($insertStmt, OCI_DEFAULT)) {
        $e = oci_error($insertStmt);
        if (isset($e['code']) && $e['code'] != 1) { // Ignore ORA-00001 (unique constraint)
            $errors++;
        }
    }
    
    $count++;
    if ($count % $batchSize === 0) {
        oci_commit($oraConn);
        echo "Processed " . number_format($count) . "...\n";
    }
}
oci_commit($oraConn);
echo " DONE.\n";

oci_free_statement($insertStmt);
oci_close($oraConn);

echo "\n✅ Sync Successful!\n";
echo "   Total Processed : " . number_format($count) . "\n";
echo "   Errors (Ignored): " . number_format($errors) . "\n";
echo "   Destination Table: " . ORACLE_TABLE . " (Oracle Server 20)\n";
?>
