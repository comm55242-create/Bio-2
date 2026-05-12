<?php
/**
 * Compare Server 23 Count vs Oracle Count for Verification
 */
require_once __DIR__ . '/../config.php';

echo "--- SYNC COMPLETENESS VERIFICATION ---\n";

// --- STEP 1: Connect to Oracle ---
$oraConn = getOracleConnection();
$sqlOra = "SELECT COUNT(*) AS CNT FROM " . ORACLE_TABLE;
$stmtOra = oci_parse($oraConn, $sqlOra);
oci_execute($stmtOra);
$rowOra = oci_fetch_assoc($stmtOra);
$oracleCount = $rowOra['CNT'] ?? 0;
echo "Oracle (" . ORACLE_TABLE . ") Count: " . number_format($oracleCount) . "\n";

// --- STEP 2: Connect to Server 23 ---
$connStr = "odbc:Driver={ODBC Driver 17 for SQL Server};Server=192.168.0.23\\SQLEXPRESS;Database=att2000SQL23;UID=sa;PWD=sa;";
$db23 = new PDO($connStr);
$sql23 = "
    SELECT COUNT(*) as CNT
    FROM userinfo u
    INNER JOIN checkinout c ON u.USERID = c.USERID
    LEFT JOIN Machines m_num ON c.SENSORID = CAST(m_num.MachineNumber AS NVARCHAR(50))
    LEFT JOIN Machines m_id ON c.SENSORID = CAST(m_id.ID AS NVARCHAR(50))
    WHERE c.CheckTime >= '2025-12-21' AND c.CheckTime < '2026-03-18'
    AND (m_num.ID IS NOT NULL OR m_id.ID IS NOT NULL)
";
$stmt23 = $db23->query($sql23);
$row23 = $stmt23->fetch(PDO::FETCH_ASSOC);
$s23Count = $row23['CNT'] ?? 0;

echo "Server 23 (Target Period) Count: " . number_format($s23Count) . "\n";

echo "\n--- RESULT ---\n";
if ($oracleCount == $s23Count && $s23Count > 0) {
    echo "✅ COMPLETE: Counts match exactly!\n";
} elseif ($oracleCount < $s23Count) {
    $percent = round(($oracleCount / $s23Count) * 100, 1);
    echo "⏳ IN PROGRESS: Oracle sync is at $percent% (" . number_format($oracleCount) . " / " . number_format($s23Count) . ")\n";
} else {
    echo "⚠️  MISMATCH OR IDLE state found. (Oracle is larger, maybe due to duplicates outside date window before truncate).\n";
}

oci_free_statement($stmtOra);
oci_close($oraConn);
?>
