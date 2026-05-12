"""
fetch_missing_users_direct.py

Connects directly to ZKTeco devices and retrieves attendance data
for users/dates flagged as missing in missing_users_report.csv.

For each entry in the report:
  - UserID  = the "Name" column
  - Date    = the specific date the punch is missing
  - Device  = the "Device Name" column

The script groups by device, connects once per device, downloads
all attendance logs, and filters for the specific UserID+Date combos.

Output: found_missing_data.csv
Log:    fetch_log.txt
"""

import csv
import sys
import os
from datetime import datetime
from collections import defaultdict

SCRIPT_DIR = os.path.dirname(os.path.abspath(__file__))
LOG_FILE = os.path.join(SCRIPT_DIR, 'fetch_log.txt')
MISSING_REPORT_FILE = os.path.join(SCRIPT_DIR, 'missing_users_report.csv')
DEVICE_LIST_FILE = os.path.join(SCRIPT_DIR, 'exports', 'device_master_list_synced.csv')
OUTPUT_FILE = os.path.join(SCRIPT_DIR, 'found_missing_data.csv')

DEVICE_TIMEOUT = 30  # seconds

# Open log file
log_handle = open(LOG_FILE, 'w')

def log(msg):
    """Write to both console and log file."""
    print(msg, flush=True)
    log_handle.write(msg + '\n')
    log_handle.flush()

# Check pyzk
try:
    from zk import ZK
    log("OK: pyzk library imported successfully.")
except ImportError:
    log("ERROR: Missing 'pyzk' package. Install with: pip install pyzk")
    log_handle.close()
    sys.exit(1)


def load_reverse_badge_mapping():
    """Reads the pipeline CSV to build a lookup dict mapping BadgeNumber (Name) back to raw physical UserID."""
    mapping = {}
    pipeline_file = 'ATTENDANCE_RANGE_BADGES_2026-01-21_to_2026-02-20.csv'
    
    if os.path.exists(pipeline_file):
        with open(pipeline_file, 'r', encoding='utf-8', errors='replace') as f:
            reader = csv.reader(f)
            try: next(reader)
            except StopIteration: pass
            for row in reader:
                if len(row) > 1:
                    raw_id = row[0].strip()
                    badge_id = row[1].strip()
                    mapping[badge_id] = raw_id
        log(f"Loaded {len(mapping)} reverse badge mappings.")
    else:
        log(f"WARNING: Pipeline CSV {pipeline_file} not found locally for reverse mapping.")
        
    return mapping


def load_missing_targets():
    """
    Parses missing_users_report.csv and returns:
      targets = {
        'DeviceName': {
          'PhysicalUserID': set(['2026-01-21', '2026-01-22', ...]),
          ...
        },
        ...
      }
    Also returns total_entries count.
    """
    targets = defaultdict(lambda: defaultdict(set))
    total_entries = 0
    reverse_map = load_reverse_badge_mapping()

    if not os.path.exists(MISSING_REPORT_FILE):
        log(f"ERROR: {MISSING_REPORT_FILE} not found.")
        return targets, 0

    unmapped = 0
    with open(MISSING_REPORT_FILE, 'r') as f:
        reader = csv.DictReader(f)
        for row in reader:
            dev_name = row.get('Device Name', '').strip()
            # The 'Name' in the report is actually the mapped Badge Number
            badge_id = str(row.get('Name', '')).strip()
            date_str = row.get('Date', '').strip()
            
            if dev_name and badge_id and date_str:
                # We must tell the physical wall clock the RAW User ID, not the badge number
                # If we don't have a map for it, we'll try the badge_id itself just in case
                physical_id = reverse_map.get(badge_id, badge_id)
                if physical_id == badge_id:
                    unmapped += 1

                targets[dev_name][physical_id].add(date_str)
                total_entries += 1

    log(f"Loaded {total_entries} missing entries across {len(targets)} devices.")
    if unmapped > 0:
        log(f"WARNING: {unmapped} entries had no reverse mapping. Will attempt raw badge ID.")
        
    for dev, users in targets.items():
        total_dates = sum(len(dates) for dates in users.values())
        log(f"   {dev}: {len(users)} users, {total_dates} user-date combos")

    return targets, total_entries


def load_device_map():
    """Returns { 'DeviceName': 'IP_Address' }"""
    dev_map = {}
    if not os.path.exists(DEVICE_LIST_FILE):
        log(f"ERROR: {DEVICE_LIST_FILE} not found.")
        return dev_map

    with open(DEVICE_LIST_FILE, 'r') as f:
        reader = csv.DictReader(f)
        for row in reader:
            name = (row.get('DEVICE_NAME') or row.get('DeviceName') or '').strip()
            ip = (row.get('IP') or row.get('IP Address') or '').strip()
            if name and ip:
                dev_map[name] = ip

    log(f"Loaded {len(dev_map)} devices from master list.")
    return dev_map


def fetch_data():
    targets, total_entries = load_missing_targets()
    dev_map = load_device_map()

    if not targets:
        log("No missing targets loaded. Exiting.")
        return

    found_records = []
    devices_ok = 0
    devices_fail = 0
    devices_skip = 0

    log(f"\n{'='*60}")
    log(f"  STARTING DIRECT DEVICE FETCH")
    log(f"  Time: {datetime.now()}")
    log(f"  Timeout: {DEVICE_TIMEOUT}s per device")
    log(f"  Total missing entries to search: {total_entries}")
    log(f"{'='*60}\n")

    for dev_name, user_date_map in targets.items():
        ip = dev_map.get(dev_name)

        if not ip:
            log(f"[SKIP] Device '{dev_name}' - No IP found in master list")
            devices_skip += 1
            continue

        num_users = len(user_date_map)
        total_dates = sum(len(dates) for dates in user_date_map.values())
        log(f"[CONNECT] {dev_name} ({ip}) - {num_users} users, {total_dates} date targets...")

        zk = ZK(ip, port=4370, timeout=DEVICE_TIMEOUT, password=0, force_udp=False)
        try:
            conn = zk.connect()
            log(f"   > Connected successfully!")

            all_logs = conn.get_attendance()
            log(f"   > Fetched {len(all_logs)} total attendance records from device.")

            count_found = 0
            for att_log in all_logs:
                uid = str(getattr(att_log, 'user_id', '') or getattr(att_log, 'userid', '') or att_log.uid)
                
                # Check if this user is in our missing list for this device
                if uid in user_date_map:
                    # Get the date part of the timestamp
                    ts = att_log.timestamp
                    log_date = ts.strftime('%Y-%m-%d') if isinstance(ts, datetime) else str(ts)[:10]

                    # Check if this specific date is one we're looking for
                    if log_date in user_date_map[uid]:
                        found_records.append({
                            'Device': dev_name,
                            'IP': ip,
                            'UserID': uid,
                            'Timestamp': ts,
                            'Date': log_date,
                            'Status': att_log.status,
                            'Punch': att_log.punch
                        })
                        count_found += 1

            log(f"   > MATCHED {count_found} records for missing users on target dates.")
            devices_ok += 1

            conn.disconnect()

        except Exception as e:
            log(f"   [ERROR] {dev_name} ({ip}): {e}")
            devices_fail += 1

    # Save Results
    log(f"\n{'='*60}")
    log(f"  RESULTS  ({datetime.now()})")
    log(f"{'='*60}\n")
    log(f"  Devices connected: {devices_ok}")
    log(f"  Devices failed:    {devices_fail}")
    log(f"  Devices skipped:   {devices_skip}")

    if found_records:
        with open(OUTPUT_FILE, 'w', newline='') as f:
            fieldnames = ['Device', 'IP', 'UserID', 'Timestamp', 'Date', 'Status', 'Punch']
            writer = csv.DictWriter(f, fieldnames=fieldnames)
            writer.writeheader()
            for rec in found_records:
                writer.writerow(rec)

        # Summary by device
        device_counts = defaultdict(int)
        user_counts = defaultdict(set)
        for r in found_records:
            device_counts[r['Device']] += 1
            user_counts[r['Device']].add(r['UserID'])

        log(f"\n  Total records found: {len(found_records)}")
        log(f"  Breakdown by device:")
        for dev, count in device_counts.items():
            log(f"    {dev}: {count} records ({len(user_counts[dev])} users)")

        log(f"\n  Saved to: {OUTPUT_FILE}")
    else:
        log("  RESULT: No matching records found on any reachable device.")
        log("  The devices do NOT have logs for these users on these dates.")


if __name__ == "__main__":
    try:
        fetch_data()
    except Exception as e:
        log(f"FATAL ERROR: {e}")
        import traceback
        log(traceback.format_exc())
    finally:
        log_handle.close()
