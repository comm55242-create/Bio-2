print("STARTING DEBUG SCRIPT...")
import sys
from zk import ZK, const

# Usage: python debug_device_user.py <IP> <UserID>
if len(sys.argv) < 3:
    print("Usage: python debug_device_user.py <IP> <UserID>")
    sys.exit(1)

ip = sys.argv[1]
user_id = sys.argv[2]

print(f"Connecting to {ip} for User {user_id}...")

conn = None
zk = ZK(ip, port=4370, timeout=10, password=0, force_udp=False, ommit_ping=False)

try:
    conn = zk.connect()
    print("Connected. Fetching attendance...")
    attendance = conn.get_attendance()
    
    found = 0
    print(f"\n--- Logs for User {user_id} ---")
    for att in attendance:
        if str(att.user_id) == str(user_id):
            print(f"  {att.timestamp} | Verify: {att.user_id} | Status: {att.status} | Punch: {att.punch}")
            found += 1
            
    print(f"\nTotal Records Found: {found}")

except Exception as e:
    print(f"Error: {e}")
finally:
    if conn:
        conn.disconnect()
