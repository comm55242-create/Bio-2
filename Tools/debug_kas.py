import sys
from zk import ZK, const

ip = "192.168.95.252"
port = 4370

print(f"Connecting to KAS ({ip})...")

zk = ZK(ip, port=port, timeout=10, password=0, force_udp=False, ommit_ping=False)
conn = None

try:
    conn = zk.connect()
    print("Connected! Fetching attendance...")
    attendance = conn.get_attendance()
    
    total = len(attendance)
    print(f"Total Records on Device: {total}")
    
    if total > 0:
        print("Last 10 Records:")
        for att in attendance[-10:]:
            print(f"  {att.timestamp} | User: {att.user_id} | Status: {att.status}")
    else:
        print("Device Log is EMPTY.")

except Exception as e:
    print(f"Error: {e}")
finally:
    if conn:
        conn.disconnect()
