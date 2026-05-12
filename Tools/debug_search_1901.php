<?php
require_once __DIR__ . '/../config.php';
define('S23_SERVER', '192.168.0.23\\SQLEXPRESS');
define('S23_DB', 'att2000SQL23');
define('S23_USER', 'sa');
define('S23_PASS', 'sa');

$connStr = "odbc:Driver={ODBC Driver 17 for SQL Server};Server=" . S23_SERVER . ";Database=" . S23_DB . ";UID=" . S23_USER . ";PWD=" . S23_PASS . ";";
$db23 = new PDO($connStr);
$db23->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

echo "Searching for value 1901 in all tables...\n";
$tables = $db23->query("SELECT table_name FROM information_schema.tables WHERE table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_COLUMN);

foreach ($tables as $table) {
    if (in_array($table, ['CHECKINOUT', 'EmOpLog', 'SystemLog', 'ServerLog'])) continue; 
    
    $cols = $db23->query("SELECT column_name FROM information_schema.columns WHERE table_name = '$table' AND data_type IN ('int', 'smallint', 'bigint', 'varchar', 'nvarchar')")->fetchAll(PDO::FETCH_COLUMN);
    
    if (empty($cols)) continue;
    
    $where = [];
    foreach ($cols as $col) {
        $where[] = "CAST([$col] AS NVARCHAR(MAX)) = '1901'";
    }
    
    $sql = "SELECT COUNT(*) as cnt FROM [$table] WHERE " . implode(" OR ", $where);
    try {
        $cnt = $db23->query($sql)->fetch()['cnt'];
        if ($cnt > 0) {
            echo "Found 1901 in Table: $table\n";
            $sample = $db23->query("SELECT TOP 1 * FROM [$table] WHERE " . implode(" OR ", $where))->fetch(PDO::FETCH_ASSOC);
            print_r($sample);
            echo "-------------------\n";
        }
    } catch (Exception $e) {
        // Skip tables with issues
    }
}
echo "Search complete.\n";
