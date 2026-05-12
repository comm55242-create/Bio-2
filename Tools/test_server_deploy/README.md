# Attendance Pipeline & Automation Manual

## Deployment Protocol (CRITICAL)

**ALWAYS** push changes to the Shared Folder first. The Test Server pulls from here.

1.  **Local Work**: Edit files in `C:\Users\USER\Workspaces\htdocs\bio-2\automation`
2.  **Push to Share**: Run `robocopy` to `\\192.168.0.24\it-software\IT DEV DAVID\automation`
3.  **Pull to Test Server**: Run `xcopy` from Share to `C:\xampp\htdocs\Automation`

## Overview

This automation pipeline handles:

1.  **Syncing**: Fetching data from ZKTime Devices (Python) and ZKServer (SQL).
2.  **Exporting**: Creating CSVs for transfer.
3.  **Oracle Sync**: Inserting data into the `ATTENDANCE_LOG` table.
4.  **Verification**: Ensuring 100% data integrity between CSV and Database.

---

## 1. Core Scripts (The Pipeline)

These scripts run automatically via `run_pipeline.php`.

- **`run_pipeline.php`**: The Master Controller. Runs Step 1-5.
- **`oracle_sync.php`**: Inserts data into Oracle.
  - _Features_: Duplicate Check (Checksums), ISO Date Format (`YYYY-MM-DD`).
- **`verify_full_integrity.php`**: Validates data at the end of every run.
  - _Success Criterion_: 0 Missing Records.

## 2. Reporting Tools (Manual Run)

Run these commands when you need specific reports.

### Anomaly Report (Mismatches & Bad Names)

Generates a CSV listing names that differ from the DB or are invalid (numeric < 7 digits).

```cmd
php C:\xampp\htdocs\Automation\export_anomalies.php
```

- **Input**: Latest CSV in `Desktop\Attendance`.
- **Output**: `Anomalies_Report_YYYY-MM-DD.csv` in Automation folder.

---

## 3. Maintenance & Emergency Scripts

These scripts saved the project during deployment and should be kept safe.

### A. DB Health Check (Status Doctor)

Run this anytime to verify the database is clean (Count, Duplicates, Nulls).

```cmd
php C:\xampp\htdocs\Automation\check_db_health.php
```

### B. Clean Duplicates (Fast Method)

If the database ever gets bloated (e.g. millions of duplicates), runs this. It uses a "Create Table As Select" strategy to clean millions of rows in seconds.

```cmd
php C:\xampp\htdocs\Automation\fast_clean_duplicates.php
```

### B. Fix "Tablespace Full" (ORA-01653)

If Oracle runs out of storage space, run this. It auto-extends the `SYSTEM` tablespace datafiles.

```cmd
php C:\xampp\htdocs\Automation\fix_tablespace.php
```

### C. Restore from Temp

If `fast_clean_duplicates.php` ever fails midway (e.g. truncates but fails to restore due to schema change), run this to recover data from `ATT_CLEAN_TEMP`.

```cmd
php C:\xampp\htdocs\Automation\restore_from_temp.php
```

---

### C. Data Reconciliation (Comparison Tool)

**File:** `compare_csv_files.php`

- **Purpose:** Compares the Pipeline CSV against the Manager's Report CSV.
- **Usage:** `php compare_csv_files.php "ManagerFile.csv" "PipelineFile.csv"`
- **Output:** Shows count differences and daily breakdown.

---

## 4. Deployment Instructions (Test Server)

To update the server with the latest code from the Shared Folder (`\\192.168.0.24\it-software\...`).

**Copy All Critical Files:**

```cmd
copy "\\192.168.0.24\it-software\IT DEV DAVID\automation\run_pipeline.php" "C:\xampp\htdocs\Automation\" /Y
copy "\\192.168.0.24\it-software\IT DEV DAVID\automation\oracle_sync.php" "C:\xampp\htdocs\Automation\" /Y
copy "\\192.168.0.24\it-software\IT DEV DAVID\automation\verify_full_integrity.php" "C:\xampp\htdocs\Automation\" /Y
copy "\\192.168.0.24\it-software\IT DEV DAVID\automation\export_anomalies.php" "C:\xampp\htdocs\Automation\" /Y
copy "\\192.168.0.24\it-software\IT DEV DAVID\automation\fast_clean_duplicates.php" "C:\xampp\htdocs\Automation\" /Y
copy "\\192.168.0.24\it-software\IT DEV DAVID\automation\fix_tablespace.php" "C:\xampp\htdocs\Automation\" /Y
copy "\\192.168.0.24\it-software\IT DEV DAVID\automation\restore_from_temp.php" "C:\xampp\htdocs\Automation\" /Y
copy "\\192.168.0.24\it-software\IT DEV DAVID\automation\compare_csv_files.php" "C:\xampp\htdocs\Automation\" /Y
copy "\\192.168.0.24\it-software\IT DEV DAVID\automation\export_zkserver_to_csv.php" "C:\xampp\htdocs\Automation\" /Y
copy "\\192.168.0.24\it-software\IT DEV DAVID\automation\check_db_health.php" "C:\xampp\htdocs\Automation\" /Y
```

---

## 5. Troubleshooting (FAQ)

### Q: Pipeline says "Success: NO" but data is there?

**Check:** The Verification Step might be flagging "Mismatches" (Name differences).
**Action:** Run `verify_full_integrity.php` manually. If "Missing in DB" is 0, the data is safe.

### Q: Oracle Error ORA-01653?

**Cause:** Database full.
**Action:** Run `fix_tablespace.php`.

### Q: Pipeline is very slow (Syncing to Oracle)?

**Cause:** Duplicate check might be disabled OR table is too huge.
**Action:**

1. Check `oracle_sync.php` log.
2. Run `fast_clean_duplicates.php` to shrink the table.
