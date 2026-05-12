<?php
/**
 * view_logs.php
 * 
 * Securely reads the backend debug log.
 */
require_once __DIR__ . '/config.php';

header('Content-Type: application/json');

$logFile = __DIR__ . '/logs/backend.log';

if (!file_exists($logFile)) {
    echo json_encode(['log' => 'No log entries yet. Check if investigate_user_backend.php has run.', 'exists' => false]);
    exit;
}

// Read last 100 lines
$lines = file($logFile);
$lastLines = array_slice($lines, -100);

echo json_encode([
    'log' => implode("", array_reverse($lastLines)), 
    'exists' => true,
    'path' => $logFile,
    'size' => filesize($logFile)
]);
