<?php
$script = __DIR__ . DIRECTORY_SEPARATOR . 'test_python_basic.py';
$pythonExe = 'python'; // Or full path if known
$cmd = "\"$pythonExe\" -u \"$script\" 2>&1";

echo "Executing: $cmd\n";
echo "----------------------------------------\n";

$handle = popen($cmd, 'r');
if ($handle) {
    while (!feof($handle)) {
        $line = fgets($handle);
        if ($line !== false) {
            echo "STDOUT: " . trim($line) . "\n";
        }
    }
    $ret = pclose($handle);
    echo "Return Code: $ret\n";
} else {
    echo "Failed to popen.\n";
}
echo "----------------------------------------\n";
?>
