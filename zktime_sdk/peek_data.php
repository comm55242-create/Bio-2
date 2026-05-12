<?php
$dsn = "odbc:Driver={ODBC Driver 17 for SQL Server};Server=.;Database=CrossChex_Att;Trusted_Connection=yes;";
try {
    $conn = new PDO($dsn);
    $stmt = $conn->query("SELECT TOP 5 USERID, Name, Badgenumber FROM USERINFO");
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    print_r($rows);
} catch (Exception $e) {
    echo "Error: " . $e->getMessage();
}
