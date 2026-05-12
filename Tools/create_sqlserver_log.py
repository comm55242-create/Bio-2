"""
Create and Populate SQL Server Attendance Log

Creates ATTENDANCE_LOG table in att2000SQL1 and populates it
with data from Oracle ATTENDANCE_LOG table.
"""

import pyodbc
import oracledb
import sys

# SQL Server connection
SQL_SERVER = "(local)"
SQL_DATABASE = "att2000SQL1"
SQL_USERNAME = "sa"
SQL_PASSWORD = "sa"

# Oracle connection
ORACLE_HOST = "localhost"
ORACLE_PORT = 1521
ORACLE_SID = "XEPDB1"
ORACLE_USERNAME = "system"
ORACLE_PASSWORD = "Me1c0m"

def main():
    print("=== SQL Server Attendance Log Setup ===\n")
    
    # Connect to SQL Server
    print(f"Connecting to SQL Server ({SQL_SERVER})...")
    sql_conn_str = f"DRIVER={{ODBC Driver 17 for SQL Server}};SERVER={SQL_SERVER};DATABASE={SQL_DATABASE};UID={SQL_USERNAME};PWD={SQL_PASSWORD}"
    
    try:
        sql_conn = pyodbc.connect(sql_conn_str, timeout=10)
        sql_cursor = sql_conn.cursor()
        print("Connected to SQL Server successfully.\n")
    except Exception as e:
        print(f"SQL Server connection failed: {e}")
        sys.exit(1)
    
    # Create table if not exists
    print("Creating ATTENDANCE_LOG table...")
    
    create_table_sql = """
    IF NOT EXISTS (SELECT * FROM sysobjects WHERE name='ATTENDANCE_LOG' AND xtype='U')
    BEGIN
        CREATE TABLE ATTENDANCE_LOG (
            ID INT IDENTITY(1,1) PRIMARY KEY,
            USER_ID VARCHAR(50),
            NAME VARCHAR(200),
            CHECK_TIME DATETIME,
            DEVICE_NO VARCHAR(50),
            DEVICE_NAME VARCHAR(100),
            SYNC_TIME DATETIME DEFAULT GETDATE(),
            CHECKSUM VARCHAR(32) UNIQUE
        )
    END
    """
    
    sql_cursor.execute(create_table_sql)
    sql_conn.commit()
    print("Table ready.\n")
    
    # Connect to Oracle
    print("Connecting to Oracle...")
    
    try:
        oracle_conn = oracledb.connect(
            user=ORACLE_USERNAME, 
            password=ORACLE_PASSWORD, 
            host=ORACLE_HOST,
            port=ORACLE_PORT,
            service_name=ORACLE_SID
        )
        oracle_cursor = oracle_conn.cursor()
        print("Connected to Oracle successfully.\n")
    except Exception as e:
        print(f"Oracle connection failed: {e}")
        sql_conn.close()
        sys.exit(1)
    
    # Count existing records
    sql_cursor.execute("SELECT COUNT(*) FROM ATTENDANCE_LOG")
    existing_count = sql_cursor.fetchone()[0]
    print(f"Existing records in SQL Server: {existing_count}\n")
    
    # Fetch all checksums from SQL Server for quick lookup
    print("Loading existing checksums from SQL Server...")
    sql_cursor.execute("SELECT CHECKSUM FROM ATTENDANCE_LOG WHERE CHECKSUM IS NOT NULL")
    existing_checksums = set(row[0] for row in sql_cursor.fetchall())
    print(f"Loaded {len(existing_checksums)} existing checksums.\n")
    
    # Fetch data from Oracle
    print("Fetching data from Oracle...")
    oracle_cursor.execute("""
        SELECT USER_ID, NAME, CHECK_TIME, DEVICE_NO, DEVICE_NAME, SYNC_TIME, CHECKSUM 
        FROM ATTENDANCE_LOG 
        ORDER BY CHECK_TIME
    """)
    
    inserted = 0
    skipped = 0
    errors = 0
    batch = []
    batch_size = 1000
    
    print("Syncing data to SQL Server...\n")
    
    insert_sql = """
        INSERT INTO ATTENDANCE_LOG (USER_ID, NAME, CHECK_TIME, DEVICE_NO, DEVICE_NAME, SYNC_TIME, CHECKSUM)
        VALUES (?, ?, ?, ?, ?, ?, ?)
    """
    
    for row in oracle_cursor:
        user_id, name, check_time, device_no, device_name, sync_time, checksum = row
        
        # Skip if already exists
        if checksum in existing_checksums:
            skipped += 1
            continue
        
        try:
            sql_cursor.execute(insert_sql, (user_id, name, check_time, device_no, device_name, sync_time, checksum))
            inserted += 1
            existing_checksums.add(checksum)
            
            # Commit in batches
            if inserted % batch_size == 0:
                sql_conn.commit()
                print(f"  Progress: {inserted} inserted, {skipped} skipped...")
                
        except Exception as e:
            errors += 1
            if errors <= 5:
                print(f"  Error: {e}")
    
    # Final commit
    sql_conn.commit()
    
    # Final count
    sql_cursor.execute("SELECT COUNT(*) FROM ATTENDANCE_LOG")
    final_count = sql_cursor.fetchone()[0]
    
    print("\n=== Sync Complete ===")
    print(f"Inserted: {inserted}")
    print(f"Skipped (already exists): {skipped}")
    print(f"Errors: {errors}")
    print(f"\nTotal records in SQL Server: {final_count}")
    
    oracle_cursor.close()
    oracle_conn.close()
    sql_cursor.close()
    sql_conn.close()

if __name__ == "__main__":
    main()
