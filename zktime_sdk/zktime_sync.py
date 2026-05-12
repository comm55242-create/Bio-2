#!/usr/bin/env python3
"""
ZKTime 5.0 Compatible Attendance Sync
Uses zkemkeeper.dll (same SDK as ZKTime 5.0 desktop app)

This script connects to ZKTeco devices using the official ZKTeco SDK
and retrieves attendance logs, just like the ZKTime 5.0 software does.

Usage:
    python zktime_sync.py --test           # Test device connections
    python zktime_sync.py --pull-logs      # Pull attendance from all devices
    python zktime_sync.py --pull-logs 1    # Pull attendance from device ID 1 only
"""

import argparse
import sys
import csv
import os
import socket
from datetime import datetime
from typing import Optional, List, Dict, Any

try:
    import win32com.client
except ImportError:
    print("ERROR: pywin32 not installed. Run: pip install pywin32")
    sys.exit(1)

try:
    import pyodbc
except ImportError:
    print("WARNING: pyodbc not installed. Names will not be looked up. Run: pip install pyodbc")
    pyodbc = None

# ===========================================
# Configuration - Database for Name Lookup
# ===========================================
SQL_SERVER = "."  # Use local instance as per user instruction
SQL_DATABASE = "att2000SQL1"  # Fixed: was CrossChex_Att, now matches PHP config
SQL_DRIVER = "{ODBC Driver 17 for SQL Server}"

# ===========================================
# Configuration - Timeouts (prevent indefinite hanging)
# ===========================================
DEVICE_SYNC_TIMEOUT = 60  # Max seconds to wait for a single device sync
TCP_CHECK_TIMEOUT = 2     # Seconds for initial TCP reachability check
MAX_WORKERS = 20          # Number of parallel device connections

# ===========================================
# Configuration - Device List
# ===========================================
# These are the same devices from zk_sync_fixed.py config
# You can add/remove devices here

DEVICES = {
    1: {"ip": "10.10.1.157", "port": 4370, "alias": "FA1-H"},
    3: {"ip": "192.168.0.231", "port": 4370, "alias": "CENTURY"},
    4: {"ip": "192.168.0.234", "port": 4370, "alias": "HO2"},
    5: {"ip": "192.168.0.200", "port": 4370, "alias": "HO1"},
    6: {"ip": "192.168.0.118", "port": 4370, "alias": "CS"},
    7: {"ip": "192.168.12.252", "port": 4370, "alias": "MHL"},
    8: {"ip": "192.168.0.104", "port": 4370, "alias": "CP"},
    9: {"ip": "192.168.0.210", "port": 4370, "alias": "GF"},
    10: {"ip": "192.168.1.201", "port": 4370, "alias": "EXTRAMAILS"},
    11: {"ip": "192.168.61.252", "port": 4370, "alias": "AMA"},
    12: {"ip": "192.168.3.253", "port": 4370, "alias": "MKL"},
    13: {"ip": "192.168.23.253", "port": 4370, "alias": "DNS"},
    14: {"ip": "192.168.64.252", "port": 4370, "alias": "MHT"},
    16: {"ip": "192.168.86.52", "port": 4370, "alias": "CWH-CAS"},
    17: {"ip": "192.168.86.57", "port": 4370, "alias": "CWH2"},
    18: {"ip": "192.168.86.56", "port": 4370, "alias": "CWH2-CAS"},
    20: {"ip": "192.168.46.253", "port": 4370, "alias": "SUN"},
    21: {"ip": "10.10.0.107", "port": 4370, "alias": "IT"},
    24: {"ip": "192.168.63.252", "port": 4370, "alias": "MKL-CNC"},
    25: {"ip": "192.168.43.252", "port": 4370, "alias": "WHL"},
    26: {"ip": "192.168.60.252", "port": 4370, "alias": "HAA"},
    29: {"ip": "192.168.4.252", "port": 4370, "alias": "LCC"},
    31: {"ip": "192.168.42.252", "port": 4370, "alias": "KA2"},
    32: {"ip": "192.168.44.252", "port": 4370, "alias": "AFL"},
    33: {"ip": "192.168.36.252", "port": 4370, "alias": "KSS"},
    34: {"ip": "192.168.11.252", "port": 4370, "alias": "TMP"},
    35: {"ip": "192.168.43.201", "port": 4370, "alias": "WHM"},
    36: {"ip": "192.168.58.252", "port": 4370, "alias": "GBA"},
    37: {"ip": "192.168.56.252", "port": 4370, "alias": "OLE"},
    38: {"ip": "192.168.27.100", "port": 4370, "alias": "ACH"},
    39: {"ip": "192.168.13.252", "port": 4370, "alias": "MDN"},
    40: {"ip": "192.168.54.252", "port": 4370, "alias": "FAR"},
    41: {"ip": "192.168.86.61", "port": 4370, "alias": "CWH1"},
    42: {"ip": "192.168.38.53", "port": 4370, "alias": "TRPT"},
    45: {"ip": "192.168.29.252", "port": 4370, "alias": "ELS"},
    46: {"ip": "192.168.49.252", "port": 4370, "alias": "EL2"},
    47: {"ip": "192.168.50.252", "port": 4370, "alias": "NAN"},
    48: {"ip": "192.168.9.252", "port": 4370, "alias": "ASH"},
    49: {"ip": "192.168.51.252", "port": 4370, "alias": "AFI"},
    50: {"ip": "192.168.47.252", "port": 4370, "alias": "SPX"},
    52: {"ip": "192.168.70.252", "port": 4370, "alias": "KS8"},
    53: {"ip": "192.168.65.252", "port": 4370, "alias": "M01"},
    54: {"ip": "192.168.15.252", "port": 4370, "alias": "KS1"},
    56: {"ip": "192.168.35.252", "port": 4370, "alias": "KS4"},
    57: {"ip": "192.168.31.252", "port": 4370, "alias": "KS2"},
    58: {"ip": "192.168.55.252", "port": 4370, "alias": "KS7"},
    59: {"ip": "192.168.21.252", "port": 4370, "alias": "KSO"},
    60: {"ip": "192.168.20.252", "port": 4370, "alias": "KS3"},
    62: {"ip": "192.168.19.252", "port": 4370, "alias": "KS5"},
    63: {"ip": "192.168.18.252", "port": 4370, "alias": "SU2"},
    64: {"ip": "192.168.45.252", "port": 4370, "alias": "KSWH"},
    66: {"ip": "192.168.37.252", "port": 4370, "alias": "TCH"},
    67: {"ip": "192.168.48.252", "port": 4370, "alias": "TMA"},
    68: {"ip": "192.168.24.252", "port": 4370, "alias": "SD2"},
    69: {"ip": "192.168.14.252", "port": 4370, "alias": "TML"},
    70: {"ip": "192.168.25.252", "port": 4370, "alias": "CAP"},
    71: {"ip": "192.168.94.252", "port": 4370, "alias": "BRE"},
    72: {"ip": "192.168.40.252", "port": 4370, "alias": "ASF"},
    73: {"ip": "192.168.28.252", "port": 4370, "alias": "BOL"},
    74: {"ip": "192.168.17.251", "port": 4370, "alias": "TKD"},
    75: {"ip": "192.168.57.252", "port": 4370, "alias": "BIB"},
    76: {"ip": "192.168.22.252", "port": 4370, "alias": "KF2"},
    77: {"ip": "192.168.16.252", "port": 4370, "alias": "KFD"},
    78: {"ip": "192.168.33.252", "port": 4370, "alias": "NKW"},
    79: {"ip": "192.168.41.252", "port": 4370, "alias": "TKW"},
    80: {"ip": "192.168.34.252", "port": 4370, "alias": "CLC"},
    81: {"ip": "192.168.69.252", "port": 4370, "alias": "UPSA"},
    82: {"ip": "192.168.26.252", "port": 4370, "alias": "AF2"},
    83: {"ip": "192.168.7.252", "port": 4370, "alias": "HOV"},
    84: {"ip": "192.168.30.252", "port": 4370, "alias": "HOE"},
    85: {"ip": "192.168.66.252", "port": 4370, "alias": "M02"},
    86: {"ip": "192.168.67.252", "port": 4370, "alias": "HAM"},
    87: {"ip": "192.168.71.252", "port": 4370, "alias": "TC2"},
    89: {"ip": "192.168.74.252", "port": 4370, "alias": "KFH"},
    90: {"ip": "192.168.68.252", "port": 4370, "alias": "MAS"},
    91: {"ip": "192.168.86.62", "port": 4370, "alias": "CWH1-CAS"},
    92: {"ip": "192.168.12.201", "port": 4370, "alias": "BAR"},
    93: {"ip": "192.168.85.79", "port": 4370, "alias": "CWH3-CAS"},
    94: {"ip": "192.168.85.80", "port": 4370, "alias": "CWH3"},
    95: {"ip": "192.168.78.252", "port": 4370, "alias": "M03"},
    96: {"ip": "192.168.79.252", "port": 4370, "alias": "M04"},
    97: {"ip": "192.168.72.252", "port": 4370, "alias": "MSS"},
    98: {"ip": "192.168.73.252", "port": 4370, "alias": "ADB"},
    99: {"ip": "192.168.82.201", "port": 4370, "alias": "SPN"},
    100: {"ip": "192.168.82.202", "port": 4370, "alias": "SPN2"},
    102: {"ip": "192.168.88.252", "port": 4370, "alias": "KCS"},
    103: {"ip": "192.168.80.252", "port": 4370, "alias": "AKE"},
    105: {"ip": "192.168.89.252", "port": 4370, "alias": "TM2"},
    106: {"ip": "192.168.81.252", "port": 4370, "alias": "M05"},
    107: {"ip": "192.168.90.252", "port": 4370, "alias": "M06"},
    108: {"ip": "192.168.93.252", "port": 4370, "alias": "WNC"},
    109: {"ip": "192.168.95.252", "port": 4370, "alias": "KAS"},
    110: {"ip": "192.168.91.252", "port": 4370, "alias": "M07"},
    111: {"ip": "192.168.91.201", "port": 4370, "alias": "E02"},
    112: {"ip": "192.168.92.252", "port": 4370, "alias": "SWO"},
}

# Output directory for CSV exports - Changed to Desktop/Attendance
OUTPUT_DIR = r"C:\Users\USER\Desktop\Attendance"
os.makedirs(OUTPUT_DIR, exist_ok=True)

# Cache for employee names
_name_cache = {}

def get_employee_names() -> Dict[str, str]:
    """Get employee names from database (Name -> street mapping)"""
    global _name_cache
    if _name_cache:
        return _name_cache
    
    if not pyodbc:
        return {}
    
    try:
        conn_str = (
            f"DRIVER={SQL_DRIVER};"
            f"SERVER={SQL_SERVER};"
            f"DATABASE={SQL_DATABASE};"
            "UID=attendance_pipeline;"
            "PWD=AttPipeline2026!Sec;"
        )
        conn = pyodbc.connect(conn_str, timeout=10)
        cursor = conn.cursor()
        
        # In CrossChex: UserCode = Employee ID (badge), Name = Employee Name
        
        # 1. Query USERINFO - Use USERID to match device enroll numbers
        try:
            # CRITICAL FIX: Device returns USERID (enroll number), NOT Badgenumber
            cursor.execute("SELECT USERID, Name FROM USERINFO WHERE USERID IS NOT NULL")
            rows = cursor.fetchall()
            for row in rows:
                # USERID is the device enroll number
                user_id = str(row.USERID).strip() if row.USERID else ""
                name = str(row.Name).strip() if row.Name else ""
                if user_id:
                    _name_cache[user_id] = name
            print(f"  Loaded {len(_name_cache)} employee names from USERINFO (using USERID)")
        except Exception as e:
            print(f"  WARNING: Error reading USERINFO: {e}")

        # 2. Query att2000SQL1 UserUpdates (Cross-DB query)
        try:
            cursor.execute("SELECT BadgeNumber, Name FROM att2000SQL1.dbo.UserUpdates WHERE BadgeNumber IS NOT NULL")
            count_updates = 0
            for row in cursor.fetchall():
                badge = str(row.BadgeNumber).strip() if row.BadgeNumber else ""
                name = str(row.Name).strip() if row.Name else ""
                if badge and name:
                    _name_cache[badge] = name
                    count_updates += 1
            if count_updates > 0:
                print(f"  Loaded {count_updates} additional names from att2000SQL1.dbo.UserUpdates")
        except Exception as e:
            print(f"  WARNING: Could not load UserUpdates from att2000SQL1: {e}")

        
        cursor.close()
        conn.close()
        print(f"  Loaded {len(_name_cache)} employee names from database")
    except Exception as e:
        print(f"  WARNING: Could not load names from database: {e}")
    
    return _name_cache


# Cache for machine numbers
_machine_cache = {}

def get_machine_numbers() -> Dict[int, int]:
    """Get machine numbers from database (maps device ID to MachineNumber)"""
    global _machine_cache
    if _machine_cache:
        return _machine_cache
    
    if not pyodbc:
        return {}
    
    try:
        conn_str = (
            f"DRIVER={SQL_DRIVER};"
            f"SERVER={SQL_SERVER};"
            f"DATABASE={SQL_DATABASE};"
            "UID=attendance_pipeline;"
            "PWD=AttPipeline2026!Sec;"
        )
        conn = pyodbc.connect(conn_str, timeout=10)
        cursor = conn.cursor()
        
        # Query Machines table for ID -> MachineNumber mapping
        try:
            cursor.execute("SELECT ID, MachineNumber FROM Machines WHERE MachineNumber IS NOT NULL")
            for row in cursor.fetchall():
                device_id = int(row.ID) if row.ID else 0
                machine_num = int(row.MachineNumber) if row.MachineNumber else 0
                if device_id and machine_num:
                    _machine_cache[device_id] = machine_num
            print(f"  Loaded {len(_machine_cache)} machine numbers from Machines table")
        except Exception as e:
            print(f"  WARNING: Could not load machine numbers: {e}")
        
        cursor.close()
        conn.close()
    except Exception as e:
        print(f"  WARNING: Could not connect to database for machine numbers: {e}")
    
    return _machine_cache


def check_connection(ip: str, port: int, timeout: int = None) -> bool:
    """
    Fast TCP pre-check to see if device is online.
    Prioritizing speed over retry reliability.
    """
    if timeout is None:
        timeout = TCP_CHECK_TIMEOUT
    try:
        sock = socket.socket(socket.AF_INET, socket.SOCK_STREAM)
        sock.settimeout(timeout)
        result = sock.connect_ex((ip, int(port)))
        sock.close()
        return result == 0
    except Exception:
        return False
        
def test_connections():
    """Test connection to all devices using zkemkeeper SDK"""
    print(f"Testing {len(DEVICES)} devices using zkemkeeper.dll SDK...\n")
    
    connected = 0
    failed = 0
    
    for did, device in DEVICES.items():
        alias = device['alias']
        ip = device['ip']
        port = device['port']
        
        try:
            # Fast Pre-check
            if not check_connection(ip, port):
                print(f"[--] {alias} ({ip}:{port}) - Offline (Skipped)")
                failed += 1
                continue

            zk = win32com.client.Dispatch("zkemkeeper.ZKEM.1")
            result = zk.Connect_Net(ip, port)
            
            if result:
                print(f"[OK] {alias} ({ip}:{port}) - Connected via SDK")
                zk.Disconnect()
                connected += 1
            else:
                print(f"[--] {alias} ({ip}:{port}) - Connection failed")
                failed += 1
                
        except Exception as e:
            print(f"[!!] {alias} ({ip}:{port}) - Error: {e}")
            failed += 1
    
    print(f"\nSummary: {connected} connected, {failed} failed out of {len(DEVICES)} devices")


try:
    import pythoncom
except ImportError:
    # pythoncom is part of pywin32
    pass

def process_device_sync(did: int, device: dict) -> tuple:
    """
    Worker function to sync a single device
    Returns: (list_of_records, count_new, count_duplicates, log_message)
    """
    # Initialize COM for this thread
    try:
        pythoncom.CoInitialize()
    except:
        pass
        
    alias = device['alias']
    ip = device['ip']
    port = device['port']
    
    records = []
    new_count = 0
    dup_count = 0
    log_msg = ""
    
    try:
        # Fast TCP check
        if not check_connection(ip, port):
            return ([], 0, 0, f"[--] {alias} ({ip}) - Offline (Skipped)")
            
        zk = win32com.client.Dispatch("zkemkeeper.ZKEM.1")
        if not zk.Connect_Net(ip, port):
            return ([], 0, 0, f"[--] {alias} ({ip}) - Cannot connect")
            
        # Log message for "connecting" is handled by caller or lost in parallel execution
        # We only return the final result
        
        zk.EnableDevice(1, False)
        
        if zk.ReadGeneralLogData(1):
            local_seen = set()
            
            while True:
                result = zk.SSR_GetGeneralLogData(1, "", 0, 0, 0, 0, 0, 0, 0, 0, 0)
                if not result[0]:
                    break
                
                _, enroll_num, verify, inout, year, month, day, hour, minute, second, workcode = result
                
                try:
                    timestamp = datetime(year, month, day, hour, minute, second)
                    
                    # We can't check global duplicates here easily without a lock, 
                    # so we just collect everything and filter later
                    record = {
                        "device_id": did,
                        "device_alias": alias,
                        "user_id": enroll_num,
                        "timestamp": timestamp,
                        "verify_mode": verify,
                        "in_out_mode": inout,
                        "work_code": workcode
                    }
                    records.append(record)
                    new_count += 1
                except ValueError:
                    pass
            
            log_msg = f"[OK] {alias} - Fetched {new_count} records"
        else:
            log_msg = f"[--] {alias} - No logs or read failed"
            
        zk.EnableDevice(1, True)
        zk.Disconnect()
        
    except Exception as e:
        log_msg = f"[!!] {alias} ({ip}) - Error: {e}"
        
    finally:
        try:
            pythoncom.CoUninitialize()
        except:
            pass
            
    return (records, new_count, dup_count, log_msg)

def pull_attendance_logs(device_id: Optional[int] = None):
    """
    Pull attendance logs from devices using multi-threading
    """
    devices_to_sync = DEVICES.copy()
    
    if device_id:
        if device_id not in devices_to_sync:
            print(f"[ERROR] Device {device_id} not configured")
            return
        devices_to_sync = {device_id: devices_to_sync[device_id]}
    
    print(f"Pulling attendance logs from {len(devices_to_sync)} device(s) using zkemkeeper.dll (Parallel)...\n")
    
    all_records = []
    seen_records = set()
    total_records_count = 0
    total_duplicates = 0
    
    import concurrent.futures
    
    # Use ThreadPoolExecutor to run largely I/O bound tasks in parallel
    # COM objects need STA, so we initialize per thread
    # Using configurable max_workers and timeout to prevent hanging
    with concurrent.futures.ThreadPoolExecutor(max_workers=MAX_WORKERS) as executor:
        future_to_device = {
            executor.submit(process_device_sync, did, dev): (did, dev) 
            for did, dev in devices_to_sync.items()
        }
        
        for future in concurrent.futures.as_completed(future_to_device):
            did, dev = future_to_device[future]
            try:
                # Apply timeout to prevent indefinite hanging on stuck devices
                records, count, dups, log_msg = future.result(timeout=DEVICE_SYNC_TIMEOUT)
                print(log_msg)
                
                # Deduplicate globally
                for r in records:
                    # Filter duplicates here
                    ts_key = r['timestamp'].replace(second=0, microsecond=0)
                    key = (r['device_id'], r['user_id'], ts_key)
                    if key not in seen_records:
                        seen_records.add(key)
                        all_records.append(r)
                    else:
                        total_duplicates += 1
                        
                total_records_count += count
            except concurrent.futures.TimeoutError:
                print(f"[!!] {dev['alias']} ({dev['ip']}) - TIMEOUT after {DEVICE_SYNC_TIMEOUT}s (Skipped)")
            except Exception as exc:
                print(f"[!!] {dev['alias']} generated an exception: {exc}")

    print(f"\nTotal unique records fetched: {len(all_records)} (Duplicates filtered: {total_duplicates})")
    
    # Sort records by timestamp (newest to oldest)
    all_records.sort(key=lambda x: x['timestamp'], reverse=True)

    # Export to CSV
    if all_records:
        export_to_csv(all_records)
    
    return all_records


def export_to_csv(records: List[Dict]):
    """Export attendance records to CSV file with employee names"""
    timestamp = datetime.now().strftime("%Y%m%d_%H%M%S")
    filename = os.path.join(OUTPUT_DIR, f"zktime_attendance_{timestamp}.csv")
    
    # Load employee names from database
    print("Loading employee names from database...")
    names = get_employee_names()
    
    # Load machine numbers from database
    print("Loading machine numbers from database...")
    machine_numbers = get_machine_numbers()
    
    with open(filename, 'w', newline='', encoding='utf-8') as f:
        writer = csv.writer(f, quoting=csv.QUOTE_MINIMAL)
        # Headers: USER ID, Name, Date/Time, Machine Number, Device Name
        writer.writerow(['USER ID', 'Name', 'Date/Time', 'Machine Number', 'Device Name'])
        
        for record in records:
            user_id = str(record['user_id']).strip()
            employee_name = names.get(user_id, '')  # Look up name from cache
            
            # Get MachineNumber (use device_id as fallback if not found)
            device_id = record['device_id']
            machine_num = machine_numbers.get(device_id, device_id)
            
            writer.writerow([
                user_id,
                employee_name,
                record['timestamp'].strftime('%m/%d/%y %I:%M %p'),  # 12-hour format with AM/PM
                machine_num,
                record['device_alias']
            ])
    
    print(f"\nExported to: {filename}")
    return filename


def main():
    parser = argparse.ArgumentParser(
        description="ZKTime 5.0 Compatible Attendance Sync (uses zkemkeeper.dll)",
        formatter_class=argparse.RawDescriptionHelpFormatter,
        epilog="""
Examples:
  python zktime_sync.py --test              # Test all device connections
  python zktime_sync.py --pull-logs         # Pull logs from all devices
  python zktime_sync.py --pull-logs 1       # Pull logs from device 1 only
        """
    )
    
    parser.add_argument("--test", action="store_true",
                        help="Test connection to all devices")
    parser.add_argument("--pull-logs", nargs="?", const="all", metavar="DEVICE_ID",
                        help="Pull attendance logs from device(s)")
    parser.add_argument("--check-user", metavar="USER_ID",
                        help="Check name lookup for specific User ID")
    
    args = parser.parse_args()
    
    if args.check_user:
        print(f"Checking lookup for User ID: {args.check_user}")
        names = get_employee_names()
        name = names.get(args.check_user)
        if name:
            print(f"FOUND: ID '{args.check_user}' -> Name '{name}'")
        else:
            print(f"NOT FOUND: ID '{args.check_user}' not in database cache.")
            print("First 5 IDs in cache:", list(names.keys())[:5])
        return

    if args.test:
        test_connections()
    elif args.pull_logs is not None:
        device = None if args.pull_logs == "all" else int(args.pull_logs)
        pull_attendance_logs(device)
    else:
        parser.print_help()


if __name__ == "__main__":
    main()
