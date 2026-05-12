<?php
/**
 * Dump Server 23 Logs to Oracle ATTENDANCE_DATA Table (OPTIMIZED BATCH INSERT)
 * 
 * Logic:
 * 1. Creates ATTENDANCE_DATA in Oracle if not exists.
 * 2. Fetches logs from Server 23 (SQL Server) for the last 3 months.
 * 3. Uses standard bound inserts but optimized with OCI_NO_AUTO_COMMIT and large transactions.
 */

require_once __DIR__ . '/config.php';
ini_set('memory_limit', '4G');
set_time_limit(0);

// Server 23 Config (SQL Server)
if (!defined('S23_SERVER')) define('S23_SERVER', '192.168.0.23\\SQLEXPRESS');
if (!defined('S23_DB'))     define('S23_DB', 'att2000SQL23');
if (!defined('S23_USER'))   define('S23_USER', 'sa');
if (!defined('S23_PASS'))   define('S23_PASS', 'sa');

echo "============================================\n";
echo " SERVER 23 -> ORACLE GAP-FILL (EXTRACT MODE)\n";
echo " Range: 2026-03-21 to 2026-04-20\n";
echo " Purpose: Sync missing data safely\n";
echo " Table: " . ORACLE_TABLE . "\n";
echo "============================================\n\n";

// --- STEP 1: CONNECT TO ORACLE ---
echo "1. Connecting to Oracle... ";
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
    die("FAILED: " . $e['message'] . "\n");
}

// --- STEP 3: FETCH DATA ---
echo "3. Fetching logs from Server 23 (Target Range)... ";
$sql23 = "
    SELECT 
        u.Badgenumber, 
        u.Name, 
        c.CheckTime, 
        c.SENSORID as MachineNumber,
        m.MachineAlias,
        -- PARTITION ensures the first instance of a punch matches the standard (Hardware Sync) checksum
        -- Subsequent exact duplicates on Server 23 get unique IDs to maintain 1:1 row count parity.
        ROW_NUMBER() OVER(PARTITION BY c.USERID, c.CheckTime, c.SENSORID ORDER BY (SELECT NULL)) as S23_RID
    FROM checkinout c
    LEFT JOIN userinfo u ON c.USERID = u.USERID
    LEFT JOIN Machines m ON c.SENSORID = m.MachineNumber
    -- Pull data for the specific gap period requested
    WHERE c.CheckTime >= '2026-03-21' AND c.CheckTime <= '2026-04-20 23:59:59'
    ORDER BY c.CheckTime ASC
";

$stmt23 = $db23->query($sql23);

// --- STEP 4: PREPARE ORACLE INSERT ---
echo "OK.\n4. High-Speed 1:1 Batch Sync with Oracle ATTENDANCE_DATA...\n";

// Step 4.5: Purge logic disabled to allow SAFE APPEND (Syncing into existing data)
echo "   Running in SAFE APPEND mode (Target: Mar-Apr Gap)... OK.\n";
/*
// Clear existing data for 2026 to ensure a clean refresh
echo "   Cleaning up existing 2026 logs... ";
$deleteSql = "DELETE FROM " . ORACLE_TABLE . " WHERE CHECKTIME >= TO_DATE('2026-01-01', 'YYYY-MM-DD')";
$deleteStmt = oci_parse($oraConn, $deleteSql);
oci_execute($deleteStmt);
oci_commit($oraConn);
echo "OK.\n";
*/

$insertSql = "
    INSERT INTO " . ORACLE_TABLE . " (BADGENUMBER, NAME, CHECKTIME, MACHINENUMBER, MACHINEALIAS, SYNC_TIME, CHECKSUM)
    VALUES (:badgenum, :name, TO_DATE(:checktime, 'YYYY-MM-DD HH24:MI:SS'), :machinenum, :machinealias, SYSDATE, :checksum)
";
$insertStmt = oci_parse($oraConn, $insertSql);

// Bind variables once
$badgenum = '';
$name = '';
$checktime = '';
$machinenum = ""; // Initialize as string to avoid integer binding oddities
$machinealias = '';
$checksum = '';

oci_bind_by_name($insertStmt, ":badgenum", $badgenum, 50);
oci_bind_by_name($insertStmt, ":name", $name, 200);
oci_bind_by_name($insertStmt, ":checktime", $checktime, 25);
oci_bind_by_name($insertStmt, ":machinenum", $machinenum, 20); // Explicit length 20
oci_bind_by_name($insertStmt, ":machinealias", $machinealias, 100);
oci_bind_by_name($insertStmt, ":checksum", $checksum, 100);

$batchSize = 5000; // Optimal transaction size for Oracle to prevent connection timeouts
$totalInserted = 0;
$batchCount = 0;
$startTime = microtime(true);

echo "   Starting 1:1 bulk transfer (Commit every $batchSize rows):\n   ";

while ($row = $stmt23->fetch(PDO::FETCH_ASSOC)) {
    // Populate bound variables
    $badgenum = trim($row['Badgenumber'] ?? '');
    $name = substr(trim($row['Name'] ?? ''), 0, 200);
    
    // Fix ORA-01830: Truncate CheckTime to 19 chars (YYYY-MM-DD HH:MM:SS) 
    $checktime = substr($row['CheckTime'], 0, 19);
    
    $machinenum = (int)trim($row['MachineNumber'] ?? 0);
    $machinealias = substr(trim($row['MachineAlias'] ?? ''), 0, 100);
    // If it is the first occurrence, keep extraId empty to match standard hardware/log syncs
    $s23Rid = ($row['S23_RID'] == 1) ? '' : $row['S23_RID'];
    
    // Generate Checksum (1:1 PARITY: Includes RowID for duplicates, but matches standard sync for the 1st row)
    $checksum = generateRecordChecksum($badgenum, $name, $checktime, $machinenum, $machinealias, $s23Rid);
    
    // Execute without auto-commit
    if (!@oci_execute($insertStmt, OCI_NO_AUTO_COMMIT)) {
        $e = oci_error($insertStmt);
        if (isset($e['code']) && $e['code'] != 1) { // Ignore ORA-00001
            echo "\n[!] Error at row $totalInserted: " . $e['message'] . "\n   ";
        }
    }
    
    $batchCount++;
    $totalInserted++;
    
    // Commit batch
    if ($batchCount >= $batchSize) {
        oci_commit($oraConn);
        echo ".";
        $batchCount = 0;
    }
}

// Final commit
if ($batchCount > 0) {
    oci_commit($oraConn);
    echo ".";
}

$endTime = microtime(true);
$duration = round($endTime - $startTime, 2);
$rate = $duration > 0 ? round($totalInserted / $duration, 0) : $totalInserted;

oci_free_statement($insertStmt);
oci_close($oraConn);

echo "\n\n✅ Migration Complete!\n";
echo "   Processed/Inserted: " . number_format($totalInserted) . " records.\n";
echo "   Time taken: {$duration} seconds.\n";
echo "   Speed: " . number_format($rate) . " records/second.\n";
echo "   Target Table: " . ORACLE_TABLE . " (Oracle Server 20)\n";
?>
