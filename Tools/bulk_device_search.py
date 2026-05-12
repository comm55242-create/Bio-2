"""
bulk_device_search.py
Purpose: Connect to ZKTeco devices and search for missing records in BULK.
         Instead of connecting once per user, connects ONCE per device, 
         pulls ALL attendance data, and matches ALL users at once.

Usage: python bulk_device_search.py <device_name> <badges_json_file> --json
       The badges_json_file contains: {"badges": {"USERNAME": "BADGE123", ...}, "dates": ["2026-01-21 08:48", ...]}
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


def bulk_search(device_name, search_data_file, json_mode):
    devices = load_devices()
    device_key = device_name.upper()
    
    if device_key not in devices:
        matches = [k for k in devices if device_key in k]
        if len(matches) == 1:
            device_key = matches[0]
        else:
            print(json.dumps({"error": f"Device '{device_name}' not found.", "found": [], "not_found_count": 0}))
            return
    
    dev = devices[device_key]
    ip = dev["ip"]
    alias = dev["alias"]
    
    # Load search data
    with open(search_data_file, 'r') as f:
        search_data = json.load(f)
    
    badge_map = search_data.get("badges", {})  # USERNAME -> BADGE
    target_records = search_data.get("records", [])  # [{name, date, deviceName}, ...]
    
    # Build lookup: set of (badge_or_uid, date_minute_str)
    targets = set()
    badge_to_name = {}
    for rec in target_records:
        uname = rec["name"].upper()
        badge = badge_map.get(uname, "")
        date_key = rec["date"][:16]  # minute precision
        if badge:
            targets.add((badge, date_key))
            badge_to_name[badge] = uname
        targets.add((uname, date_key))
    
    # Connect to device ONCE
    zk = ZK(ip, port=dev["port"], timeout=30, password=0, force_udp=False)
    
    try:
        conn = zk.connect()
        
        # Get users to build UID -> Name/Badge mapping
        users = conn.get_users()
        uid_to_name = {}
        uid_to_badge = {}
        for u in users:
            uid = str(u.user_id)
            name = (u.name if hasattr(u, 'name') else '').upper()
            uid_to_name[uid] = name
            uid_to_badge[uid] = uid  # badge is the user_id on device
        
        # Get ALL attendance logs at once
        logs = conn.get_attendance()
        
        conn.enable_device()
        conn.disconnect()
        
        # Match: for each log, check if it matches any target
        found = []
        found_keys = set()
        
        for log in logs:
            uid = str(getattr(log, 'user_id', '') or getattr(log, 'userid', '') or log.uid)
            ts = str(log.timestamp)[:16]  # minute precision
            name = uid_to_name.get(uid, uid).upper()
            
            # Check by badge/uid
            key1 = (uid, ts)
            key2 = (name, ts)
            
            if key1 in targets or key2 in targets:
                real_name = uid_to_name.get(uid, badge_to_name.get(uid, uid))
                found_key = f"{uid}|{ts}"
                if found_key not in found_keys:
                    found_keys.add(found_key)
                    found.append({
                        "badge": uid,
                        "name": real_name,
                        "date": str(log.timestamp),
                        "deviceName": alias,
                        "deviceNo": dev.get("id", "")
                    })
        
        print(json.dumps({
            "device": alias,
            "ip": ip,
            "total_device_records": len(logs),
            "total_users_on_device": len(users),
            "searched": len(target_records),
            "found": found,
            "found_count": len(found),
            "error": None
        }))
        
    except Exception as e:
        print(json.dumps({
            "device": alias,
            "ip": ip,
            "error": f"Failed to connect: {str(e)}",
            "found": [],
            "found_count": 0
        }))


if __name__ == "__main__":
    json_mode = '--json' in sys.argv
    clean_args = [a for a in sys.argv[1:] if a != '--json']
    
    if len(clean_args) >= 2:
        bulk_search(clean_args[0], clean_args[1], json_mode)
    else:
        print("Usage: python bulk_device_search.py <device_name> <search_data.json> --json")
