<?php
$dsn = "odbc:Driver={ODBC Driver 17 for SQL Server};Server=.;Database=CrossChex_Att;Trusted_Connection=yes;";
try {
    $conn = new PDO($dsn);
    $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $stmt = $conn->query("SELECT TOP 1 * FROM USERINFO");
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($row) {
        print_r(array_keys($row));
    } else {
        echo "Table is empty, checking columns via schema...\n";
        $stmt = $conn->query("SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_NAME = 'USERINFO'");
        while ($col = $stmt->fetchColumn()) {
            echo $col . "\n";
        }
    }
} catch (Exception $e) {
    echo "Error: " . $e->getMessage();
}
