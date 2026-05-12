<?php
/**
 * cross_validate_ajax.php
 * 
 * AJAX endpoint for cross-validation.
 * Handles file upload, runs comparison, returns JSON results.
 */

require_once __DIR__ . '/configApp.php';
set_time_limit(0);
ini_set('memory_limit', '2G');
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['error' => 'POST required']);
    exit(1);
}

if (!isset($_FILES['file_a']) || !isset($_FILES['file_b'])) {
    echo json_encode(['error' => 'Both files (file_a, file_b) are required.']);
    exit(1);
}

if ($_FILES['file_a']['error'] !== UPLOAD_ERR_OK || $_FILES['file_b']['error'] !== UPLOAD_ERR_OK) {
    echo json_encode(['error' => "Upload failed. Check post_max_size (currently " . ini_get('post_max_size') . ")."]);
    exit(1);
}

$uploadDir = __DIR__ . DIRECTORY_SEPARATOR . 'uploads';
if (!is_dir($uploadDir)) @mkdir($uploadDir, 0777, true);

$pathA = $uploadDir . DIRECTORY_SEPARATOR . 'temp_a_' . time() . '.csv';
$pathB = $uploadDir . DIRECTORY_SEPARATOR . 'temp_b_' . time() . '.csv';
move_uploaded_file($_FILES['file_a']['tmp_name'], $pathA);
move_uploaded_file($_FILES['file_b']['tmp_name'], $pathB);

// Count records in each file for progress info
$countA = max(0, count(file($pathA)) - 1);
$countB = max(0, count(file($pathB)) - 1);

// Run the comparison script
$script = __DIR__ . DIRECTORY_SEPARATOR . 'cross_validate_raw.php';
$phpBin = PHP_BINARY ?: 'php';
$cmd = "\"$phpBin\" \"$script\" \"$pathA\" \"$pathB\" --json 2>&1";
$output = shell_exec($cmd);

// Cleanup temp files
if (file_exists($pathA)) @unlink($pathA);
if (file_exists($pathB)) @unlink($pathB);

// Extract JSON
$jsonStart = strpos($output, '{"');
if ($jsonStart !== false) {
    $jsonStr = substr($output, $jsonStart);
    $result = json_decode($jsonStr, true);
    if ($result) {
        $result['file_a_records'] = $countA;
        $result['file_b_records'] = $countB;
        echo json_encode($result);
    } else {
        echo json_encode(['error' => 'Failed to parse result. Raw: ' . substr($jsonStr, 0, 500)]);
    }
} else {
    echo json_encode(['error' => 'No JSON output. Raw: ' . substr($output ?? '', 0, 500)]);
}
