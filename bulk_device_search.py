"""
bulk_device_search.py
Purpose: Search a specific ZKTeco device for missing attendance records.
Called by recover_missing_stream.php during the device recovery process.

Usage: python bulk_device_search.py <DEVICE_NAME> <search_data.json> --json
"""

import sys
import os
import json
import socket
import datetime

# Short timeout for device connections (15 seconds)
socket.setdefaulttimeout(15.0)

try:
    import oracledb
except ImportError:
    oracledb = None

try:
    from zk import ZK
except ImportError:
    print(json.dumps({"error": "Missing 'pyzk' package. Install with: pip install pyzk"}))
    sys.exit(1)

# Oracle Config (same as pipeline)
ORACLE_USER = "system"
ORACLE_PASS = "Me1c0m"
ORACLE_DSN  = "192.168.0.20:1521/XE"

def init_oracle():
    """Initialize Oracle thick mode."""
    if not oracledb:
        return False
    try:
        oracledb.init_oracle_client()
        return True
    except:
        for alt in [r"C:\oracle\instantclient_12_1", r"C:\oracle\instantclient_19_3"]:
            if os.path.exists(alt):
                try:
                    oracledb.init_oracle_client(lib_dir=alt)
                    return True
                except:
                    continue
        return False

def get_device_info(device_name):
    """Look up device IP and port from Oracle DEVICES table."""
    if not oracledb:
        return None
    try:
        conn = oracledb.connect(user=ORACLE_USER, password=ORACLE_PASS, dsn=ORACLE_DSN)
        cursor = conn.cursor()
        cursor.execute(
            "SELECT DEVICE_NO, IP_ADDRESS, PORT FROM DEVICES WHERE UPPER(NAME) = :1 AND STATUS != 'Retired'",
            [device_name.upper()]
        )
        row = cursor.fetchone()
        cursor.close()
        conn.close()
        if row:
            return {'device_no': int(row[0]), 'ip': row[1], 'port': int(row[2]) if row[2] else 4370}
        return None
    except Exception as e:
        return None

def search_device(device_name, search_file):
    """Connect to a device and search for missing records."""
    
    # Load search data
    try:
        with open(search_file, 'r') as f:
            search_data = json.load(f)
    except Exception as e:
        return {"error": f"Cannot read search file: {e}", "found": [], "not_found": [], "total_device_records": 0}
    
    badge_map = search_data.get('badges', {})
    records_to_find = search_data.get('records', [])
    
    if not records_to_find:
        return {"error": "No records to search for", "found": [], "not_found": [], "total_device_records": 0}
    
    # Initialize Oracle for device lookup
    init_oracle()
    
    # Get device connection info from Oracle
    dev_info = get_device_info(device_name)
    if not dev_info:
        return {
            "error": f"Device '{device_name}' not found in Oracle DEVICES table",
            "found": [], "not_found": records_to_find,
            "total_device_records": 0,
            "online": False
        }
    
    ip = dev_info['ip']
    port = dev_info['port']
    device_no = dev_info['device_no']
    
    # Connect to the device
    zk = ZK(ip, port=port, timeout=15)
    conn = None
    
    try:
        conn = zk.connect()
    except Exception as e:
        return {
            "error": f"OFFLINE - Cannot connect to {device_name} ({ip}:{port}): {e}",
            "found": [], "not_found": records_to_find,
            "total_device_records": 0,
            "online": False
        }
    
    # Device is ONLINE — fetch all attendance logs
    try:
        # Extend timeout for data retrieval
        conn.timeout = 300.0
        attendances = conn.get_attendance()
        conn.disconnect()
    except Exception as e:
        if conn:
            try: conn.disconnect()
            except: pass
        return {
            "error": f"ONLINE but failed to read data from {device_name}: {e}",
            "found": [], "not_found": records_to_find,
            "total_device_records": 0,
            "online": True
        }
    
    total_on_device = len(attendances) if attendances else 0
    
    if not attendances:
        return {
            "error": None,
            "found": [], "not_found": records_to_find,
            "total_device_records": 0,
            "online": True,
            "message": f"Device {device_name} is ONLINE but has 0 records in memory"
        }
    
    # Build a lookup map from device data: key = "BADGE|YYYY-MM-DD HH:MM"
    device_map = {}
    for att in attendances:
        badge = str(att.user_id).strip()
        if att.timestamp:
            ts = att.timestamp.strftime('%Y-%m-%d %H:%M')
            key = f"{badge}|{ts}"
            device_map[key] = {
                'badge': badge,
                'date': att.timestamp.strftime('%Y-%m-%d %H:%M:%S'),
                'deviceNo': str(device_no),
                'deviceName': device_name
            }
    
    # Now search for missing records
    found = []
    not_found = []
    
    for rec in records_to_find:
        name = rec.get('name', '').upper().strip()
        date_str = rec.get('date', '')[:16]  # YYYY-MM-DD HH:MM
        
        # Try to find the badge for this person
        badge = badge_map.get(name, '')
        
        matched = False
        matched_record = None
        
        # Try matching by badge + time
        if badge:
            key = f"{badge}|{date_str}"
            if key in device_map:
                matched_record = device_map[key]
                matched = True
        
        # If no badge match, try brute-force by time with all badges for this name
        if not matched:
            for b_name, b_badge in badge_map.items():
                if b_name == name:
                    key = f"{b_badge}|{date_str}"
                    if key in device_map:
                        matched_record = device_map[key]
                        matched = True
                        break
        
        if matched and matched_record:
            # CRITICAL: Include the original search name so PHP can match
            # results back to the correct person
            found_entry = dict(matched_record)
            found_entry['searchName'] = name
            found_entry['searchDate'] = date_str
            found.append(found_entry)
        else:
            not_found.append(rec)
    
    return {
        "error": None,
        "found": found,
        "not_found": not_found,
        "total_device_records": total_on_device,
        "online": True
    }

# ============================================================
# MAIN
# ============================================================
if __name__ == '__main__':
    if len(sys.argv) < 3:
        print(json.dumps({"error": "Usage: python bulk_device_search.py <DEVICE_NAME> <search_data.json> [--json]"}))
        sys.exit(1)
    
    device_name = sys.argv[1]
    search_file = sys.argv[2]
    
    result = search_device(device_name, search_file)
    print(json.dumps(result))
