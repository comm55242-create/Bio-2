
import sys
import os
try:
    from zk import ZK
except ImportError:
    print("Missing 'pyzk'. Run: pip install pyzk")
    sys.exit(1)

# HAA Settings (Hardcoded for debug)
IP = "192.168.60.252"
PORT = 4370
TIMEOUT = 60 # Extended timeout

print(f"--- Debugging HAA Device ({IP}) ---")
print("1. Connecting...")

zk = ZK(IP, port=PORT, timeout=TIMEOUT, password=0, force_udp=False)
try:
    conn = zk.connect()
    print("2. Connected Successfully!")
    
    # Check User count
    users = conn.get_users()
    print(f"3. User Count: {len(users)}")
    
    # Check Attendance count
    print("4. Fetching Attendance Logs...")
    logs = conn.get_attendance()
    print(f"5. Log Count: {len(logs)}")
    
    if len(logs) > 0:
        print("\n--- First 5 Logs ---")
        for log in logs[:5]:
            print(f"  User: {log.user_id}, Time: {log.timestamp}, Status: {log.status}")
            
        print("\n--- Last 5 Logs ---")
        for log in logs[-5:]:
            print(f"  User: {log.user_id}, Time: {log.timestamp}, Status: {log.status}")
    else:
        print("⚠️  Detailed Warning: Device returned 0 logs.")
        
    conn.disconnect()
    
except Exception as e:
    print(f"\n❌ ERROR: {e}")
