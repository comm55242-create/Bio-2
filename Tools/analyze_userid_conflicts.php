<?php
/**
 * analyze_userid_conflicts.php
 * 
 * Finds users (NAME) who have records with multiple different USER_IDs.
 * This identifies mixed data (Badge ID vs Database ID).
 */
require_once __DIR__ . '/../config.php';

$conn = getOracleConnection();
if (!$conn) die("DB Connection failed");

echo "Analyzing USER_ID conflicts in ATTENDANCE_LOG...\n\n";

$sql = "SELECT NAME, COUNT(DISTINCT USER_ID) as id_count 
        FROM ATTENDANCE_LOG
        GROUP BY NAME
        HAVING COUNT(DISTINCT USER_ID) > 1
        ORDER BY id_count DESC, NAME";

$stmt = oci_parse($conn, $sql);
oci_execute($stmt);

$conflicts = [];
while ($row = oci_fetch_assoc($stmt)) {
    $conflicts[] = $row;
}

echo "Found " . count($conflicts) . " users with multiple UserIDs.\n\n";

if (count($conflicts) > 0) {
    echo str_pad("NAME", 30) . " | " . str_pad("USER_IDs Found", 50) . "\n";
    echo str_repeat("-", 85) . "\n";

    foreach ($conflicts as $row) {
        $name = $row['NAME'];
        
        // Get the specific UserIDs for this user
        $idSql = "SELECT DISTINCT USER_ID, COUNT(*) as rec_count 
                  FROM ATTENDANCE_LOG 
                  WHERE NAME = :name 
                  GROUP BY USER_ID 
                  ORDER BY rec_count DESC";
        $idStmt = oci_parse($conn, $idSql);
        oci_bind_by_name($idStmt, ':name', $name);
        oci_execute($idStmt);
        
        $details = [];
        while ($idRow = oci_fetch_assoc($idStmt)) {
            $details[] = $idRow['USER_ID'] . " (" . $idRow['REC_COUNT'] . " recs)";
        }
        
        echo str_pad($name, 30) . " | " . implode(", ", $details) . "\n";
    }
}
?>
