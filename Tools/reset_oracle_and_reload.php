<?php
/**
 * RESET Oracle Data and Reload from CSV
 * Usage: php reset_oracle_and_reload.php "Path\To\File.csv"
 */

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/oracle_sync.php';

if (php_sapi_name() !== 'cli') {
    die("CLI only.");
}

global $argv;
if (!isset($argv[1])) {
    die("\nUsage: php reset_oracle_and_reload.php \"C:\\Path\\To\\File.csv\"\n\n⚠️  WARNING: THIS WILL DELETE ALL DATA IN ORACLE TABLE '" . ORACLE_TABLE . "'!\n");
}

$csvFile = $argv[1];
if (!file_exists($csvFile)) {
    die("Error: File not found: $csvFile\n");
}

echo "\n!!! DANGER !!!\n";
echo "You are about to TRUNCATE (WIPE) table: " . ORACLE_TABLE . "\n";
echo "And reload records from: " . basename($csvFile) . "\n";
echo "Type 'YES' to continue: ";
$handle = fopen ("php://stdin","r");
$line = fgets($handle);
if(trim($line) != 'YES'){
    echo "Aborted.\n";
    exit;
}

// 1. Truncate
$conn = getOracleConnection();
if (!$conn) die("DB Connection Failed.\n");

echo "\n1. Truncating Table... ";
$sql = "TRUNCATE TABLE " . ORACLE_TABLE;
$stmt = oci_parse($conn, $sql);
if (oci_execute($stmt)) {
    echo "Done.\n";
} else {
    $e = oci_error($stmt);
    die("Failed: " . $e['message'] . "\n");
}
oci_close($conn);

// 2. Reload
echo "2. Reloading Data (This may take a moment)...\n";
$summary = syncToOracle($csvFile);

echo "\n=== RELOAD COMPLETE ===\n";
echo "Inserted: " . $summary['inserted'] . "\n";
echo "Skipped:  " . $summary['skipped'] . "\n";
echo "Errors:   " . $summary['errors'] . "\n";
?>
