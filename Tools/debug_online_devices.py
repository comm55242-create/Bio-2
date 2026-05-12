from zk import ZK
import sys

# Device Config from config.py
DEVICES = {
    'ASH': {'ip': '192.168.9.252', 'port': 4370, 'users': ['60516330', '60616062', 'AF029']},
    'AMA': {'ip': '192.168.61.252', 'port': 4370, 'users': ['AC100', 'AD008']},
    'HAA': {'ip': '192.168.60.252', 'port': 4370, 'users': ['60515796', 'ADN010']},
    'M06': {'ip': '192.168.90.252', 'port': 4370, 'users': ['5960', '6140']}
}

def check_device(name, config):
    print(f"\n[..] Connecting to {name} ({config['ip']})...", flush=True)
    zk = ZK(config['ip'], port=config['port'], timeout=5, password=0, force_udp=False)
    
    try:
        conn = zk.connect()
        print(f"[OK] Connected to {name}.", flush=True)
        
        # 1. Get User List to check if User exists
        print(f"    Fetching Users...", flush=True)
        users = conn.get_users()
        user_map = {u.user_id: u.name for u in users}
        print(f"    Device has {len(users)} users.", flush=True)
        
        for target_user in config['users']:
            if target_user in user_map:
                print(f"    [FOUND] User {target_user} exists (Name: {user_map[target_user]})", flush=True)
            else:
                print(f"    [MISSING] User {target_user} NOT FOUND on device.", flush=True)

        # 2. Get Attendance to see recent punches
        print(f"    Fetching Attendance Logs...", flush=True)
        logs = conn.get_attendance()
        print(f"    Device has {len(logs)} records.", flush=True)
        
        # Check last few logs
        if logs:
            last_date = logs[-1].timestamp
            print(f"    Last Log Date: {last_date}", flush=True)
        
        conn.disconnect()
        
    except Exception as e:
        print(f"[FAIL] Could not connect to {name}: {e}", flush=True)

if __name__ == "__main__":
    print("Starting Multi-Device Debug...", flush=True)
    for name, config in DEVICES.items():
        check_device(name, config)
    print("\nDone.", flush=True)
