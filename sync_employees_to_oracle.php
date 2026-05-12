<?php
/**
 * sync_employees_to_oracle.php
 * Purpose: Syncs employee Names from Server 23 (USERINFO) to Oracle (EMPLOYEES).
 * Server 23 is READ-ONLY. Mapping is cached in Oracle for fast attendance processing.
 */

require_once __DIR__ . '/config.php';

function syncEmployees() {
    $results = [
        'success' => false,
        'synced' => 0,
        'message' => ''
    ];

    try {
        // 1. Connect to Server 23 (SQL Server)
        $s23 = getS23Connection();
        if (!$s23) throw new Exception("Could not connect to Server 23");

        // 2. Connect to Oracle
        $ora = getOracleConnection();
        if (!$ora) throw new Exception("Could not connect to Oracle");

        // 3. Fetch Employees from S23
        $sqlS23 = "SELECT Badgenumber, Name FROM USERINFO WHERE Badgenumber IS NOT NULL";
        $stmtS23 = $s23->query($sqlS23);
        
        $count = 0;

        // 4. Merge into Oracle EMPLOYEES
        $mergeSql = "
            MERGE INTO EMPLOYEES e
            USING (SELECT :badge AS badge, :name AS name FROM dual) s
            ON (e.BADGENUMBER = s.badge)
            WHEN MATCHED THEN
                UPDATE SET e.NAME = s.name
                WHERE e.NAME <> s.name
            WHEN NOT MATCHED THEN
                INSERT (BADGENUMBER, NAME) VALUES (s.badge, s.name)
        ";
        
        $stmtOra = oci_parse($ora, $mergeSql);

        while ($row = $stmtS23->fetch(PDO::FETCH_ASSOC)) {
            $badge = trim($row['Badgenumber']);
            $name = trim($row['Name']);
            
            if (empty($badge)) continue;

            oci_bind_by_name($stmtOra, ":badge", $badge);
            oci_bind_by_name($stmtOra, ":name", $name);
            
            if (oci_execute($stmtOra, OCI_NO_AUTO_COMMIT)) {
                $count++;
            }
            
            if ($count % 500 == 0) {
                oci_commit($ora);
            }
        }

        oci_commit($ora);
        
        $results['success'] = true;
        $results['synced'] = $count;
        $results['message'] = "Successfully synced $count employees to Oracle.";

        oci_close($ora);

    } catch (Exception $e) {
        $results['message'] = $e->getMessage();
        writeLog("Employee Sync Error: " . $e->getMessage(), 'ERROR');
    }

    return $results;
}

// Run logic
if (basename(__FILE__) === basename($_SERVER['PHP_SELF'] ?? $_SERVER['SCRIPT_FILENAME'] ?? '')) {
    if (php_sapi_name() !== 'cli') {
        header('Content-Type: application/json');
    }
    
    $res = syncEmployees();
    
    if (php_sapi_name() === 'cli') {
        echo "[" . date('Y-m-d H:i:s') . "] " . ($res['success'] ? "SUCCESS: " : "ERROR: ") . $res['message'] . "\n";
    } else {
        echo json_encode($res, JSON_PRETTY_PRINT);
    }
}
?>
