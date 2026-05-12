"""
export_device_data_to_oracle.py
Purpose: Connect to ZKTeco devices directly and sync attendance logs directly to Oracle.
REVERTED FIX: Uses System PATH as it was the version that worked without crashing.
"""

import sys
import os
import datetime
import socket
import hashlib
import oracledb

import time
from datetime import timedelta

# Force Python network sockets to wait up to 120 seconds
socket.setdefaulttimeout(120.0)

# ==========================================
# 1. ORACLE THICK MODE (Using System Default)
# ==========================================
# ... [rest of driver initialization] ...
def init_thick_mode():
    try:
        # We use the system default initialization which worked in earlier logs
        oracledb.init_oracle_client()
        print("[DEBUG] Oracle Thick Mode Enabled (using system PATH).")
        return True
    except Exception as e:
        print(f"[ERROR] Oracle Driver Error (System PATH): {e}")
        # If system path fails, try typical install location as a last resort
        for alt in [r"C:\oracle\instantclient_12_1", r"C:\oracle\instantclient_19_3"]:
           if os.path.exists(alt):
               try:
                   oracledb.init_oracle_client(lib_dir=alt)
                   print(f"[DEBUG] Oracle Thick Mode Enabled (using {alt}).")
                   return True
               except: continue
        return False

# Start driver
if not init_thick_mode():
    print("Stopping due to driver error.")
    sys.exit(1)

# Oracle Config
ORACLE_USER = "system"
ORACLE_PASS = "Me1c0m"
ORACLE_DSN  = "192.168.0.20:1521/XE"

# Try to import ZK library
try:
    from zk import ZK
except ImportError:
    print("Missing 'pyzk' package. Install with: pip install pyzk")
    sys.exit(1)

def get_devices_from_oracle():
    devices = {}
    print("[DEBUG] Connecting to Oracle to fetch device list...")
    try:
        conn = oracledb.connect(user=ORACLE_USER, password=ORACLE_PASS, dsn=ORACLE_DSN)
        cursor = conn.cursor()
        cursor.execute("SELECT DEVICE_NO, NAME, IP_ADDRESS, PORT FROM DEVICES WHERE STATUS != 'Retired'")
        for row in cursor:
            d_no, name, ip, port = row
            devices[int(d_no)] = {'ip': ip, 'port': int(port) if port else 4370, 'alias': name}
        cursor.close()
        conn.close()
        print(f"[DEBUG] Successfully loaded {len(devices)} devices from Oracle.")
        return devices
    except Exception as e:
        print(f"[ERROR] Loading devices from Oracle: {e}")
        return {}

def get_last_sync_times():
    """Fetches the latest CHECKTIME for each device from Oracle to avoid re-syncing old data."""
    sync_map = {}
    try:
        conn = oracledb.connect(user=ORACLE_USER, password=ORACLE_PASS, dsn=ORACLE_DSN)
        cursor = conn.cursor()
        # Get Max Checktime per machine, ignoring any 'future noise' (records dated > tomorrow)
        cursor.execute("SELECT MACHINENUMBER, MAX(CHECKTIME) FROM ATTENDANCE_DATA WHERE CHECKTIME < (SYSDATE + 1) GROUP BY MACHINENUMBER")
        for row in cursor:
            m_no, last_time = row
            sync_map[int(m_no)] = last_time
        cursor.close()
        conn.close()
        return sync_map
    except Exception as e:
        print(f"[DEBUG] Notice: Could not fetch last sync times (Common if table is empty): {e}")
        return {}

def insert_to_oracle(records):
    if not records: return 0
    # Batch count for logging
    total = len(records)
    try:
        conn = oracledb.connect(user=ORACLE_USER, password=ORACLE_PASS, dsn=ORACLE_DSN)
        cursor = conn.cursor()
        insert_sql = """
            INSERT INTO ATTENDANCE_DATA (BADGENUMBER, NAME, CHECKTIME, MACHINENUMBER, MACHINEALIAS, SYNC_TIME, CHECKSUM)
            VALUES (:1, COALESCE((SELECT NAME FROM EMPLOYEES WHERE BADGENUMBER = :2), :3), TO_DATE(:4, 'YYYY-MM-DD HH24:MI:SS'), :5, :6, SYSDATE, :7)
        """
        count = 0
        for r in records:
            badge = str(r['UserID']).strip()
            # Normalize Time to YYYY-MM-DD HH:MM:SS
            ctime = r['Timestamp'].strftime('%Y-%m-%d %H:%M:%S')
            d_id = str(r['DeviceID']).strip()
            d_name = str(r['DeviceName']).strip().upper()
            
            # UNIFIED formula: Badge|Time|DeviceID|DeviceName|ExtraID
            # (Hardware sync never has an ExtraID, so we leave it empty with a trailing pipe)
            chk_str = f"{badge}|{ctime}|{d_id}|{d_name}|"
            checksum = hashlib.md5(chk_str.encode()).hexdigest()
            
            try:
                cursor.execute(insert_sql, [badge, badge, "User "+badge, ctime, r['DeviceID'], r['DeviceName'], checksum])
                count += 1
            except oracledb.IntegrityError: pass 
        conn.commit()
        cursor.close()
        conn.close()
        return count
    except Exception as e:
        print(f"Oracle Sync Error: {e}")
        return 0

def sync_hardware_to_oracle(target_date=None, device_filter=None):
    DEVICES = get_devices_from_oracle()
    if not DEVICES: return
    
    # Apply device filter if provided (match by name/alias)
    if device_filter:
        filtered_devices = {}
        # Normalize filter to uppercase for comparison
        filter_list = [f.strip().upper() for f in device_filter.split(',')]
        for did, d in DEVICES.items():
            if d['alias'].upper() in filter_list:
                filtered_devices[did] = d
        
        if not filtered_devices:
            print(f"   [!] No devices matched the filter: {device_filter}")
            return
        DEVICES = filtered_devices
    
    # 🧠 SMART SYNC: Get the high-water mark for each device
    last_sync_map = get_last_sync_times()
    
    print(f"\n   Starting {'Targeted ' if device_filter else ''}Hardware Sync (Loss-Prevention Mode)...", flush=True)
    for did, d in DEVICES.items():
        ip, port, alias = d['ip'], d['port'], d['alias']
        
        # Get last sync time and subtract 24 hours for safety overlap
        last_success = last_sync_map.get(did)
        overlap_start = None
        if last_success:
            overlap_start = last_success - timedelta(hours=24)
            print(f"[..] {alias}: High-water mark is {last_success}. Using 24h safety overlap: {overlap_start}", flush=True)
        else:
            print(f"[..] {alias}: No previous sync records found. Performing full pull.", flush=True)

        success = False
        for attempt in range(1, 4):
            print(f"[..] {alias} ({ip}) - Attempt {attempt}/3...", flush=True)
            zk = ZK(ip, port=port, timeout=35, password=0, force_udp=False)
            conn = None
            try:
                conn = zk.connect()
                # Upgrade network socket timeout after connection
                if hasattr(conn, 'helper') and hasattr(conn.helper, 'soc') and conn.helper.soc:
                    conn.helper.soc.settimeout(300.0)
                
                logs = conn.get_attendance()
                total_logs = len(logs)
                
                # ⚡ LOSS-PREVENTION FILTER: Pull everything since overlap_start
                new_logs = []
                if overlap_start:
                    new_logs = [log for log in logs if log.timestamp > overlap_start]
                else:
                    new_logs = logs
                    
                filtered_count = total_logs - len(new_logs)
                print(f"[OK] {alias}: {total_logs} total logs. (Found {len(new_logs)} records in the sync window).", flush=True)
                
                if not new_logs:
                    print(f"     -> No new activity found.", flush=True)
                else:
                    # PREPARE BATCH
                    device_records = []
                    for log in new_logs:
                        u_id = str(getattr(log, 'user_id', '') or getattr(log, 'userid', '') or log.uid)
                        device_records.append({
                            'DeviceID': did, 
                            'DeviceName': alias, 
                            'UserID': u_id, 
                            'Timestamp': log.timestamp
                        })
                    
                    # SAVE (Checksums handle the overlap duplicates)
                    inserted = insert_to_oracle(device_records)
                    print(f"     -> Successfully synced {inserted} records to Oracle.", flush=True)
                
                conn.enable_device()
                conn.disconnect()
                success = True
                break # Multi-attempt loop success
                
            except Exception as e:
                print(f"     [!] Attempt {attempt} failed: {e}", flush=True)
                if conn: 
                    try: conn.disconnect()
                    except: pass
                if attempt < 3:
                    print(f"     Retrying in 5 seconds...", flush=True)
                    time.sleep(5)
                else:
                    print(f"     [FATAL] {alias} unreachable after 3 attempts. Skipping device.", flush=True)

    print("\n[SUCCESS] Loss-Prevention Hardware Sync Cycle Complete.", flush=True)

if __name__ == "__main__":
    import argparse
    parser = argparse.ArgumentParser()
    parser.add_argument('--devices', type=str, help='Comma-separated list of device names to sync')
    args = parser.parse_args()
    
    sync_hardware_to_oracle(device_filter=args.devices)
