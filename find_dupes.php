<?php
require_once __DIR__ . '/config.php';

function getRemoteConnectionLocal() {
    try {
        $connStr = "odbc:Driver={ODBC Driver 17 for SQL Server};Server=" . S23_SERVER . ";Database=" . S23_DB . ";UID=" . S23_USER . ";PWD=" . S23_PASS . ";";
        $conn = new PDO($connStr);
        $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        return $conn;
    } catch (Exception $e) {
        die("Connection failed: " . $e->getMessage());
    }
}

$conn = getRemoteConnectionLocal();
$sql = "SELECT MachineNumber, COUNT(*) as count FROM Machines GROUP BY MachineNumber HAVING COUNT(*) > 1";
$stmt = $conn->query($sql);
$duplicates = $stmt->fetchAll(PDO::FETCH_ASSOC);

echo "Duplicate Machine Numbers in S23:\n";
print_r($duplicates);

$sql2 = "SELECT ID, MachineNumber, MachineAlias, IP FROM Machines ORDER BY MachineNumber";
$stmt2 = $conn->query($sql2);
$all = $stmt2->fetchAll(PDO::FETCH_ASSOC);
echo "\nTotal rows fetched: " . count($all) . "\n";
