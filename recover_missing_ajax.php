<?php
/**
 * recover_missing_ajax.php
 * 
 * AJAX endpoint for recovery operations.
 * Calls recover_missing_backend.php via CLI and returns JSON.
 */

set_time_limit(0);   // Searching thousands of records can take 10+ minutes
ini_set('memory_limit', '1G');
header('Content-Type: application/json');

$action = $_GET['action'] ?? 'search';
$source = $_GET['source'] ?? 'server20';

// Sanitize
$action = preg_replace('/[^a-z]/', '', $action);
$source = preg_replace('/[^a-z0-9]/', '', $source);

$phpBin = PHP_BINARY ?: 'php';
$script = __DIR__ . DIRECTORY_SEPARATOR . 'recover_missing_backend.php';

$cmd = "\"$phpBin\" -d max_execution_time=0 \"$script\" --action $action --source $source --json 2>&1";

$output = shell_exec($cmd);

// Extract JSON from output (skip PHP warnings that appear before it)
$jsonStart = false;
// Try to find a JSON object
$pos = strpos($output, '{"');
if ($pos !== false) $jsonStart = $pos;
// Or a JSON array
if ($jsonStart === false) {
    $pos = strpos($output, '[{');
    if ($pos !== false) $jsonStart = $pos;
}

if ($jsonStart !== false) {
    $jsonStr = substr($output, $jsonStart);
    // Validate it's proper JSON
    $decoded = json_decode($jsonStr, true);
    if ($decoded !== null) {
        echo $jsonStr;
    } else {
        echo json_encode(['error' => 'Invalid JSON in backend output. Raw: ' . substr($jsonStr, 0, 300)]);
    }
} else {
    // Check if the output contains a fatal error
    if (stripos($output, 'Fatal error') !== false) {
        preg_match('/Fatal error:(.+?)(?:in |$)/i', $output, $m);
        $msg = isset($m[1]) ? trim($m[1]) : 'Unknown fatal error';
        echo json_encode(['error' => 'PHP Fatal: ' . $msg]);
    } else {
        echo json_encode(['error' => 'Backend script returned no JSON. Output: ' . substr($output ?? '', 0, 500)]);
    }
}
