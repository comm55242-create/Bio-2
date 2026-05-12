<?php
/**
 * Update Missing Names in Oracle and SQL Server
 * 
 * Uses the complete USERINFO from local database (synced from ZKTime server)
 * to fill in missing names in attendance records.
 * 
 * ⚠️ ZKTime server is NOT touched - only local databases are updated
 */

ini_set('memory_limit', '2G');
set_time_limit(0);

echo "=== Updating Missing Names ===\n";
echo "Date: " . date('Y-m-d H:i:s') . "\n";
echo "⚠️ ZKTime server: NOT TOUCHED (READ-ONLY)\n\n";

require_once __DIR__ . '/../config.php';

// =====================================================
// 1. Load User Names from Local SQL Server (already synced from ZKTime)
// =====================================================
echo "Loading user names from local database...\n";
$localDb = getSqlServerConnection();
$userNames = [];

$stmt = $localDb->query("SELECT USERID, Badgenumber, Name FROM USERINFO WHERE Name IS NOT NULL AND Name != ''");
while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    if (!empty($row['Name'])) {
        $userNames[$row['USERID']] = $row['Name'];
        if (!empty($row['Badgenumber'])) {
            $userNames[$row['Badgenumber']] = $row['Name'];
        }
    }
}
echo "  Loaded " . count($userNames) . " user names\n\n";

// =====================================================
// 2. Update Oracle ATTENDANCE_LOG - Missing Names
// =====================================================
echo "=== Updating Oracle ATTENDANCE_LOG ===\n";

$oracle = getOracleConnection();
if (!$oracle) {
    echo "ERROR: Failed to connect to Oracle\n";
} else {
    // Count records with missing names
    $sql = "SELECT COUNT(*) as CNT FROM ATTENDANCE_LOG WHERE NAME IS NULL OR NAME = ' ' OR NAME = ''";
    $stmt = oci_parse($oracle, $sql);
    oci_execute($stmt);
    $row = oci_fetch_assoc($stmt);
    $missingCount = $row['CNT'];
    echo "Records with missing names: " . number_format($missingCount) . "\n";
    
    if ($missingCount > 0) {
        echo "Fetching records to update...\n";
        
        // Get distinct user IDs with missing names
        $sql = "SELECT DISTINCT USER_ID FROM ATTENDANCE_LOG WHERE NAME IS NULL OR NAME = ' ' OR NAME = ''";
        $stmt = oci_parse($oracle, $sql);
        oci_execute($stmt);
        
        $updated = 0;
        $notFound = 0;
        
        while ($row = oci_fetch_assoc($stmt)) {
            $userId = $row['USER_ID'];
            
            if (isset($userNames[$userId])) {
                $name = $userNames[$userId];
                
                // Update all records for this user
                $updateSql = "UPDATE ATTENDANCE_LOG SET NAME = :name WHERE USER_ID = :user_id AND (NAME IS NULL OR NAME = ' ' OR NAME = '')";
                $updateStmt = oci_parse($oracle, $updateSql);
                oci_bind_by_name($updateStmt, ':name', $name);
                oci_bind_by_name($updateStmt, ':user_id', $userId);
                
                if (oci_execute($updateStmt, OCI_NO_AUTO_COMMIT)) {
                    $affectedRows = oci_num_rows($updateStmt);
                    $updated += $affectedRows;
                    echo "  Updated USER_ID $userId: $name ($affectedRows records)\n";
                }
                oci_free_statement($updateStmt);
            } else {
                $notFound++;
            }
        }
        
        oci_commit($oracle);
        echo "\nOracle Summary:\n";
        echo "  Records updated: " . number_format($updated) . "\n";
        echo "  Users not found in USERINFO: $notFound\n";
    }
    
    oci_close($oracle);
}

// =====================================================
// 3. Update SQL Server CHECKINOUT - Missing Names (if applicable)
// =====================================================
echo "\n=== Checking SQL Server CHECKINOUT ===\n";

// Check if CHECKINOUT has a Name column
try {
    $stmt = $localDb->query("SELECT TOP 1 * FROM CHECKINOUT");
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($row && isset($row['Name'])) {
        echo "CHECKINOUT has Name column - updating missing names...\n";
        
        // Count missing
        $stmt = $localDb->query("SELECT COUNT(*) as cnt FROM CHECKINOUT WHERE Name IS NULL OR Name = ''");
        $missing = $stmt->fetch()['cnt'];
        echo "Records with missing names: " . number_format($missing) . "\n";
        
        if ($missing > 0) {
            // Update using JOIN with USERINFO
            $sql = "UPDATE c SET c.Name = u.Name 
                    FROM CHECKINOUT c 
                    INNER JOIN USERINFO u ON c.USERID = u.USERID 
                    WHERE (c.Name IS NULL OR c.Name = '') AND u.Name IS NOT NULL";
            $stmt = $localDb->exec($sql);
            echo "Updated records in CHECKINOUT\n";
        }
    } else {
        echo "CHECKINOUT does not have a Name column (names are looked up via USERID)\n";
    }
} catch (Exception $e) {
    echo "Note: " . $e->getMessage() . "\n";
}

// =====================================================
// 4. Update Latest CSV Export
// =====================================================
echo "\n=== Updating Latest CSV Export ===\n";

$exportDir = "C:\\Users\\USER\\Desktop\\Attendance";
$csvFiles = glob($exportDir . "\\zktime_attendance_*.csv");
usort($csvFiles, function($a, $b) { return filemtime($b) - filemtime($a); });

if (empty($csvFiles)) {
    echo "No CSV files found to update.\n";
} else {
    $csvFile = $csvFiles[0];
    echo "Updating: " . basename($csvFile) . "\n";
    
    // Read CSV
    $fp = fopen($csvFile, 'r');
    $header = fgetcsv($fp, 0, ',', '"', '\\');
    
    $rows = [];
    $updated = 0;
    $total = 0;
    
    while (($row = fgetcsv($fp, 0, ',', '"', '\\')) !== false) {
        $total++;
        
        // Check if name is missing (column 1 is usually name)
        if (count($row) >= 2 && (empty($row[1]) || $row[1] == ' ')) {
            $userId = $row[0];
            if (isset($userNames[$userId])) {
                $row[1] = $userNames[$userId];
                $updated++;
            }
        }
        
        $rows[] = $row;
    }
    fclose($fp);
    
    // Write back
    if ($updated > 0) {
        $fp = fopen($csvFile, 'w');
        fputcsv($fp, $header);
        foreach ($rows as $row) {
            fputcsv($fp, $row);
        }
        fclose($fp);
        echo "Updated $updated records with names (out of $total total)\n";
    } else {
        echo "No records needed name updates (all names present)\n";
    }
}

echo "\n=== Done ===\n";
echo "⚠️ ZKTime server was NOT touched (READ-ONLY)\n";
?>
