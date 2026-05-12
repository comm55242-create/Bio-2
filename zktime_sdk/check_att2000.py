import pyodbc

# Primary Server config logic from zk_sync_fixed.py
SQL_SERVER = "192.168.0.23\\SQLEXPRESS" 
SQL_DATABASE = "att2000SQL1"
SQL_DRIVER = "{SQL Server}"

try:
    conn_str = (
        f"DRIVER={SQL_DRIVER};"
        f"SERVER={SQL_SERVER};"
        f"DATABASE={SQL_DATABASE};"
        "Trusted_Connection=yes;"
    )
    print(f"Connecting to {SQL_SERVER} -> {SQL_DATABASE}...")
    conn = pyodbc.connect(conn_str)
    cursor = conn.cursor()
    
    print("Checking for UserUpdates table...")
    cursor.execute("SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_NAME = 'UserUpdates'")
    if cursor.fetchone()[0] > 0:
        print("FOUND: UserUpdates table exists in att2000SQL1")
        
        # Check columns
        cursor.execute("SELECT TOP 1 * FROM UserUpdates")
        columns = [column[0] for column in cursor.description]
        print(f"Columns: {columns}")
    else:
        print("NOT FOUND: UserUpdates table does not exist in att2000SQL1")
        
        # List similar tables
        print("Listing tables with 'User' in name:")
        cursor.execute("SELECT TABLE_NAME FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_NAME LIKE '%User%'")
        for row in cursor.fetchall():
            print(f"  {row.TABLE_NAME}")

    cursor.close()
    conn.close()
except Exception as e:
    print(f"Error: {e}")
