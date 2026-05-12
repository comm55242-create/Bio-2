
import sys
import datetime
from zk import ZK

# Hardcoded KAS Config
DEVICES = {
    999: {'ip': '192.168.95.252', 'port': 4370, 'alias': 'KAS'}
}

def debug_kas():
    print("Starting KAS Debug...", flush=True)
    
    for did, d in DEVICES.items():
        ip = d['ip']
        port = d['port']
        alias = d['alias']
        
        print(f"[..] Connecting to {alias} ({ip})...", flush=True)
        
        zk = ZK(ip, port=port, timeout=10, password=0, force_udp=False)
        
        try:
            conn = zk.connect()
            print(f"[OK] Connected to {alias}.", flush=True)
            
            # Fetch Attendance
            logs = conn.get_attendance()
            print(f"[OK] Fetched {len(logs)} records.", flush=True)
            
            if logs:
                print("Last 5 Logs:", flush=True)
                for log in logs[-5:]:
                    print(f"  Result: User={log.user_id} Time={log.timestamp}", flush=True)
            else:
                print("  [WARNING] No logs found on device.", flush=True)

            conn.disconnect()
            
        except Exception as e:
            print(f"[--] Connection Failed: {e}", flush=True)

if __name__ == "__main__":
    debug_kas()
