"""
export_device_data_to_csv.py
Purpose: Connect to ZKTeco devices directly  and export attendance logs to CSV.
"""

import sys
import csv
import os
import datetime
import socket
import hashlib
import oracledb

# Force Python network sockets to wait up to 120 seconds during massive data transfers
socket.setdefaulttimeout(120.0)

from typing import Dict, List

# Try to import ZK library
try:
    from zk import ZK
except ImportError:
    print("Missing 'pyzk' package. Install with: pip install pyzk")
    sys.exit(1)



# Try loading from config
try:
    sys.path.append(os.path.dirname(os.path.abspath(__file__)))
    from config import DEVICES as CONFIG_DEVICES
    if CONFIG_DEVICES:
        DEVICES = CONFIG_DEVICES
except:
    pass

EXPORT_DIR = os.path.join(os.path.dirname(os.path.abspath(__file__)), "exports")
if not os.path.exists(EXPORT_DIR):
    os.makedirs(EXPORT_DIR)

# Oracle Config (Matches config.py)
ORACLE_USER = "system"
ORACLE_PASS = "Me1c0m"
ORACLE_DSN  = "192.168.0.20:1521/XE"

def insert_to_oracle(records):
    """
    Inserts a list of records directly into Oracle ATTENDANCE_DATA.
    Uses ORA-00001 (Unique Constraint) handling or manual checks via checksum.
    """
    if not records:
        return 0
    
    print(f"Syncing {len(records)} records to Oracle...")
    conn = oracledb.connect(user=ORACLE_USER, password=ORACLE_PASS, dsn=ORACLE_DSN)
    cursor = conn.cursor()
    
    insert_sql = """
        INSERT INTO ATTENDANCE_DATA (BADGENUMBER, NAME, CHECKTIME, MACHINENUMBER, MACHINEALIAS, SYNC_TIME, CHECKSUM)
        VALUES (:1, :2, TO_DATE(:3, 'YYYY-MM-DD HH24:MI:SS'), :4, :5, SYSDATE, :6)
    """
    
    count = 0
    for r in records:
        # Prepare Data
        badge = str(r['UserID']).strip()
        name  = str(r['UserName']).strip()
        ctime = r['Timestamp'].strftime('%Y-%m-%d %H:%M:%S')
        mno   = r['DeviceID']
        alias = r['DeviceName']
        
        # Unique Checksum (Must match PHP logic)
        chk_str = f"{badge}|{ctime}|{mno}"
        checksum = hashlib.md5(chk_str.encode()).hexdigest()
        
        try:
            cursor.execute(insert_sql, [badge, name, ctime, mno, alias, checksum])
            count += 1
        except oracledb.IntegrityError:
            # Duplicate record (Checksum collision)
            pass
        except Exception as e:
            print(f"Error inserting record for {badge}: {e}")
            
    conn.commit()
    cursor.close()
    conn.close()
    return count

def load_previous_status(filepath):
    """
    Reads the existing status file to get the LastSuccess date for each device.
    Returns a dict: { 'IP': 'YYYY-MM-DD' }
    """
    last_seen_map = {}
    if not os.path.exists(filepath):
        return last_seen_map
    
    try:
        with open(filepath, 'r', newline='') as f:
            reader = csv.DictReader(f)
            for row in reader:
                ip = row.get('DeviceIP')
                # Also support reading from 'IP Address' column if header changed
                if not ip: ip = row.get('IP Address')
                
                last_success = row.get('LastSuccess')
                if ip and last_success and last_success != 'Unknown':
                    last_seen_map[ip] = last_success
    except Exception as e:
        print(f"Warning: Could not read previous status file: {e}")
    
    return last_seen_map

def export_logs_to_csv(target_date=None):
    if target_date:
        today_str = target_date
    else:
        today_str = datetime.datetime.now().strftime("%Y-%m-%d")
        
    filename = f"device_attendance_{today_str}.csv"
    filepath = os.path.join(EXPORT_DIR, filename)
    status_filepath = os.path.join(EXPORT_DIR, "device_status.csv")
    
    # 1. Load History (Last Success Date)
    history_map = load_previous_status(status_filepath)
    print(f"Loaded history for {len(history_map)} devices.")
    
    print(f"Starting Device Export to: {filepath}")
    
    all_records = []
    status_records = []
    
    for did, d in DEVICES.items():
        ip = d.get('ip')
        port = d.get('port', 4370)
        alias = d.get('alias', f"Device {did}")
        
        # Initialize Status vars
        is_online = False
        last_success = history_map.get(ip, "") # PRESERVE HISTORY
        days_offline = "Unknown"
        
        # PHP Pipeline Regex expects: "[..] Connecting to ALIAS (IP)"
        print(f"[..] Connecting to {alias} ({ip})...", flush=True)
        
        zk = ZK(ip, port=port, timeout=30, password=0, force_udp=False)
        
        try:
            conn = zk.connect()
            # conn.disable_device() # Optional, sometimes causes issues
            
            logs = conn.get_attendance()
            # PHP Pipeline Regex expects: "[OK] ALIAS:"
            print(f"[OK] {alias}: Fetched {len(logs)} records.", flush=True)
            is_online = True
            
            # Update Last Success to TODAY
            last_success = today_str
            days_offline = 0
            
            for log in logs:
                user_id = str(getattr(log, 'user_id', '') or getattr(log, 'userid', '') or log.uid)
                # Try to get user name if available (depends on ZK device/lib)
                user_name = "User " + user_id
                
                all_records.append({
                    'DeviceID': did, 'DeviceName': alias, 'UserID': user_id, 'UserName': user_name,
                    'Timestamp': log.timestamp, 'Status': log.status, 'Punch': log.punch
                })
            
            conn.enable_device()
            conn.disconnect()
            
        except Exception as e:
            # PHP Pipeline Regex expects: "[--] ALIAS (IP) - Unreachable"
            print(f"[--] {alias} ({ip}) - Unreachable", flush=True)
            # print(f"      Error: {e}", flush=True)
            
            # Calculate Days Offline using HISTORY
            if last_success and last_success != 'Unknown':
                try:
                    last_date = datetime.datetime.strptime(last_success, "%Y-%m-%d")
                    delta = datetime.datetime.now() - last_date
                    days_offline = delta.days
                except:
                    days_offline = "Error"
            else:
                days_offline = "Never/Unknown"
            
        # Log Status
        status_records.append({
            'DeviceIP': ip,
            'DeviceName': alias,
            'Status': 'Online' if is_online else 'Offline',
            'Ping': 'Success' if is_online else 'Fail',
            'LastSuccess': last_success,
            'DaysOffline': days_offline
        })
            
    # Direct Oracle Sync (Replaces legacy CSV writing)
    if all_records:
        inserted = insert_to_oracle(all_records)
        print(f" Success! Synced {inserted} new records to Oracle.", flush=True)
    else:
        print("\n No records fetched from any device.")
        
    # Write Status Report with Days Offline
    try:
        with open(status_filepath, 'w', newline='') as csvfile:
            # Ensure headers match run_pipeline.php expectation
            fieldnames = ['DeviceIP', 'DeviceName', 'Status', 'Ping', 'LastSuccess', 'DaysOffline']
            writer = csv.DictWriter(csvfile, fieldnames=fieldnames)
            writer.writeheader()
            for rec in status_records:
                writer.writerow(rec)
        print(f" Status Report saved: {status_filepath}")
    except Exception as e:
        print(f"Error writing Status CSV: {e}")

    # Final Summary for CLI
    online_count = sum(1 for r in status_records if r['Status'] == 'Online')
    print(f"\n=== Device Sync Summary ===")
    print(f"Devices: {len(DEVICES)} (Online: {online_count}, Offline: {len(DEVICES) - online_count})")
    print(f"Total Attendance Records: {len(all_records)}")
    print(f"===========================\n")

if __name__ == "__main__":
    export_logs_to_csv()
