<?php
/**
 * Diagnostic Script for Attendance Recon
 */

error_reporting(E_ALL);
ini_set('display_errors', 1);

echo "<h1>🚀 Diagnostic Started</h1>";
echo "<b>PHP Version:</b> " . phpversion() . "<br>";
echo "<b>Current Directory:</b> " . __DIR__ . "<br>";

echo "<h2>📁 File Check</h2>";
$files = ['config.php', 'cross_validate_raw.php', 'cross_validate_app.php'];
foreach ($files as $f) {
    if (file_exists(__DIR__ . '/' . $f)) {
        echo "✅ Found: $f (" . number_format(filesize(__DIR__ . '/' . $f)) . " bytes)<br>";
    } else {
        echo "❌ MISSING: $f<br>";
    }
}

echo "<h2>⚙️ Connection Test</h2>";
if (file_exists(__DIR__ . '/../config.php')) {
    echo "Attempting to include config.php... ";
    try {
        require_once __DIR__ . '/../config.php';
        echo "✅ Success!<br>";
        
        echo "<b>Oracle Driver (oci8):</b> " . (extension_loaded('oci8') ? "✅ Loaded" : "❌ NOT LOADED") . "<br>";
        
        if (defined('ORACLE_HOST')) {
            echo "<b>Oracle Table:</b> " . ORACLE_TABLE . "<br>";
        }
    } catch (Throwable $e) {
        echo "❌ FAILED: " . $e->getMessage() . "<br>";
    }
} else {
    echo "Skipping connection test (config.php missing).<br>";
}

echo "<h2>✅ Test Finished</h2>";
?>
