import pyodbc

# User specified local server "."
SQL_SERVER = "."
SQL_DATABASE = "CrossChex_Att" # Trying the database name verified earlier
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
        print("FOUND: UserUpdates table exists in local DB")
        
        # Check columns
        cursor.execute("SELECT TOP 5 BadgeNumber, Name FROM UserUpdates")
        print("Sample Data:")
        for row in cursor.fetchall():
            print(f"  Badge: {row.BadgeNumber}, Name: {row.Name}")
    else:
        print("NOT FOUND: UserUpdates table does not exist in local DB")
        
    cursor.close()
    conn.close()
except Exception as e:
    print(f"Error: {e}")
