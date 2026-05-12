<?php
require_once __DIR__ . '/config.php';
$csvFile = __DIR__ . '/missing_users.csv';
$handle = fopen($csvFile, "r");
fgetcsv($handle, 0, ",", '"', "\\"); // Skip header
while (($row = fgetcsv($handle, 0, ",", '"', "\\")) !== false) {
    if (trim($row[3]) === 'Pipeline') {
        $id = trim($row[0]);
        $time = trim($row[2]);
        echo "TESTING RECORD: ID=[$id], TIME=[$time]\n";
        
        $conn = getOracleConnection();
        $sql = "SELECT COUNT(*) as CNT FROM ATTENDANCE_LOG WHERE USER_ID = :id AND CHECK_TIME = TO_DATE(:tm, 'YYYY-MM-DD HH24:MI:SS')";
        $stmt = oci_parse($conn, $sql);
        oci_bind_by_name($stmt, ':id', $id);
        oci_bind_by_name($stmt, ':tm', $time);
        oci_execute($stmt);
        $res = oci_fetch_assoc($stmt);
        echo "MATCH FOUND? " . ($res['CNT'] > 0 ? "YES" : "NO") . " (Count: " . $res['CNT'] . ")\n";
        
        // Let's see what's close to it
        $dateOnly = substr($time, 0, 10);
        $sql2 = "SELECT USER_ID, TO_CHAR(CHECK_TIME, 'YYYY-MM-DD HH24:MI:SS') as CTIME FROM ATTENDANCE_LOG 
                 WHERE USER_ID = :id AND CHECK_TIME >= TO_DATE(:d1, 'YYYY-MM-DD') AND CHECK_TIME < TO_DATE(:d2, 'YYYY-MM-DD') + 1";
        $stmt2 = oci_parse($conn, $sql2);
        oci_bind_by_name($stmt2, ':id', $id);
        oci_bind_by_name($stmt2, ':d1', $dateOnly);
        oci_bind_by_name($stmt2, ':d2', $dateOnly);
        oci_execute($stmt2);
        echo "SURROUNDING RECORDS FOR USER $id ON $dateOnly:\n";
        while ($r2 = oci_fetch_assoc($stmt2)) {
            echo "  -> [" . $r2['CTIME'] . "]\n";
        }
        break;
    }
}
fclose($handle);
?>
