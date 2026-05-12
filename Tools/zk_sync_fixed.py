#!/usr/bin/env python3
"""
zk_sqlserver_sync.py
Middleware to sync ZKTeco devices with SQL Server (att2000SQL1).

Maps ZKTeco device data to SQL Server tables:
- Users -> USERINFO
- Attendance Logs -> CHECKINOUT  
- Devices -> MACHINES

Supports:
--scan          List configured devices
--test          Test device connections
--pull-users    Pull users from devices to SQL Server
--pull-logs     Pull attendance logs from devices to SQL Server
--device-info   Get device info and save to database
--sync-time     Sync device time with server
--push-user     Push user from SQL Server to device
"""

import argparse
import sys
import pyodbc
from datetime import datetime
from typing import Optional, Dict, Any, List

# Try to import ZK library
try:
    from zk import ZK
except ImportError:
    print("Missing 'pyzk' package. Install with: pip install pyzk")
    sys.exit(1)

# =============================
# Configuration
# =============================
SQL_SERVER = "(local)"
SQL_DATABASE = "att2000SQL1"
SQL_DRIVER = "{ODBC Driver 17 for SQL Server}"

# Import device configuration from existing config.py
try:
    from config import DEVICES, TIMEOUT
except ImportError:
    print("Warning: config.py not found, using defaults")
    DEVICES = {
        1: {"ip": "10.10.1.157", "port": 4370, "model": "iFace302"},
    }
    TIMEOUT = 5


# =============================
# Database Connection
# =============================
def get_db_conn() -> pyodbc.Connection:
    """Get SQL Server connection using Windows Authentication"""
    connection_string = (
        f"DRIVER={SQL_DRIVER};"
        f"SERVER={SQL_SERVER};"
        f"DATABASE={SQL_DATABASE};"
        "Trusted_Connection=yes;"
        "TrustServerCertificate=yes;"
    )
    return pyodbc.connect(connection_string)


# =============================
# Get All Devices from Database
# =============================
def get_all_devices_from_db() -> dict:
    """Get all enabled devices from MACHINES table in att2000SQL1 database"""
    conn_str = (
        f"DRIVER={SQL_DRIVER};"
        f"SERVER={SQL_SERVER};"
        "DATABASE=att2000SQL1;"
        "Trusted_Connection=yes;"
        "TrustServerCertificate=yes;"
    )
    try:
        conn = pyodbc.connect(conn_str)
        cursor = conn.cursor()
        cursor.execute("""
            SELECT ID, MachineAlias, IP, Port 
            FROM MACHINES 
            WHERE Enabled = 1 AND IP IS NOT NULL AND IP != ''
            ORDER BY ID
        """)
        
        devices = {}
        for row in cursor.fetchall():
            devices[row.ID] = {
                "ip": row.IP,
                "port": row.Port or 4370,
                "alias": row.MachineAlias or f"Device {row.ID}"
            }
        
        cursor.close()
        conn.close()
        return devices
    except Exception as e:
        print(f"[ERROR] Failed to get devices from database: {e}")
        return DEVICES  # Fallback to config


# =============================
# Utility Functions
# =============================
def scan_devices():
    """List all devices from database"""
    print("Fetching devices from database...")
    db_devices = get_all_devices_from_db()
    print(f"Found {len(db_devices)} enabled devices:")
    for did, d in db_devices.items():
        print(f"  ID={did} IP={d['ip']} PORT={d.get('port', 4370)} ALIAS={d.get('alias', 'Unknown')}")


def test_connection():
    """Test connection to all devices from database"""
    import socket
    
    db_devices = get_all_devices_from_db()
    print(f"Testing {len(db_devices)} devices from database...")
    
    connected = 0
    failed = 0
    
    for did, d in db_devices.items():
        alias = d.get('alias', f'Device {did}')
        ip = d['ip']
        port = d.get('port', 4370)
        
        # Quick port check first
        try:
            sock = socket.socket(socket.AF_INET, socket.SOCK_STREAM)
            sock.settimeout(2)
            sock.connect((ip, port))
            sock.close()
        except:
            print(f"[--] {alias} ({ip}) - Unreachable")
            failed += 1
            continue
        
        zk = ZK(ip, port=port, timeout=5, password=0, force_udp=False)
        try:
            conn = zk.connect()
            print(f"[OK] {alias} ({ip}) - Connected")
            conn.disconnect()
            connected += 1
        except Exception as e:
            print(f"[--] {alias} ({ip}) - Connection failed: {e}")
            failed += 1
    
    print(f"\nSummary: {connected} connected, {failed} failed out of {len(db_devices)} devices")


# =============================
# Pull Users from Device to SQL Server
# =============================
def pull_users(device_id: Optional[int] = None):
    """Pull users from ZKTeco device(s) and save to USERINFO table"""
    import socket
    
    conn = get_db_conn()
    cursor = conn.cursor()
    
    # Get all devices from database
    all_devices = get_all_devices_from_db()
    
    if device_id:
        if device_id in all_devices:
            targets = {device_id: all_devices[device_id]}
        else:
            print(f"[ERROR] Device {device_id} not found in database")
            return
    else:
        targets = all_devices
    
    print(f"Syncing users from {len(targets)} device(s)...")
    
    for did, d in targets.items():
        alias = d.get('alias', f'Device {did}')
        ip = d['ip']
        port = d.get('port', 4370)
        
        # Quick port check first
        try:
            sock = socket.socket(socket.AF_INET, socket.SOCK_STREAM)
            sock.settimeout(2)
            sock.connect((ip, port))
            sock.close()
        except:
            print(f"[--] {alias} ({ip}) - Unreachable")
            continue
        
        print(f"\n[..] Connecting to {alias} ({ip}) for users...")
        zk = ZK(ip, port=port, timeout=5, password=0, force_udp=False)
        
        try:
            cl = zk.connect()
            cl.disable_device()
            
            users = cl.get_users()
            print(f"Fetched {len(users)} users from device")
            
            new_count = 0
            update_count = 0
            user_updates_count = 0
            
            for u in users:
                # Get user attributes from ZK device
                badge = getattr(u, 'userid', None) or getattr(u, 'user_id', None) or str(u.uid)
                name = getattr(u, 'name', '') or ''
                privilege = getattr(u, 'privilege', 0) or 0
                password = getattr(u, 'password', '') or ''
                cardno = getattr(u, 'card', None) or getattr(u, 'cardnumber', None)
                
                try:
                    # Check if user exists in USERINFO by Name
                    cursor.execute(
                        "SELECT USERID FROM USERINFO WHERE Badgenumber = ?",
                        (badge,)
                    )
                    existing = cursor.fetchone()
                    
                    if existing:
                        db_userid = existing[0]
                        # Update existing user
                        cursor.execute("""
                            UPDATE USERINFO SET
                                street = ?,
                                SECURITYFLAGS = ?,
                                PASSWORD = ?,
                                CardNo = ?
                            WHERE Badgenumber = ?
                        """, (name, privilege, password, cardno, badge))
                        update_count += 1
                    else:
                        # Insert new user - USERID is auto-generated
                        cursor.execute("""
                            INSERT INTO USERINFO (
                                [Badgenumber], [Name], SECURITYFLAGS, PASSWORD, CardNo, 
                                DEFAULTDEPTID, Gender, ATT, INLATE, OUTEARLY, OVERTIME, SEP, HOLIDAY, LUNCHDURATION
                            ) VALUES (?, ?, ?, ?, ?, 1, 'M', 1, 1, 1, 1, 1, 1, 1)
                        """, (badge, name, privilege, password, cardno))
                        
                        # Get the generated USERID
                        cursor.execute("SELECT @@IDENTITY")
                        db_userid = cursor.fetchone()[0]
                        new_count += 1
                    
                    # Sync to AUTHDEVICE (mappings between user and machine)
                    if db_userid:
                        cursor.execute(
                            "SELECT ID FROM AUTHDEVICE WHERE USERID = ? AND MachineID = ?",
                            (db_userid, did)
                        )
                        if not cursor.fetchone():
                            cursor.execute(
                                "INSERT INTO AUTHDEVICE (USERID, MachineID) VALUES (?, ?)",
                                (db_userid, did)
                            )
                    
                    # Update UserUpdates table with the badge number
                    cursor.execute(
                        "SELECT UpdateId FROM UserUpdates WHERE Name = ?",
                        (badge,)
                    )
                    if not cursor.fetchone():
                        cursor.execute(
                            "INSERT INTO UserUpdates (Name) VALUES (?)",
                            (badge,)
                        )
                        user_updates_count += 1
                        
                except Exception as e:
                    print(f"  [WARNING] Error saving user {badge}: {e}")
            
            conn.commit()
            cl.enable_device()
            cl.disconnect()
            print(f"[OK] User sync completed for device {did}")
            print(f"   New users: {new_count}, Updated: {update_count}")
            print(f"   UserUpdates entries added: {user_updates_count}")
            
        except Exception as e:
            print(f"[ERROR] User sync failed for {d['ip']}: {e}")
    
    cursor.close()
    conn.close()


# =============================
# Pull Attendance Logs from Device to SQL Server  
# =============================
def pull_logs(device_id: Optional[int] = None):
    """Pull attendance logs from ZKTeco device(s) and save to CHECKINOUT table
    
    OPTIMIZED: Uses batch processing with MERGE statement, cached user lookups,
    and reduced timeouts for faster sync.
    """
    import socket
    import time
    
    start_time = time.time()
    conn = get_db_conn()
    cursor = conn.cursor()
    
    # Get all devices from database
    all_devices = get_all_devices_from_db()
    
    if device_id:
        if device_id in all_devices:
            targets = {device_id: all_devices[device_id]}
        else:
            print(f"[ERROR] Device {device_id} not found in database")
            return
    else:
        targets = all_devices
    
    print(f"Syncing attendance from {len(targets)} device(s)...")
    
    # OPTIMIZATION: Pre-load all USERINFO mappings to avoid N+1 queries
    print("[..] Pre-loading user mappings...")
    user_cache = {}
    try:
        cursor.execute("SELECT Badgenumber, USERID FROM USERINFO WHERE Badgenumber IS NOT NULL")
        for row in cursor.fetchall():
            user_cache[str(row[0])] = row[1]
        print(f"     Loaded {len(user_cache)} user mappings")
    except Exception as e:
        print(f"[WARNING] Could not pre-load users: {e}")
    
    total_new = 0
    total_skipped = 0
    total_records = 0
    devices_connected = 0
    devices_failed = 0
    
    for did, d in targets.items():
        alias = d.get('alias', f'Device {did}')
        ip = d['ip']
        port = d.get('port', 4370)
        
        # OPTIMIZATION: Reduced socket timeout (1s instead of 2s)
        try:
            sock = socket.socket(socket.AF_INET, socket.SOCK_STREAM)
            sock.settimeout(1)  # Reduced from 2s
            sock.connect((ip, port))
            sock.close()
        except:
            print(f"[--] {alias} ({ip}) - Unreachable")
            devices_failed += 1
            continue
        
        print(f"\n[..] Connecting to {alias} ({ip}) for attendance logs...")
        # OPTIMIZATION: Reduced ZK timeout (3s instead of 5s)
        zk = ZK(ip, port=port, timeout=3, password=0, force_udp=False)
        
        try:
            cl = zk.connect()
            cl.disable_device()
            devices_connected += 1
            
            logs = cl.get_attendance()
            log_count = len(logs)
            print(f"     Fetched {log_count} records")
            total_records += log_count
            
            # Get device serial number for sn field
            try:
                device_sn = cl.get_serialnumber()
            except:
                device_sn = str(did)
            
            # OPTIMIZATION: Batch processing with MERGE statement
            batch = []
            batch_size = 100
            new_count = 0
            skipped_count = 0
            missing_user_count = 0
            
            for record in logs:
                # Get attendance attributes
                user_badge = str(getattr(record, 'user_id', None) or getattr(record, 'userid', None) or '')
                timestamp = record.timestamp
                status = getattr(record, 'status', 0) or 0
                punch = getattr(record, 'punch', 0) or 0
                
                # OPTIMIZATION: Use cached user lookup instead of query
                db_userid = user_cache.get(user_badge)
                if not db_userid:
                    missing_user_count += 1
                    continue
                
                batch.append({
                    'userid': db_userid,
                    'checktime': timestamp,
                    'checktype': 'I' if status == 0 else 'O',
                    'verifycode': punch,
                    'sensorid': str(did),
                    'sn': device_sn
                })
                
                # Process batch when full
                if len(batch) >= batch_size:
                    inserted, skipped = process_log_batch(cursor, batch)
                    new_count += inserted
                    skipped_count += skipped
                    batch = []
            
            # Process remaining records
            if batch:
                inserted, skipped = process_log_batch(cursor, batch)
                new_count += inserted
                skipped_count += skipped
            
            conn.commit()
            cl.enable_device()
            cl.disconnect()
            
            total_new += new_count
            total_skipped += skipped_count
            
            print(f"[OK] {alias}: +{new_count} new, {skipped_count} skipped" + 
                  (f", {missing_user_count} missing users" if missing_user_count > 0 else ""))
            
        except Exception as e:
            print(f"[ERROR] {alias}: {e}")
            devices_failed += 1
    
    cursor.close()
    conn.close()
    
    elapsed = time.time() - start_time
    print(f"\n=== Device Sync Complete ===")
    print(f"   Devices: {devices_connected} connected, {devices_failed} failed")
    print(f"   Records: {total_records} fetched, {total_new} inserted, {total_skipped} skipped")
    print(f"   Duration: {elapsed:.1f}s ({total_records/elapsed:.0f} rec/sec)" if elapsed > 0 else "")


def process_log_batch(cursor, batch):
    """Process a batch of attendance records using MERGE statement for efficiency"""
    if not batch:
        return 0, 0
    
    batch_count = len(batch)
    
    try:
        # Build VALUES clause for MERGE
        values_rows = []
        params = []
        
        for rec in batch:
            values_rows.append("(?, ?, ?, ?, ?, ?)")
            params.extend([
                rec['userid'],
                rec['checktime'],
                rec['checktype'],
                rec['verifycode'],
                rec['sensorid'],
                rec['sn']
            ])
        
        values_sql = ",\n".join(values_rows)
        
        # MERGE: Insert only if not exists (USERID + CHECKTIME unique)
        merge_sql = f"""
            MERGE INTO CHECKINOUT AS target
            USING (
                SELECT * FROM (VALUES
                    {values_sql}
                ) AS source(USERID, CHECKTIME, CHECKTYPE, VERIFYCODE, SENSORID, sn)
            ) AS source
            ON target.USERID = source.USERID AND target.CHECKTIME = source.CHECKTIME
            WHEN NOT MATCHED THEN
                INSERT (USERID, CHECKTIME, CHECKTYPE, VERIFYCODE, SENSORID, sn, WorkCode, UserExtFmt)
                VALUES (source.USERID, source.CHECKTIME, source.CHECKTYPE, source.VERIFYCODE, 
                        source.SENSORID, source.sn, 0, 0);
        """
        
        cursor.execute(merge_sql, params)
        rows_affected = cursor.rowcount
        inserted = rows_affected if rows_affected >= 0 else 0
        skipped = batch_count - inserted
        return inserted, skipped
        
    except Exception as e:
        # Fallback: row-by-row insert if MERGE fails
        inserted = 0
        skipped = 0
        for rec in batch:
            try:
                cursor.execute("""
                    SELECT LOGID FROM CHECKINOUT 
                    WHERE USERID = ? AND CHECKTIME = ?
                """, (rec['userid'], rec['checktime']))
                
                if cursor.fetchone():
                    skipped += 1
                else:
                    cursor.execute("""
                        INSERT INTO CHECKINOUT (
                            USERID, CHECKTIME, CHECKTYPE, VERIFYCODE, SENSORID, sn, WorkCode, UserExtFmt
                        ) VALUES (?, ?, ?, ?, ?, ?, 0, 0)
                    """, (rec['userid'], rec['checktime'], rec['checktype'], 
                          rec['verifycode'], rec['sensorid'], rec['sn']))
                    inserted += 1
            except:
                skipped += 1
        return inserted, skipped


# =============================
# Get Device Info and Save to Database
# =============================
def get_device_info(device_id: Optional[int] = None):
    """Get device info and save to MACHINES table"""
    import socket
    
    conn = get_db_conn()
    cursor = conn.cursor()
    
    # Get all devices from database
    all_devices = get_all_devices_from_db()
    
    if device_id:
        if device_id in all_devices:
            targets = {device_id: all_devices[device_id]}
        else:
            print(f"[ERROR] Device {device_id} not found in database")
            return
    else:
        targets = all_devices
    
    print(f"Getting info from {len(targets)} device(s)...")
    connected_count = 0
    
    for did, d in targets.items():
        alias = d.get('alias', f'Device {did}')
        ip = d['ip']
        port = d.get('port', 4370)
        
        # Quick port check first
        try:
            sock = socket.socket(socket.AF_INET, socket.SOCK_STREAM)
            sock.settimeout(2)
            sock.connect((ip, port))
            sock.close()
        except:
            print(f"[--] {alias} ({ip}) - Unreachable")
            continue
        
        print(f"\n[..] Getting info from {alias} ({ip})...")
        zk = ZK(ip, port=port, timeout=5, password=0, force_udp=False)
        
        try:
            cl = zk.connect()
            
            # Get device information
            serial = None
            firmware = None
            device_name = None
            
            try:
                serial = cl.get_serialnumber()
            except:
                pass
            try:
                firmware = cl.get_firmware_version()
            except:
                pass
            try:
                device_name = cl.get_device_name()
            except:
                pass
            
            # Get counts
            users = cl.get_users()
            total_users = len(users)
            
            try:
                templates = cl.get_templates()
                total_fingerprints = len([t for t in templates if hasattr(t, 'fid') and t.fid < 10])
            except:
                total_fingerprints = 0
            
            cl.disconnect()
            
            # Machine alias
            machine_alias = device_name or d.get('model') or f'Device {did}'
            
            # Check if machine exists in MACHINES table
            cursor.execute("SELECT ID FROM MACHINES WHERE ID = ?", (did,))
            existing = cursor.fetchone()
            
            if existing:
                # Update existing machine
                cursor.execute("""
                    UPDATE MACHINES SET
                        MachineAlias = ?,
                        IP = ?,
                        Port = ?,
                        sn = ?,
                        FirmwareVersion = ?,
                        usercount = ?,
                        fingercount = ?,
                        Enabled = 1
                    WHERE ID = ?
                """, (
                    machine_alias,
                    d['ip'],
                    d.get('port', 4370),
                    serial or '',
                    firmware or '',
                    total_users,
                    total_fingerprints,
                    did
                ))
                print(f"[OK] Updated machine {did} in MACHINES table")
            else:
                # Insert new machine
                cursor.execute("""
                    INSERT INTO MACHINES (
                        ID, MachineAlias, ConnectType, IP, Port, sn, 
                        FirmwareVersion, MachineNumber, Enabled, usercount, fingercount
                    ) VALUES (?, ?, 1, ?, ?, ?, ?, ?, 1, ?, ?)
                """, (
                    did,
                    machine_alias,
                    d['ip'],
                    d.get('port', 4370),
                    serial or '',
                    firmware or '',
                    did,
                    total_users,
                    total_fingerprints
                ))
                print(f"[OK] Added machine {did} to MACHINES table")
            
            conn.commit()
            
            print(f"   Alias: {machine_alias}")
            print(f"   Serial: {serial}")
            print(f"   Firmware: {firmware}")
            print(f"   Users: {total_users}, Fingerprints: {total_fingerprints}")
            
        except Exception as e:
            print(f"[ERROR] Failed to get device info: {e}")
            # Mark device as disabled
            try:
                cursor.execute("UPDATE MACHINES SET Enabled = 0 WHERE ID = ?", (did,))
                conn.commit()
            except:
                pass
    
    cursor.close()
    conn.close()


# =============================
# Sync Device Time
# =============================
def sync_time(device_id: Optional[int] = None):
    """Sync device time with current server time"""
    targets = {device_id: DEVICES[device_id]} if device_id else DEVICES
    
    for did, d in targets.items():
        print(f"\nSyncing time on device {did} ({d['ip']})...")
        zk = ZK(d['ip'], port=d.get('port', 4370), timeout=TIMEOUT, password=0, force_udp=False)
        
        try:
            cl = zk.connect()
            old_time = cl.get_time()
            cl.set_time(datetime.now())
            new_time = cl.get_time()
            cl.disconnect()
            
            print(f"[OK] Time synchronized")
            print(f"   Old time: {old_time}")
            print(f"   New time: {new_time}")
            
        except Exception as e:
            print(f"[ERROR] Time sync failed: {e}")


# =============================
# Sync User Updates from All Devices
# =============================
def sync_user_updates():
    """
    Connect to all available devices and populate UserUpdates table
    with employee details including fingerprint and face template status
    """
    import socket
    
    # Connect to att2000SQL1 database for UserUpdates and MACHINES
    conn_str = (
        f"DRIVER={SQL_DRIVER};"
        f"SERVER={SQL_SERVER};"
        "DATABASE=att2000SQL1;"
        "Trusted_Connection=yes;"
        "TrustServerCertificate=yes;"
    )
    conn = pyodbc.connect(conn_str)
    cursor = conn.cursor()
    
    print("=" * 60)
    print("SYNC USER UPDATES - Pulling from all available devices")
    print("=" * 60)
    
    # Get all enabled machines from MACHINES table
    cursor.execute("""
        SELECT ID, MachineAlias, IP, Port 
        FROM MACHINES 
        WHERE Enabled = 1 
        ORDER BY ID
    """)
    machines = []
    for row in cursor.fetchall():
        machines.append({
            "id": row.ID,
            "alias": row.MachineAlias or f"Device {row.ID}",
            "ip": row.IP,
            "port": row.Port or 4370
        })
    
    print(f"Found {len(machines)} enabled machines in database")
    
    total_synced = 0
    total_updated = 0
    connected_count = 0
    
    for machine in machines:
        did = machine["id"]
        alias = machine["alias"]
        ip = machine["ip"]
        port = machine["port"]
        
        # Quick port check first
        try:
            sock = socket.socket(socket.AF_INET, socket.SOCK_STREAM)
            sock.settimeout(2)
            sock.connect((ip, port))
            sock.close()
        except:
            print(f"[--] {alias} ({ip}) - Unreachable")
            continue
        
        print(f"\n[..] Connecting to {alias} ({ip})...")
        
        try:
            zk = ZK(ip, port=port, timeout=5, password=0, force_udp=False)
            zkconn = zk.connect()
            connected_count += 1
            
            # Get users from device
            users = zkconn.get_users()
            print(f"     Found {len(users)} users")
            
            # Try to get fingerprint templates
            fingerprint_users = set()
            face_users = set()
            try:
                templates = zkconn.get_templates()
                for t in templates:
                    uid = getattr(t, 'uid', None)
                    fid = getattr(t, 'fid', None)
                    if uid and fid is not None:
                        if fid < 10:  # Fingerprint templates are fid 0-9
                            fingerprint_users.add(uid)
                        elif fid >= 50:  # Face templates are typically fid >= 50
                            face_users.add(uid)
            except Exception as e:
                print(f"     Warning: Could not get templates: {e}")
            
            # Get last check status from CHECKINOUT
            for user in users:
                badge = getattr(user, 'userid', None) or getattr(user, 'user_id', None) or str(user.uid)
                name = getattr(user, 'name', '') or ''
                uid = user.uid
                
                # Determine fingerprint/face status
                has_fingerprint = 1 if uid in fingerprint_users else 0
                has_face = 1 if uid in face_users else 0
                
                # Get last check status from CHECKINOUT
                check_status = None
                try:
                    cursor.execute("""
                        SELECT TOP 1 CHECKTYPE 
                        FROM CHECKINOUT c
                        JOIN USERINFO u ON c.USERID = u.USERID
                        WHERE u.Name = ?
                        ORDER BY CHECKTIME DESC
                    """, (badge,))
                    check_row = cursor.fetchone()
                    if check_row:
                        check_status = 'IN' if check_row.CHECKTYPE == 'I' else 'OUT'
                except:
                    pass
                
                # Get department from USERINFO
                department = None
                try:
                    cursor.execute("""
                        SELECT d.DEPTNAME 
                        FROM USERINFO u
                        LEFT JOIN DEPARTMENTS d ON u.DEFAULTDEPTID = d.DEPTID
                        WHERE u.Name = ?
                    """, (badge,))
                    dept_row = cursor.fetchone()
                    if dept_row and dept_row.DEPTNAME:
                        department = dept_row.DEPTNAME
                except:
                    pass
                
                # Check if user exists in UserUpdates
                cursor.execute(
                    "SELECT UpdateId FROM UserUpdates WHERE Name = ? AND MachineID = ?",
                    (badge, did)
                )
                existing = cursor.fetchone()
                
                if existing:
                    # Update existing record
                    cursor.execute("""
                        UPDATE UserUpdates SET
                            EmployeeID = ?,
                            street = ?,
                            MachineAlias = ?,
                            CheckStatus = ?,
                            Department = ?,
                            HasFingerprint = ?,
                            HasFace = ?,
                            LastSync = GETDATE()
                        WHERE UpdateId = ?
                    """, (badge, name, alias, check_status, department, has_fingerprint, has_face, existing.UpdateId))
                    total_updated += 1
                else:
                    # Insert new record
                    cursor.execute("""
                        INSERT INTO UserUpdates (
                            Name, EmployeeID, Name, MachineAlias, MachineID,
                            CheckStatus, Department, HasFingerprint, HasFace, LastSync
                        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, GETDATE())
                    """, (badge, badge, name, alias, did, check_status, department, has_fingerprint, has_face))
                    total_synced += 1
            
            conn.commit()
            zkconn.disconnect()
            print(f"     Synced users from {alias}")
            
        except Exception as e:
            print(f"[ERROR] Failed to connect to {alias}: {e}")
    
    cursor.close()
    conn.close()
    
    print("\n" + "=" * 60)
    print(f"SYNC COMPLETE")
    print(f"  Devices connected: {connected_count}")
    print(f"  New records: {total_synced}")
    print(f"  Updated records: {total_updated}")
    print("=" * 60)


# =============================
# Push User from SQL Server to Device
# =============================
# PUSH FUNCTIONALITY DISABLED - Uncomment to re-enable
# def push_user(device_id: int, Name: str):
#     """Push a user from SQL Server USERINFO to a ZKTeco device"""
#     conn = get_db_conn()
#     cursor = conn.cursor()
#     
#     # Get user from USERINFO
#     cursor.execute("""
#         SELECT USERID, Name, Name, SECURITYFLAGS, PASSWORD, CardNo
#         FROM USERINFO WHERE Name = ?
#     """, (Name,))
#     
#     user = cursor.fetchone()
#     
#     if not user:
#         print(f"[ERROR] User with Name '{Name}' not found in USERINFO")
#         return
#     
#     userid, badge, name, privilege, password, cardno = user
#     
#     d = DEVICES.get(device_id)
#     if not d:
#         print(f"[ERROR] Device {device_id} not configured")
#         return
#     
#     print(f"\nPushing user {badge} ({name}) to device {device_id}...")
#     zk = ZK(d['ip'], port=d.get('port', 4370), timeout=TIMEOUT, password=0, force_udp=False)
#     
#     try:
#         cl = zk.connect()
#         cl.disable_device()
#         
#         cl.set_user(
#             uid=int(userid) if userid else int(badge),
#             user_id=str(badge),
#             name=name or '',
#             privilege=int(privilege) if privilege else 0,
#             password=str(password) if password else '',
#             card=int(cardno) if cardno else 0
#         )
#         
#         cl.enable_device()
#         cl.disconnect()
#         
#         print(f"[OK] Pushed user {badge} to device {device_id}")
#         
#     except Exception as e:
#         print(f"[ERROR] Push failed: {e}")
#     
#     cursor.close()
#     conn.close()


# =============================
# Main CLI
# =============================
def main():
    parser = argparse.ArgumentParser(
        description="ZKTeco to SQL Server sync middleware",
        formatter_class=argparse.RawDescriptionHelpFormatter,
        epilog="""
Examples:
  python zk_sqlserver_sync.py --scan           # List configured devices
  python zk_sqlserver_sync.py --test           # Test device connections
  python zk_sqlserver_sync.py --pull-users     # Pull all users from all devices
  python zk_sqlserver_sync.py --pull-logs      # Pull attendance logs from all devices
  python zk_sqlserver_sync.py --device-info    # Get device info and update MACHINES table
  python zk_sqlserver_sync.py --sync-time      # Sync time on all devices
  python zk_sqlserver_sync.py --push-user 1 EMP001  # Push user EMP001 to device 1
        """
    )
    
    parser.add_argument("--scan", action="store_true", 
                        help="List all configured devices")
    parser.add_argument("--test", action="store_true",
                        help="Test connection to all devices")
    parser.add_argument("--pull-users", nargs="?", const="all", metavar="DEVICE_ID",
                        help="Pull users from device(s) to SQL Server USERINFO")
    parser.add_argument("--pull-logs", nargs="?", const="all", metavar="DEVICE_ID",
                        help="Pull attendance logs from device(s) to SQL Server CHECKINOUT")
    parser.add_argument("--device-info", nargs="?", const="all", metavar="DEVICE_ID",
                        help="Get device info and save to SQL Server MACHINES")
    parser.add_argument("--sync-time", nargs="?", const="all", metavar="DEVICE_ID",
                        help="Sync time on device(s)")
    parser.add_argument("--sync-user-updates", action="store_true",
                        help="Sync all users from available devices to UserUpdates table")
    
    args = parser.parse_args()
    
    if args.scan:
        scan_devices()
    elif args.test:
        test_connection()
    elif args.pull_users is not None:
        device = None if args.pull_users == "all" else int(args.pull_users)
        pull_users(device)
    elif args.pull_logs is not None:
        device = None if args.pull_logs == "all" else int(args.pull_logs)
        pull_logs(device)
    elif args.device_info is not None:
        device = None if args.device_info == "all" else int(args.device_info)
        get_device_info(device)
    elif args.sync_time is not None:
        device = None if args.sync_time == "all" else int(args.sync_time)
        sync_time(device)
    elif args.sync_user_updates:
        sync_user_updates()
    # PUSH FUNCTIONALITY DISABLED
    # elif args.push_user:
    #     push_user(int(args.push_user[0]), args.push_user[1])
    else:
        parser.print_help()


if __name__ == "__main__":
    main()
