import csv
import subprocess
import datetime
import os
import concurrent.futures

# Paths
dev_csv = r'C:\Users\USER\Workspaces\htdocs\bio-2\automation\exports\device_master_list_synced.csv'
if not os.path.exists(dev_csv):
    dev_csv = r'C:\Users\USER\Workspaces\htdocs\bio-2\automation\exports\device_master_list.csv'

status_csv = r'C:\Users\USER\Workspaces\htdocs\bio-2\automation\exports\device_status.csv'

# 1. Load Last Successes
last_online = {}
if os.path.exists(status_csv):
    with open(status_csv, 'r', encoding='utf-8') as f:
        reader = csv.reader(f)
        next(reader, None)
        for row in reader:
             if len(row) >= 5:
                  last_online[row[0].strip()] = row[4].strip()

# 2. Load Devices
devices = []
if os.path.exists(dev_csv):
    with open(dev_csv, 'r', encoding='utf-8') as f:
        reader = csv.reader(f)
        next(reader, None)
        seen = set()
        for row in reader:
             if len(row) >= 3:
                  name = row[1].strip()
                  ip = row[2].strip()
                  if ip not in seen:
                       seen.add(ip)
                       devices.append({'name': name, 'ip': ip})

# 3. Ping Worker
def ping_device(d):
    ip = d['ip']
    # 1 second timeout
    res = subprocess.run(f"ping -n 1 -w 1000 {ip}", shell=True, capture_output=True, text=True)
    is_online = "TTL=" in res.stdout
    d['online'] = is_online
    return d

# 4. Run Concurrent Pings
print(f"Pinging {len(devices)} devices concurrently...")
with concurrent.futures.ThreadPoolExecutor(max_workers=20) as executor:
    results = list(executor.map(ping_device, devices))

# 5. Calculate Downtime
now = datetime.datetime.now()
print("\n--- DEVICES OFFLINE FOR >= 1 DAY ---")
print(f"{'IP':<16} | {'Name':<25} | {'Last Online':<20} | Days Offline")
print("-" * 75)

count = 0
for r in results:
    ip = r['ip']
    last_success = last_online.get(ip, 'Unknown')
    
    if r['online']:
         continue  # Skip online devices
         
    # Device IS Offline
    days_offline = 'Unknown'
    if last_success and last_success not in ('Unknown', 'Never', ''):
         try:
              # last_success looks like '2026-03-19 15:10:00'
              last_date = datetime.datetime.strptime(last_success, '%Y-%m-%d %H:%M:%S')
              delta = now - last_date
              days_offline = delta.days
         except Exception:
              # Fallback for old format '2026-03-19'
              try:
                   last_date = datetime.datetime.strptime(last_success, '%Y-%m-%d')
                   days = (now.date() - last_date.date()).days
                   days_offline = days
              except Exception:
                   pass

    # Filter >= 1 or 2 days
    if days_offline == 'Unknown' or (isinstance(days_offline, int) and days_offline >= 1):
         print(f"{ip:<16} | {r['name']:<25} | {last_success:<20} | {days_offline}")
         count += 1

print(f"\nTotal Offline devices found: {count}")
