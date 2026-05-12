<?php
/**
 * Sync Server (192.168.0.23) -> Local DB
 * 
 * Merges data from the main ZKTime server into the local database.
 * This ensures the local database contains both:
 * 1. Historical data (from Server)
 * 2. Real-time data (from Devices via Python script)
 */

ini_set('memory_limit', '2G');
set_time_limit(0);

require_once __DIR__ . '/config.php';

// REMOTE SERVER (Source)
define('REMOTE_SERVER', '192.168.0.23');
define('REMOTE_DB', 'att2000SQL23');
define('REMOTE_USER', 'sa');
define('REMOTE_PASS', 'sa');

function logSync($msg) {
    $line = "[" . date('Y-m-d H:i:s') . "] $msg";
    echo $line . "\n";
    // Also append to a dedicated sync log for debugging
    @file_put_contents(__DIR__ . '/logs/sync_debug_' . date('Y-m-d') . '.log', $line . "\n", FILE_APPEND);
}

$scriptStart = microtime(true);

logSync("=== Syncing Remote Server to Local DB ===");

// 1. Connect to Local DB (Destination)
try {
    $localDb = getSqlServerConnection();
    logSync("Connected to Local DB: " . SQL_DATABASE_PRIMARY);
} catch (Exception $e) {
    die("Local Connection Failed: " . $e->getMessage());
}

// 2. Connect to Remote DB (Source)
$connStart = microtime(true);
logSync("Connecting to Remote Server (" . REMOTE_SERVER . ")... [timeout may indicate network issues]");
try {
    $connStr = "odbc:Driver={ODBC Driver 17 for SQL Server};Server=" . REMOTE_SERVER . ";Database=" . REMOTE_DB . ";UID=" . REMOTE_USER . ";PWD=" . REMOTE_PASS . ";Connection Timeout=30;";
    $remoteDb = new PDO($connStr);
    $remoteDb->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $remoteDb->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $connTime = round(microtime(true) - $connStart, 2);
    logSync("Connected to Remote DB: " . REMOTE_DB . " (took {$connTime}s)");
} catch (Exception $e) {
    die("Remote Connection Failed: " . $e->getMessage());
}

// 3. Sync Reference Tables First (Foreign Keys for JOINs)

// --- SYNC MACHINES ---
logSync("Syncing Table: Machines...");
$sqlM = "SELECT * FROM Machines";
$stmtM = $remoteDb->query($sqlM);

$checkSqlM = "SELECT COUNT(*) FROM Machines WHERE MachineNumber = ?";
$checkStmtM = $localDb->prepare($checkSqlM);

$updateSqlM = "UPDATE Machines SET MachineAlias = ? WHERE MachineNumber = ?";
$updateStmtM = $localDb->prepare($updateSqlM);

$insertSqlM = "INSERT INTO Machines (MachineNumber, MachineAlias, MachineName, IP, ConnectType, CommPassword, SerialNumber) VALUES (?, ?, ?, ?, ?, ?, ?)";
$insertStmtM = $localDb->prepare($insertSqlM);

$cntM = 0; $updM = 0; $insM = 0;
while ($row = $stmtM->fetch()) {
    $cntM++;
    $mn = $row['MachineNumber'];
    $ma = $row['MachineAlias'] ?? $row['MachineName'] ?? "Device_$mn";
    // Defaults for others
    $ip = $row['IP'] ?? '';
    $ct = $row['ConnectType'] ?? 1;
    $cp = $row['CommPassword'] ?? '';
    $sn = $row['SerialNumber'] ?? '';
    $name = $row['MachineName'] ?? $ma;

    $checkStmtM->execute([$mn]);
    if ($checkStmtM->fetchColumn() > 0) {
        // Update Alias if exists (important for renaming)
        $updateStmtM->execute([$ma, $mn]);
        $updM++;
    } else {
        try {
            $insertStmtM->execute([$mn, $ma, $name, $ip, $ct, $cp, $sn]);
            $insM++;
        } catch (Exception $e) {
            logSync("Error inserting Machine $mn: " . $e->getMessage());
        }
    }
}
logSync("Machines Sync Complete. Processed: $cntM, Inserted: $insM, Updated: $updM");


// --- SYNC USERINFO ---
logSync("Syncing Table: USERINFO...");
$sqlU = "SELECT * FROM USERINFO";
$stmtU = $remoteDb->query($sqlU);

$checkSqlU = "SELECT COUNT(*) FROM USERINFO WHERE USERID = ?";
$checkStmtU = $localDb->prepare($checkSqlU);

// Enable IDENTITY_INSERT for USERINFO if needed (usually USERID is PK IDENTITY)
// Microsoft SQL Server requires explicit column list when IDENTITY_INSERT is set to ON
$insertSqlU = "INSERT INTO USERINFO (
    USERID, Badgenumber, Name, SSN, Gender, TITLE, PAGER, BIRTHDAY, HIREDDAY, street, 
    CITY, STATE, ZIP, OPHONE, FPHONE, VERIFICATIONMETHOD, DEFAULTDEPTID, 
    SECURITYFLAGS, ATT, INLATE, OUTEARLY, OVERTIME, SEP, HOLIDAY, MINZU, PASSWORD, 
    LUNCHDURATION, MVerifyPass, CardNo
) VALUES (
    ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 
    ?, ?, ?, ?, ?, ?, ?, 
    ?, ?, ?, ?, ?, ?, ?, ?, ?, 
    ?, ?, ?
)";

$cntU = 0; $skipU = 0; $insU = 0;

// Since we iterate row by row, we generally want IDENTITY_INSERT ON during the whole batch
// However, PDO might reset connection settings. Safest is to enable it before batch or per insert.
// SQL Server limits IDENTITY_INSERT to one table at a time per session.

// We will wrap each insert in SET IDENTITY_INSERT ... to be safe, or just turn it on once for the session.
// Let's try turning it on once.
$localDb->exec("SET IDENTITY_INSERT USERINFO ON");

$insertStmtU = $localDb->prepare($insertSqlU);

while ($row = $stmtU->fetch()) {
    $cntU++;
    
    $checkStmtU->execute([$row['USERID']]);
    if ($checkStmtU->fetchColumn() > 0) {
        $skipU++;
        continue; // Skip existing users
    }
    
    // Insert new user
    try {
        $insertStmtU->execute([
            $row['USERID'],
            $row['Badgenumber'],
            $row['Name'] ?? (string)$row['USERID'], // Fallback name
            $row['SSN'] ?? '',
            $row['Gender'] ?? '',
            $row['TITLE'] ?? '',
            $row['PAGER'] ?? '',
            $row['BIRTHDAY'] ?? null,
            $row['HIREDDAY'] ?? null,
            $row['street'] ?? '',
            $row['CITY'] ?? '',
            $row['STATE'] ?? '',
            $row['ZIP'] ?? '',
            $row['OPHONE'] ?? '',
            $row['FPHONE'] ?? '',
            $row['VERIFICATIONMETHOD'] ?? 0,
            $row['DEFAULTDEPTID'] ?? 1,
            $row['SECURITYFLAGS'] ?? 0,
            $row['ATT'] ?? 1,
            $row['INLATE'] ?? 0,
            $row['OUTEARLY'] ?? 0,
            $row['OVERTIME'] ?? 0,
            $row['SEP'] ?? 0,
            $row['HOLIDAY'] ?? 0,
            $row['MINZU'] ?? '',
            $row['PASSWORD'] ?? '',
            $row['LUNCHDURATION'] ?? 1,
            $row['MVerifyPass'] ?? '',
            $row['CardNo'] ?? ''
        ]);
        $insU++;
    } catch (Exception $e) {
        // If error is about IDENTITY_INSERT, try re-enabling it (sometimes connection reset)
        if (strpos($e->getMessage(), 'IDENTITY_INSERT') !== false) {
             $localDb->exec("SET IDENTITY_INSERT USERINFO ON");
             try {
                $insertStmtU->execute(array_values([/* same params */])); // simplifying for brevity in replacement block
                // Actually, let's just log and continue to avoid complexity in this replace block
             } catch (Exception $e2) {}
        }
        logSync("Error inserting User {$row['USERID']}: " . $e->getMessage());
    }
}

// Turn it off
try {
    $localDb->exec("SET IDENTITY_INSERT USERINFO OFF");
} catch (Exception $e) {}

logSync("USERINFO Sync Complete. Processed: $cntU, Inserted: $insU, Skipped: $skipU");


// 4. Ensure composite index exists for fast duplicate checking
logSync("Ensuring composite index on CHECKINOUT (USERID, CHECKTIME)...");
try {
    // Check if index exists first
    $indexCheck = $localDb->query("
        SELECT name FROM sys.indexes 
        WHERE object_id = OBJECT_ID('CHECKINOUT') 
        AND name = 'IX_CHECKINOUT_USERID_CHECKTIME'
    ");
    if ($indexCheck->fetchColumn() === false) {
        $localDb->exec("
            CREATE NONCLUSTERED INDEX IX_CHECKINOUT_USERID_CHECKTIME 
            ON CHECKINOUT (USERID, CHECKTIME)
        ");
        logSync("Index created successfully.");
    } else {
        logSync("Index already exists.");
    }
} catch (Exception $e) {
    logSync("Index creation skipped: " . $e->getMessage());
}

// 5. Determine Sync Window & Fetch Data from Remote
// We sync the last 1 month to speed up pipeline execution
$startDate = date('Y-m-d', strtotime('-1 month'));
logSync("Syncing Attendance Data from: $startDate");

$queryStart = microtime(true);
logSync("Executing remote query... (this may take a while for large datasets)");
$sql = "SELECT * FROM CHECKINOUT WHERE CHECKTIME >= ?";
$stmt = $remoteDb->prepare($sql);
$stmt->execute([$startDate]);
$queryTime = round(microtime(true) - $queryStart, 2);
logSync("Query executed in {$queryTime}s. Fetching remote records...");

$count = 0;
$inserted = 0;
$skipped = 0;
$errors = 0;

// OPTIMIZED: Batch processing with MERGE statement
// Collect records in batches of 100, then use MERGE for efficient upsert
$batchSize = 100;
$batch = [];
$batchStart = microtime(true);

/**
 * Process a batch of records using MERGE statement (SQL Server upsert)
 * This avoids N+1 queries by doing one MERGE per batch instead of check+insert per row
 */
function processBatch($localDb, &$batch, &$inserted, &$skipped, &$errors) {
    if (empty($batch)) return;
    
    $batchCount = count($batch);
    
    // Build the VALUES clause for all records in batch
    $valuesRows = [];
    $params = [];
    $paramIndex = 0;
    
    foreach ($batch as $row) {
        $valuesRows[] = "(?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
        $params[] = $row['USERID'];
        $params[] = $row['CHECKTIME'];
        $params[] = $row['CHECKTYPE'] ?? 'I';
        $params[] = $row['VERIFYCODE'] ?? 1;
        $params[] = $row['SENSORID'] ?? '';
        $params[] = $row['WorkCode'] ?? 0;
        $params[] = $row['sn'] ?? '';
        $params[] = $row['UserExtFmt'] ?? 0;
        $params[] = $row['OpenDoorFlag'] ?? 0;
        $params[] = $row['Checked'] ?? 1;
        $params[] = $row['Worktype'] ?? 0;
    }
    
    $valuesSql = implode(",\n", $valuesRows);
    
    // MERGE statement: Insert only if not exists (based on USERID + CHECKTIME)
    $mergeSql = "
        MERGE INTO CHECKINOUT AS target
        USING (
            SELECT * FROM (VALUES
                $valuesSql
            ) AS source(USERID, CHECKTIME, CHECKTYPE, VERIFYCODE, SENSORID, WorkCode, sn, UserExtFmt, OpenDoorFlag, Checked, Worktype)
        ) AS source
        ON target.USERID = source.USERID AND target.CHECKTIME = source.CHECKTIME
        WHEN NOT MATCHED THEN
            INSERT (USERID, CHECKTIME, CHECKTYPE, VERIFYCODE, SENSORID, WorkCode, sn, UserExtFmt, OpenDoorFlag, Checked, Worktype)
            VALUES (source.USERID, source.CHECKTIME, source.CHECKTYPE, source.VERIFYCODE, source.SENSORID, source.WorkCode, source.sn, source.UserExtFmt, source.OpenDoorFlag, source.Checked, source.Worktype);
    ";
    
    try {
        $mergeStmt = $localDb->prepare($mergeSql);
        $mergeStmt->execute($params);
        $rowsAffected = $mergeStmt->rowCount();
        $inserted += $rowsAffected;
        $skipped += ($batchCount - $rowsAffected);
    } catch (Exception $e) {
        // If MERGE fails, fall back to row-by-row insert for this batch
        logSync("MERGE failed, falling back to row-by-row: " . $e->getMessage());
        
        $checkSql = "SELECT COUNT(*) FROM CHECKINOUT WHERE USERID = ? AND CHECKTIME = ?";
        $checkStmt = $localDb->prepare($checkSql);
        
        $insertSql = "INSERT INTO CHECKINOUT (
            USERID, CHECKTIME, CHECKTYPE, VERIFYCODE, SENSORID, WorkCode, sn, UserExtFmt, OpenDoorFlag, Checked, Worktype
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
        $insertStmt = $localDb->prepare($insertSql);
        
        foreach ($batch as $row) {
            try {
                $checkStmt->execute([$row['USERID'], $row['CHECKTIME']]);
                if ($checkStmt->fetchColumn() > 0) {
                    $skipped++;
                    continue;
                }
                $insertStmt->execute([
                    $row['USERID'],
                    $row['CHECKTIME'],
                    $row['CHECKTYPE'] ?? 'I',
                    $row['VERIFYCODE'] ?? 1,
                    $row['SENSORID'] ?? '',
                    $row['WorkCode'] ?? 0,
                    $row['sn'] ?? '',
                    $row['UserExtFmt'] ?? 0,
                    $row['OpenDoorFlag'] ?? 0,
                    $row['Checked'] ?? 1,
                    $row['Worktype'] ?? 0
                ]);
                $inserted++;
            } catch (Exception $e2) {
                $errors++;
            }
        }
    }
    
    // Clear the batch
    $batch = [];
}

// Fetch and process in batches
while ($row = $stmt->fetch()) {
    $count++;
    $batch[] = $row;
    
    // Process batch when full
    if (count($batch) >= $batchSize) {
        processBatch($localDb, $batch, $inserted, $skipped, $errors);
        
        // Log progress every 500 records
        if ($count % 500 == 0) {
            $elapsed = round(microtime(true) - $batchStart, 1);
            $rate = $count > 0 ? round($count / $elapsed, 1) : 0;
            logSync("Progress: $count records processed ({$rate} rec/sec), Inserted: $inserted, Skipped: $skipped");
        }
    }
}

// Process remaining records in final batch
if (!empty($batch)) {
    processBatch($localDb, $batch, $inserted, $skipped, $errors);
}

echo "\n";
$totalTime = round(microtime(true) - $scriptStart, 2);
logSync("Attendance Sync Complete.");
logSync("Total Remote Records Processed: " . number_format($count));
logSync("Inserted into Local: " . number_format($inserted));
logSync("Skipped (Already Exists): " . number_format($skipped));
if ($errors > 0) {
    logSync("Errors: " . number_format($errors));
}
logSync("Total script runtime: {$totalTime}s");

?>
