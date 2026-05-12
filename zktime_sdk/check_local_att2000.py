import pyodbc

SQL_SERVER = "."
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
        cursor.execute("SELECT TOP 5 * FROM UserUpdates")
        # Get column names
        columns = [column[0] for column in cursor.description]
        print(f"Columns: {columns}")
        
        for row in cursor.fetchall():
            print(row)
    else:
        print("NOT FOUND: UserUpdates table does not exist in att2000SQL1")
        
    cursor.close()
    conn.close()
except Exception as e:
    print(f"Error: {e}")
