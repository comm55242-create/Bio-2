<?php
/**
 * inspect_server23_user.php
 */

define('REMOTE_SERVER', '192.168.0.23\\SQLEXPRESS');
define('REMOTE_DB', 'att2000SQL23');
define('REMOTE_USER', 'sa');
define('REMOTE_PASS', 'sa');

$out = "Checking Users on Server 23...\n";

try {
    $connStr = "odbc:Driver={ODBC Driver 17 for SQL Server};Server=" . REMOTE_SERVER . ";Database=" . REMOTE_DB . ";UID=" . REMOTE_USER . ";PWD=" . REMOTE_PASS . ";";
    $db = new PDO($connStr);
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    $uids = ['5870', '5871', '5873', '5891'];
    
    foreach ($uids as $uid) {
        $sql = "SELECT Name, Badgenumber FROM userinfo WHERE Badgenumber = :uid";
        $stmt = $db->prepare($sql);
        $stmt->execute([':uid' => $uid]);
        if ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $out .= "Found $uid: Name='{$row['Name']}' | Badgenumber='{$row['Badgenumber']}'\n";
        } else {
            $out .= "NOT Found: $uid\n";
        }
    }

} catch (Exception $e) {
    $out .= "Error: " . $e->getMessage() . "\n";
}

file_put_contents(__DIR__ . '/tmp_inspect_s23_user_output.txt', $out);
echo "Done! check tmp_inspect_s23_user_output.txt\n";
?>
