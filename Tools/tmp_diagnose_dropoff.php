<?php
/**
 * Diagnose Server 23 Count dropoffs
 */
require_once __DIR__ . '/../config.php';

echo "--- Server 23 Count Diagnostics ---\n";

$connStr = "odbc:Driver={ODBC Driver 17 for SQL Server};Server=192.168.0.23\\SQLEXPRESS;Database=att2000SQL23;UID=sa;PWD=sa;";
$db23 = new PDO($connStr);

// 1. Unjoined Count
$sql1 = "SELECT COUNT(*) as CNT FROM checkinout WHERE CheckTime >= '2025-12-21' AND CheckTime < '2026-03-18'";
$stmt1 = $db23->query($sql1);
$row1 = $stmt1->fetch(PDO::FETCH_ASSOC);
echo "1. ABSOLUTE TOTAL LOGS (No filters): " . number_format($row1['CNT'] ?? 0) . "\n";

// 2. Machine Matched Count (Your query logic)
$sql2 = "
    SELECT COUNT(*) as CNT
    FROM checkinout c
    LEFT JOIN Machines m_num ON c.SENSORID = CAST(m_num.MachineNumber AS NVARCHAR(50))
    LEFT JOIN Machines m_id ON c.SENSORID = CAST(m_id.ID AS NVARCHAR(50))
    WHERE c.CheckTime >= '2025-12-21' AND c.CheckTime < '2026-03-18'
    AND (m_num.ID IS NOT NULL OR m_id.ID IS NOT NULL)
";
$stmt2 = $db23->query($sql2);
$row2 = $stmt2->fetch(PDO::FETCH_ASSOC);
echo "2. MACHINE-MATCHED LOGS: " . number_format($row2['CNT'] ?? 0) . "\n";

// 3. Find Unmatched Sensor IDs (If there is a gap)
if (($row1['CNT'] ?? 0) > ($row2['CNT'] ?? 0)) {
     echo "\n--- Unmatched Sensors --- \n";
     $sql3 = "
        SELECT DISTINCT c.SENSORID, COUNT(*) as CNT
        FROM checkinout c
        LEFT JOIN Machines m_num ON c.SENSORID = CAST(m_num.MachineNumber AS NVARCHAR(50))
        LEFT JOIN Machines m_id ON c.SENSORID = CAST(m_id.ID AS NVARCHAR(50))
        WHERE c.CheckTime >= '2025-12-21' AND c.CheckTime < '2026-03-18'
        AND m_num.ID IS NOT NULL AND m_id.ID IS NOT NULL
        GROUP BY c.SENSORID
     ";
     $stmt3 = $db23->query($sql3);
     while ($uRow = $stmt3->fetch(PDO::FETCH_ASSOC)) {
          echo "SensorID: " . ($uRow['SENSORID'] ?? 'NULL') . " | count: " . $uRow['CNT'] . "\n";
     }
}

?>
