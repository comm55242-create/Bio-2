<?php
require_once __DIR__ . '/../config.php';
echo "Waiting for Turbo Sync to complete...\n";
while (true) {
    // Check if sync_manager_csv_to_oracle_turbo.php is running
    $cmd = 'wmic process where "commandline like \'%sync_manager_csv_to_oracle_turbo.php%\' and name=\'php.exe\'" get commandline';
    $output = shell_exec($cmd);
    if (strpos($output, 'sync_manager_csv_to_oracle_turbo.php') === false) {
        break; // Process finished
    }
    sleep(10);
    echo ".";
}
echo "\nSync completed. Exporting final database state for comparison...\n";

// Run the export (suppressing deprecation warnings)
$exportCmd = 'php -d error_reporting="E_ALL & ~E_DEPRECATED & ~E_WARNING" "' . __DIR__ . '/export_range_with_badges.php" "2026-01-21" "2026-02-20" > NUL 2>&1';
shell_exec($exportCmd);

echo "Export completed. Running comparison...\n";
// Run the comparison
$compareCmd = 'php "' . __DIR__ . '/compare_csv_files.php" "' . __DIR__ . '/ALL.csv" "C:\Users\Administrator\Desktop\Attendance\ATTENDANCE_RANGE_BADGES_2026-01-21_to_2026-02-20.csv" > "' . __DIR__ . '/final_check.txt"';
shell_exec($compareCmd);

echo "Done! Report saved to final_check.txt\n";
?>
