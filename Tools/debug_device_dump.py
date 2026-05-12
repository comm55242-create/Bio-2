from zk import ZK
import sys

# Target Configuration (Edit this as needed)
CONFIG = {
    'HAA': {'ip': '192.168.60.252', 'action': 'dump_logs', 'target_id': '326119'}
}

def run():
    print("Starting Device Debug Dump...")
    
    for name, device in CONFIG.items():
        ip = device['ip']
        port = 4370
        action = device.get('action', 'dump_users')
        target_id = device.get('target_id', None)
        
        print(f"\n--- {name} ({ip}) ---")
        
        zk = ZK(ip, port=port, timeout=10, password=0, force_udp=False, ommit_ping=False)
        try:
            conn = zk.connect()
            print("Connected.")
            
            if action == 'dump_users':
                print("Fetching User List...")
                users = conn.get_users()
                print(f"Found {len(users)} users. Listing first 20 and searching for matches...")
                
                # Show first 20 just in case
                for i, u in enumerate(users):
                    if i < 20:
                        print(f"  ID: {u.user_id} | Name: {u.name} | Card: {u.card}")
                
                # Search for Suspicious Names
                targets = ['AC', 'AD', 'AF', '605']
                print(f"\nSearching for names containing {targets}...")
                for u in users:
                    for t in targets:
                        if t in u.name:
                            print(f"  MATCH: ID={u.user_id} Name={u.name}")
                            break
                            
            elif action == 'dump_logs':
                if not target_id:
                    print("Error: 'dump_logs' requires 'target_id'.")
                    continue
                    
                print(f"Fetching Logs for User {target_id}...")
                logs = conn.get_attendance()
                user_logs = [l for l in logs if l.user_id == target_id]
                
                print(f"Found {len(user_logs)} logs for user {target_id}.")
                # Sort by time
                user_logs.sort(key=lambda x: x.timestamp)
                
                for l in user_logs:
                    print(f"  {l.timestamp} | ID: {l.user_id}")
                    
            conn.disconnect()
            
        except Exception as e:
            print(f"[ERROR] Could not connect/fetch: {e}")

if __name__ == "__main__":
    run()
