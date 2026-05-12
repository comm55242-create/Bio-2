"""
Configuration for zk_sync middleware.
Loads data from .env and exports/device_master_list.csv
"""
import os
import csv
import oracledb
from pathlib import Path

try:
    # Point directly to the 64-bit Oracle 19c Client library found on Server 20
    oracledb.init_oracle_client(lib_dir=r"C:\oracle\instantclient_19_30")
    print("Oracle Thick Mode Enabled (using C:\\oracle\\instantclient_19_30).")
except Exception as e:
    print(f"Notice: Oracle Thick Mode initialization: {e}")


# ========================================
# Oracle Database Connection (For Device List)
# ========================================
ORACLE_USER = "system"
ORACLE_PASS = "Me1c0m"
ORACLE_DSN  = "192.168.0.20:1521/XE"

DEVICES = {}

def load_devices_from_oracle():
    """
    Fetches the active device list directly from Oracle Server 20.
    Replaces the legacy CSV-based loading.
    """
    global DEVICES
    print(f"Connecting to Oracle to fetch device list...")
    try:
        conn = oracledb.connect(user=ORACLE_USER, password=ORACLE_PASS, dsn=ORACLE_DSN)
        cursor = conn.cursor()
        
        # Query the DEVICES table synced from Server 23
        cursor.execute("SELECT DEVICE_NO, DEVICE_NAME, IP_ADDRESS FROM DEVICES WHERE IP_ADDRESS IS NOT NULL")
        
        rows = cursor.fetchall()
        for row in rows:
            dev_id = int(row[0])
            name   = row[1]
            ip     = row[2]
            
            DEVICES[dev_id] = {
                "ip": ip,
                "port": 4370,
                "model": "ZKTeco",
                "alias": name
            }
        
        cursor.close()
        conn.close()
        print(f"Successfully loaded {len(DEVICES)} devices from Oracle.")
    except Exception as e:
        print(f"Error loading devices from Oracle: {e}")
        # Fallback to a hardcoded emergency list if DB is down
        DEVICES = {
            3: {"ip": "192.168.0.231", "port": 4370, "alias": "CENTURY"},
            4: {"ip": "192.168.0.234", "port": 4370, "alias": "HO2"}
        }

# Execute Load
load_devices_from_oracle()

# Sync settings
TIMEOUT = int(os.environ.get("ZK_TIMEOUT", "5"))
