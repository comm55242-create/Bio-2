<?php
/**
 * inspect_server23_alias.php
 */

define('REMOTE_SERVER', '192.168.0.23\\SQLEXPRESS');
define('REMOTE_DB', 'att2000SQL23');
define('REMOTE_USER', 'sa');
define('REMOTE_PASS', 'sa');

$out = "Checking MachineAlias on Server 23...\n";

try {
    $connStr = "odbc:Driver={ODBC Driver 17 for SQL Server};Server=" . REMOTE_SERVER . ";Database=" . REMOTE_DB . ";UID=" . REMOTE_USER . ";PWD=" . REMOTE_PASS . ";";
    $db = new PDO($connStr);
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    $sql = "SELECT DISTINCT MachineAlias FROM Machines ORDER BY MachineAlias";
    $stmt = $db->query($sql);
    
    $aliases = [];
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $aliases[] = trim($row['MachineAlias']);
    }

    $out .= "Total Aliases: " . count($aliases) . "\n";
    $out .= "Sample: " . implode(', ', array_slice($aliases, 0, 10)) . "\n";
    
    // Check specific spreadsheet values
    $targets = ['MM2', 'MM1', 'KCS', 'CENTURY', 'SPN2'];
    $out .= "\nChecking Specific Spreadsheet Values:\n";
    foreach ($targets as $t) {
        $found = false;
        foreach ($aliases as $a) {
             if (strcasecmp($a, $t) === 0) {
                 $out .= "Found '$t' as '$a'\n";
                 $found = true;
             }
        }
        if (!$found) $out .= "Not Found: '$t'\n";
    }

} catch (Exception $e) {
    $out .= "Error: " . $e->getMessage() . "\n";
}

file_put_contents(__DIR__ . '/tmp_inspect_s23_alias_output.txt', $out);
echo "Done! check tmp_inspect_s23_alias_output.txt\n";
?>
