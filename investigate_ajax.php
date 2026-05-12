<?php
/**
 * investigate_ajax.php
 * AJAX bridge for the Investigation feature (v2).
 * Executes investigate_user_backend.php and returns JSON.
 */

session_start();
if (!isset($_SESSION['user'])) {
    header('Content-Type: application/json');
    echo json_encode(['error' => 'Session expired. Please log in.']);
    exit;
}

header('Content-Type: application/json');

// Get and sanitize inputs
$user   = trim($_POST['inv_user'] ?? '');
$source = trim($_POST['inv_source'] ?? '');
$device = trim($_POST['inv_device'] ?? '');
$from   = trim($_POST['inv_from'] ?? '');
$to     = trim($_POST['inv_to'] ?? '');

if (empty($user)) {
    echo json_encode(['error' => 'User Name/ID is required.']);
    exit;
}

// Build the shell command
$script = __DIR__ . DIRECTORY_SEPARATOR . 'investigate_user_backend.php';

// Escape arguments for shell safety
$cmd = "php " . escapeshellarg($script) . " --user " . escapeshellarg($user) . " --source " . escapeshellarg($source);

// Only include device if the source requires it OR if it's explicitly selected
if (!empty($device)) {
    $cmd .= " --device " . escapeshellarg($device);
}
if (!empty($from)) {
    $cmd .= " --from " . escapeshellarg($from);
}
if (!empty($to)) {
    $cmd .= " --to " . escapeshellarg($to);
}

$cmd .= " --json 2>&1";

// Execute
$output = shell_exec($cmd);

// Extract JSON part of output
$jsonStart = strpos($output, '{');
if ($jsonStart !== false) {
    $jsonContent = substr($output, $jsonStart);
    $data = json_decode($jsonContent, true);
    if ($data) {
        echo $jsonContent;
        exit;
    }
}

echo json_encode(['error' => 'Fail: No JSON returned from backend.', 'raw' => substr($output, 0, 1000)]);
?>
