import pyodbc

SQL_SERVER = "."
SQL_DATABASE = "CrossChex_Att"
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
    
    print("Attempting Cross-DB query to att2000SQL1.dbo.UserUpdates...")
    cursor.execute("SELECT TOP 2 BadgeNumber, Name FROM att2000SQL1.dbo.UserUpdates")
    
    for row in cursor.fetchall():
        print(f"Badge: {row.BadgeNumber}, Name: {row.Name}")
        
    print("SUCCESS: Cross-DB query worked.")
    cursor.close()
    conn.close()
except Exception as e:
    print(f"Error: {e}")
