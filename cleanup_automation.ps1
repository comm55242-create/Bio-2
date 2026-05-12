# PowerShell Cleanup Script for Attendance Automation
# Moves obsolete files and debug scripts to the _archive folder

$archiveDir = "C:\xampp\htdocs\Automation\_archive"
if (!(Test-Path $archiveDir)) {
    New-Item -ItemType Directory -Path $archiveDir
}

# Define files to KEEP (Main Pipeline & Core Tools)
$keepFiles = @(
    "run_pipeline.php",
    "run_pipeline.bat",
    "config.php",
    "config.py",
    "export_device_data_to_csv.py",
    "sync_devices_to_oracle.php",
    "export_zkserver_to_csv.php",
    "oracle_sync.php",
    "verify_full_integrity.php",
    "export_range_with_badges_v2.php",
    "reset_attendance_data.php",
    "dump_server23_to_oracle.php",
    "repair_checksums.php",
    "fetch_missing_users_direct.py",
    "inject_found_data.php",
    "compare_csv_files.php",
    "compare_and_report_missing.py",
    "export_device_split.php",
    "generate_previous_report.php",
    "export_csv_by_device.php",
    "README.md"
)

# Get all files in the directory (excluding subdirectories)
$files = Get-ChildItem -Path "C:\xampp\htdocs\Automation" -File

$moveCount = 0
foreach ($file in $files) {
    if ($keepFiles -notcontains $file.Name -and $file.Name -ne "cleanup_automation.ps1") {
        # Move to archive
        $target = Join-Path $archiveDir $file.Name
        # If file exists in archive already, rename it with a timestamp
        if (Test-Path $target) {
            $timestamp = Get-Date -Format "yyyyMMdd_HHmmss"
            $newName = $file.BaseName + "_" + $timestamp + $file.Extension
            $target = Join-Path $archiveDir $newName
        }
        
        Write-Host "Archiving: $($file.Name)"
        Move-Item -Path $file.FullName -Destination $target -Force
        $moveCount++
    }
}

Write-Host "`n✅ Done! Moved $moveCount files to $archiveDir."
