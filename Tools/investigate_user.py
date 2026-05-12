"""
investigate_user.py
Purpose: Connect to a specific ZKTeco device and pull attendance data 
         for a specific user. Outputs pipeline-format CSV.

Usage: python investigate_user.py <device_name> <user_name> [--from YYYY-MM-DD] [--to YYYY-MM-DD] [--json]
       python investigate_user.py --list-devices [--json]
"""

import sys
import csv
import os
import json
import socket
import datetime

socket.setdefaulttimeout(120.0)

try:
    from zk import ZK
except ImportError:
    print(json.dumps({"error": "Missing 'pyzk' package. Install with: pip install pyzk"}))
    sys.exit(1)

SCRIPT_DIR = os.path.dirname(os.path.abspath(__file__))
EXPORT_DIR = os.path.join(SCRIPT_DIR, "exports")

def load_devices():
    """Load device list from CSV."""
    devices = {}
    synced = os.path.join(EXPORT_DIR, "device_master_list_synced.csv")
    original = os.path.join(EXPORT_DIR, "device_master_list.csv")
    csv_path = synced if os.path.exists(synced) else original
    
    if not os.path.exists(csv_path):
        return devices
    
    with open(csv_path, 'r') as f:
        reader = csv.DictReader(f)
        for row in reader:
            name = row.get('DEVICE_NAME', '').strip().upper()
            ip = row.get('IP', '').strip()
            dev_id = row.get('DEVICE_ID', '').strip()
            if name and ip:
                devices[name] = {"ip": ip, "port": 4370, "alias": row.get('DEVICE_NAME', '').strip(), "id": dev_id}
    return devices

def list_devices_action(json_mode):
    devices = load_devices()
    if json_mode:
        dev_list = [{"name": v["alias"], "ip": v["ip"], "id": v["id"]} for k, v in devices.items()]
        print(json.dumps({"devices": dev_list}))
    else:
        print(f"Found {len(devices)} devices:")
        for k, v in devices.items():
            print(f"  {v['id']:>3}  {v['alias']:<20}  {v['ip']}")

def investigate_user(device_name, user_name, date_from, date_to, json_mode):
    devices = load_devices()
    device_key = device_name.upper()
    
    if device_key not in devices:
        # Try partial match
        matches = [k for k in devices if device_key in k]
        if len(matches) == 1:
            device_key = matches[0]
        elif len(matches) > 1:
            msg = f"Multiple devices match '{device_name}': {', '.join(devices[m]['alias'] for m in matches)}"
            if json_mode: print(json.dumps({"error": msg}))
            else: print(f"Error: {msg}")
            return
        else:
            msg = f"Device '{device_name}' not found. Use --list-devices to see available devices."
            if json_mode: print(json.dumps({"error": msg}))
            else: print(f"Error: {msg}")
            return
    
    dev = devices[device_key]
    ip = dev["ip"]
    alias = dev["alias"]
    user_search = user_name.upper()
    
    if not json_mode:
        print(f"Connecting to {alias} ({ip})...")
    
    zk = ZK(ip, port=dev["port"], timeout=30, password=0, force_udp=False)
    
    try:
        conn = zk.connect()
        
        # Get users to build UserID -> Name mapping
        users = conn.get_users()
        user_map = {}
        for u in users:
            uid = str(u.user_id)
            name = u.name if hasattr(u, 'name') else ''
            user_map[uid] = name
        
        # Get all attendance logs
        logs = conn.get_attendance()
        
        conn.enable_device()
        conn.disconnect()
        
        if not json_mode:
            print(f"Fetched {len(logs)} total records from {alias}.")
            print(f"Searching for user matching '{user_name}'...")
        
        # Filter by user name (search in user_map values, or by user_id directly)
        matching_uids = set()
        for uid, name in user_map.items():
            if user_search in name.upper() or user_search == uid:
                matching_uids.add(uid)
        
        # Also check if user_name is a numeric ID
        if user_name.strip().isdigit():
            matching_uids.add(user_name.strip())
        
        # Filter logs
        matched_records = []
        for log in logs:
            uid = str(getattr(log, 'user_id', '') or getattr(log, 'userid', '') or log.uid)
            if uid in matching_uids:
                ts = log.timestamp
                # Apply date filter
                if date_from:
                    try:
                        df = datetime.datetime.strptime(date_from, '%Y-%m-%d')
                        if ts < df:
                            continue
                    except: pass
                if date_to:
                    try:
                        dt = datetime.datetime.strptime(date_to, '%Y-%m-%d') + datetime.timedelta(days=1)
                        if ts >= dt:
                            continue
                    except: pass
                
                name = user_map.get(uid, uid)
                matched_records.append({
                    'USERID': uid,
                    'Name': name,
                    'Date/Time': str(ts),
                    'DeviceNo': dev.get("id", ""),
                    'DeviceName': alias
                })
        
        if not json_mode:
            print(f"Found {len(matched_records)} records for user '{user_name}'")
        
        # Write CSV
        out_file = os.path.join(SCRIPT_DIR, f"investigation_{alias}_{user_name}.csv")
        with open(out_file, 'w', newline='') as f:
            writer = csv.DictWriter(f, fieldnames=['USERID', 'Name', 'Date/Time', 'DeviceNo', 'DeviceName'])
            writer.writeheader()
            for rec in matched_records:
                writer.writerow(rec)
        
        if json_mode:
            print(json.dumps({
                "device": alias,
                "ip": ip,
                "user": user_name,
                "date_from": date_from or "all",
                "date_to": date_to or "all",
                "total_device_records": len(logs),
                "matched_records": len(matched_records),
                "file": os.path.basename(out_file),
                "filepath": out_file,
                "sample": matched_records[:10]
            }))
        else:
            print(f"Saved to: {out_file}")
            print(f"\nSample records:")
            for r in matched_records[:5]:
                print(f"  {r['USERID']}  {r['Name']}  {r['Date/Time']}  {r['DeviceName']}")
        
    except Exception as e:
        msg = f"Failed to connect to {alias} ({ip}): {str(e)}"
        if json_mode: print(json.dumps({"error": msg}))
        else: print(f"Error: {msg}")

if __name__ == "__main__":
    json_mode = '--json' in sys.argv
    
    # Parse --from and --to
    date_from = None
    date_to = None
    clean_args = []
    skip_next = False
    for i, a in enumerate(sys.argv[1:], 1):
        if skip_next:
            skip_next = False
            continue
        if a == '--json' or a == '--list-devices':
            continue
        if a == '--from' and i + 1 < len(sys.argv):
            date_from = sys.argv[i + 1]
            skip_next = True
            continue
        if a == '--to' and i + 1 < len(sys.argv):
            date_to = sys.argv[i + 1]
            skip_next = True
            continue
        clean_args.append(a)
    
    if '--list-devices' in sys.argv:
        list_devices_action(json_mode)
    elif len(clean_args) >= 2:
        investigate_user(clean_args[0], clean_args[1], date_from, date_to, json_mode)
    else:
        print("Usage: python investigate_user.py <device_name> <user_name> [--from YYYY-MM-DD] [--to YYYY-MM-DD] [--json]")
        print("       python investigate_user.py --list-devices [--json]")
