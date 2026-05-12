#!/usr/bin/env python3
"""
compare_and_report_missing.py

A unified, high-performance script to compare the Manager's raw attendance CSV 
(which contains duplicate punches) against the Pipeline's verified output CSV 
(which is fully deduplicated).

It accurately calculates the number of UNIQUE missing daily punches by using a 
composite key: (Normalized Name, Date (YYYY-MM-DD), Normalized Device Name).
"""

import csv
import sys
import os
from datetime import datetime
from collections import defaultdict

def parse_date(date_str: str) -> str:
    """
    Parses various date/time formats and normalizes them to YYYY-MM-DD.
    Handles Manager formats (e.g. 'M/D/Y H:M') and Pipeline formats ('YYYY-MM-DD').
    """
    date_str = date_str.strip()
    if not date_str:
        return 'INVALID'

    # If it starts with a YYYY-MM-DD pattern (e.g. Pipeline output)
    if '-' in date_str and len(date_str) >= 10:
        try:
            dt = datetime.strptime(date_str[:10], '%Y-%m-%d')
            return dt.strftime('%Y-%m-%d')
        except ValueError:
            pass

    # Clean up slashes to dashes for easier parsing
    clean_str = date_str.replace('/', '-')
    
    # Try multiple formats, especially the unpadded ones Excel likes to output (e.g. 1/7/2026 8:30)
    formats_to_try = [
        '%m-%d-%Y %H:%M',    # 01-07-2026 08:30
        '%m-%d-%Y %H:%M:%S', # 01-07-2026 08:30:00
        '%m-%d-%Y',          # 01-07-2026
        '%m-%d-%y %H:%M',    # 01-07-26 08:30
        '%Y-%m-%d %H:%M:%S', # ISO with time
        '%Y-%m-%d',          # ISO short date
    ]

    for fmt in formats_to_try:
        try:
            dt = datetime.strptime(clean_str, fmt)
            return dt.strftime('%Y-%m-%d')
        except ValueError:
            continue
            
    # Try one more aggressive unpadded strategy for formats like '1-7-2026' where standard %m-%d-%Y might fail
    parts = clean_str.split(' ')[0].split('-')
    if len(parts) == 3:
        try:
            # Assumes mm-dd-yyyy order for standard US Excel output
            m = int(parts[0])
            d = int(parts[1])
            y = int(parts[2])
            if y < 100:
                y += 2000
            return f"{y:04d}-{m:02d}-{d:02d}"
        except ValueError:
            pass

    return 'INVALID'

def normalize_string(val: str) -> str:
    """Standardizes strings for clean comparison."""
    if not val:
        return ''
    return str(val).strip().upper()

def main():
    if len(sys.argv) < 3:
        print("Usage: python compare_and_report_missing.py <ManagerFile.csv> <PipelineFile.csv>")
        sys.exit(1)

    manager_file = sys.argv[1]
    pipeline_file = sys.argv[2]
    output_file = 'missing_users_report.csv'

    if not os.path.exists(manager_file):
        print(f"❌ Manager file not found: {manager_file}")
        sys.exit(1)
    if not os.path.exists(pipeline_file):
        print(f"❌ Pipeline file not found: {pipeline_file}")
        sys.exit(1)

    print("=========================================================")
    print("        ATTENDANCE DATA RECONCILIATION REPORT            ")
    print("=========================================================\n")

    # Tracking sets for deduplicated unique entries
    # A single "entry" is defined strictly by (Name, Date, Device)
    pipeline_unique_keys = set()
    manager_unique_keys = set()
    
    # We want to store the original Manager row data for the missing report
    manager_original_data = {}

    # ---------------------------------------------------------
    # 1. READ PIPELINE FILE (The verified output)
    # ---------------------------------------------------------
    print(f"📖 Scanning Pipeline File: {os.path.basename(pipeline_file)} ...")
    pipeline_raw_rows = 0
    
    with open(pipeline_file, 'r', encoding='utf-8', errors='replace') as pf:
        reader = csv.reader(pf)
        try:
            headers = next(reader) # Skip header
        except StopIteration:
            pass

        # Pipeline Column Assumptions based on standard: 
        # 0=USERID, 1=Name, 2=Date/Time, 3=DevNo, 4=DevName
        for row in reader:
            pipeline_raw_rows += 1
            if len(row) < 5:
                continue
                
            name = normalize_string(row[1])
            date = parse_date(row[2])
            device = normalize_string(row[4])

            if name and date != 'INVALID':
                key = (name, date, device)
                pipeline_unique_keys.add(key)

    print(f"   => Found {pipeline_raw_rows:,} raw rows")
    print(f"   => Resulted in {len(pipeline_unique_keys):,} UNIQUE daily entries\n")

    # ---------------------------------------------------------
    # 2. READ MANAGER FILE (The source of truth that has dupes)
    # ---------------------------------------------------------
    print(f"📖 Scanning Manager File: {os.path.basename(manager_file)} ...")
    manager_raw_rows = 0

    with open(manager_file, 'r', encoding='utf-8', errors='replace') as mf:
        reader = csv.reader(mf)
        try:
            headers = next(reader) # Skip header
        except StopIteration:
            pass

        for row in reader:
            manager_raw_rows += 1
            if len(row) < 5:
                continue

            user_id = row[0].strip()
            raw_name = row[1].strip()
            name = normalize_string(raw_name)
            date = parse_date(row[2])
            device = normalize_string(row[4])

            if name and date != 'INVALID':
                key = (name, date, device)
                
                # If we've already seen this exact person punching at this device today, 
                # we just ignore it (this instantly handles the Manager's duplicates)
                if key not in manager_unique_keys:
                    manager_unique_keys.add(key)
                    # Save the pristine data for the final report output
                    manager_original_data[key] = {
                        'UserID': user_id,
                        'Name': raw_name,
                        'Date': date,
                        'Device': row[4].strip()
                    }

    print(f"   => Found {manager_raw_rows:,} raw rows (contains duplicates)")
    print(f"   => Stripped down to {len(manager_unique_keys):,} UNIQUE daily entries\n")

    # ---------------------------------------------------------
    # 3. COMPARE AND CALCULATE MISSING
    # ---------------------------------------------------------
    print("⚙️  Calculating Differences...")
    
    # The true missing records are the unique entries the Manager has, 
    # but the Pipeline completely missed.
    missing_keys = manager_unique_keys - pipeline_unique_keys
    missing_count = len(missing_keys)

    # ---------------------------------------------------------
    # 4. EXPORT REPORT
    # ---------------------------------------------------------
    if missing_count > 0:
        print(f"   => Writing {missing_count:,} missing records to {output_file}...")
        with open(output_file, 'w', newline='', encoding='utf-8') as out_f:
            writer = csv.writer(out_f)
            writer.writerow(['UserID', 'Name', 'Date', 'Device Name', 'Status'])
            
            # Sort the output by Name, then Date
            sorted_missing = sorted(list(missing_keys), key=lambda k: (k[0], k[1]))
            
            for key in sorted_missing:
                data = manager_original_data[key]
                writer.writerow([
                    data['UserID'],
                    data['Name'],
                    data['Date'],
                    data['Device'],
                    'Totally Missing from Pipeline'
                ])
    else:
        # Just create an empty file with headers to confirm it ran clean
        with open(output_file, 'w', newline='', encoding='utf-8') as out_f:
            writer = csv.writer(out_f)
            writer.writerow(['UserID', 'Name', 'Date', 'Device Name', 'Status'])

    # ---------------------------------------------------------
    # 5. FINAL SUMMARY
    # ---------------------------------------------------------
    print("\n=========================================================")
    print(f" ✅ RECONCILIATION COMPLETE")
    print( "=========================================================")
    print(f" Manager's Unique Entries:   {len(manager_unique_keys):,}")
    print(f" Pipeline's Unique Entries:  {len(pipeline_unique_keys):,}")
    print(f" ❌ TOTAL UNIQUE MISSING:    {missing_count:,}")
    print( "=========================================================\n")
    
    if missing_count == 0:
        print("🎉 INCREDIBLE! The pipeline perfectly captured every single unique")
        print("   daily punch from the manager's file. No missing data!\n")
    else:
        print(f"⚠️ Check '{output_file}' for the exact missing records.\n")

if __name__ == "__main__":
    main()
