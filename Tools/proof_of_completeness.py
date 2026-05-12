# proof_of_completeness.py
import csv
import sys

def run_proof():
    mgr_file = "C:\\Users\\USER\\Workspaces\\htdocs\\bio-2\\automation\\ALL.csv"
    sys_file = "C:\\Users\\Administrator\\Desktop\\Attendance\\ATTENDANCE_RANGE_BADGES_2026-01-21_to_2026-02-20.csv"
    
    print("Loading Manager File (Target)...")
    mgr_set = set()
    with open(mgr_file, 'r', encoding='utf-8') as f:
        reader = csv.reader(f)
        next(reader) # skip
        for row in reader:
            if len(row) >= 4:
                # Mgr: ID, Name, Date/Time, Device
                uid = row[0].strip()
                dt = row[2].strip() 
                # Normalize time format for comparison (e.g. 2026-01-21 19:43:50 or 01/21/2026)
                # Just use pure string for now to see exact matches
                mgr_set.add(f"{uid}|{dt}")
                
    print(f"Loaded {len(mgr_set)} unique user+time events from Manager.')")
    
    print("Loading Database Export (Source)...")
    sys_set = set()
    with open(sys_file, 'r', encoding='utf-8') as f:
        reader = csv.reader(f)
        next(reader)
        for row in reader:
            if len(row) >= 3:
                # Sys: USERID, Name, Date/Time
                uid = row[0].strip()
                dt = row[2].strip()
                sys_set.add(f"{uid}|{dt}")
                
    print(f"Loaded {len(sys_set)} unique user+time events from Database.')")
    
    missing = mgr_set - sys_set
    print(f"\nRESULTS:")
    print(f"Total Missing Logs: {len(missing)}")
    if len(missing) == 0:
        print("✅ SUCCESS! Every single log in the manager's CSV exists in the Oracle database perfectly.")
    else:
        print(f"❌ Found {len(missing)} missing logs. Example:")
        for m in list(missing)[:5]:
            print(" -", m)

if __name__ == '__main__':
    run_proof()
