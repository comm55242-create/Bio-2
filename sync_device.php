<?php
/**
 * sync_device.php
 * 
 * Targeted Device Sync — Connect to specific devices and pull records to Oracle.
 * Follows the same pipeline process (Steps 1-4) but skips report generation.
 * 
 * Usage:
 *   php sync_device.php IT
 *   php sync_device.php IT GF CWH1
 *   php sync_device.php "CWH-CAS" "CWH2-CAS"
 */

require_once __DIR__ . '/config.php';

// ============================================================
// PARSE ARGUMENTS
// ============================================================
if ($argc < 2) {
    echo "\n";
    echo "  ╔══════════════════════════════════════════════════╗\n";
    echo "  ║   TARGETED DEVICE SYNC                          ║\n";
    echo "  ║   Pull records from specific ZKTeco devices      ║\n";
    echo "  ╚══════════════════════════════════════════════════╝\n\n";
    echo "  Usage:  php sync_device.php <DEVICE1> [DEVICE2] [DEVICE3] ...\n\n";
    echo "  Examples:\n";
    echo "    php sync_device.php IT\n";
    echo "    php sync_device.php IT GF CWH1\n";
    echo "    php sync_device.php \"CWH-CAS\" \"CWH2-CAS\"\n\n";
    exit(1);
}

$targetDevices = [];
for ($i = 1; $i < $argc; $i++) {
    $targetDevices[] = strtoupper(trim($argv[$i]));
}

$startTime = microtime(true);
$timestamp = date('Y-m-d H:i:s');

echo "\n";
echo "========================================\n";
echo " TARGETED DEVICE SYNC\n";
echo " Time: $timestamp\n";
echo " Targets: " . implode(', ', $targetDevices) . "\n";
echo "========================================\n\n";
writeLog("TARGETED SYNC START: Devices=[" . implode(', ', $targetDevices) . "]", 'INFO');

// ============================================================
// STEP 1: Verify Oracle Connection
// ============================================================
echo "[Step 1/3] Verifying Oracle Connection...\n";
$ora = getOracleConnection();
if (!$ora) {
    echo "  ✘ CRITICAL: Cannot connect to Oracle. Pipeline aborted.\n";
    writeLog("TARGETED SYNC ABORT: Oracle connection failed", 'ERROR');
    exit(1);
}
echo "  ✔ Oracle connected. Database: PROTECTED\n";
oci_close($ora);

// ============================================================
// STEP 2: Resolve Device IPs from Oracle
// ============================================================
echo "[Step 2/3] Resolving device addresses...\n";
$ora = getOracleConnection();
$sql = "SELECT DEVICE_NO, NAME, IP_ADDRESS, PORT FROM DEVICES WHERE STATUS != 'Retired'";
$stmt = oci_parse($ora, $sql);
oci_execute($stmt);

$allDevices = [];
while ($row = oci_fetch_assoc($stmt)) {
    $allDevices[strtoupper(trim($row['NAME']))] = [
        'no' => $row['DEVICE_NO'],
        'ip' => $row['IP_ADDRESS'],
        'port' => $row['PORT'] ?: 4370
    ];
}
oci_free_statement($stmt);
oci_close($ora);

// Match requested devices
$matched = [];
$notFound = [];
foreach ($targetDevices as $name) {
    if (isset($allDevices[$name])) {
        $matched[$name] = $allDevices[$name];
        echo "  ✔ $name → " . $allDevices[$name]['ip'] . " (DeviceNo=" . $allDevices[$name]['no'] . ")\n";
    } else {
        $notFound[] = $name;
        echo "  ✘ $name → NOT FOUND in Oracle DEVICES table\n";
    }
}

if (empty($matched)) {
    echo "\n  ✘ No valid devices found. Aborting.\n\n";
    echo "  Available devices: " . implode(', ', array_keys($allDevices)) . "\n\n";
    writeLog("TARGETED SYNC ABORT: No matching devices found for [" . implode(', ', $targetDevices) . "]", 'ERROR');
    exit(1);
}

if (!empty($notFound)) {
    echo "\n  ⚠ Skipping unknown devices: " . implode(', ', $notFound) . "\n";
}

// ============================================================
// STEP 3: Connect & Sync Each Device via Python
// ============================================================
echo "\n[Step 3/3] Syncing " . count($matched) . " device(s) to Oracle...\n\n";

$pythonExe = PYTHON_EXECUTABLE;
$syncScript = __DIR__ . DIRECTORY_SEPARATOR . 'export_device_data_to_oracle.py';

// Build device filter list for the Python script
$deviceFilter = implode(',', array_keys($matched));

// We pass the device names as a CLI argument to Python
$cmd = "\"$pythonExe\" \"$syncScript\" --devices \"$deviceFilter\" 2>&1";

$handle = popen($cmd, 'r');
$syncOutput = '';
if ($handle) {
    while (!feof($handle)) {
        $line = fgets($handle);
        if ($line !== false) {
            echo "  " . trim($line) . "\n";
            $syncOutput .= $line;
            writeLog("[TargetSync] " . trim($line), 'DEBUG');
        }
    }
    $exitCode = pclose($handle);
} else {
    echo "  ✘ Failed to execute Python sync script.\n";
    $exitCode = -1;
}

// ============================================================
// SUMMARY
// ============================================================
$duration = round(microtime(true) - $startTime, 2);

echo "\n========================================\n";
echo " SYNC COMPLETE\n";
echo " Duration: {$duration}s\n";
echo " Devices: " . count($matched) . " targeted\n";
echo " Status:  " . ($exitCode === 0 ? "✔ SUCCESS" : "⚠ CHECK LOGS") . "\n";
echo "========================================\n\n";

writeLog("TARGETED SYNC COMPLETE: Devices=[" . implode(', ', array_keys($matched)) . "] Duration={$duration}s", 'INFO');
