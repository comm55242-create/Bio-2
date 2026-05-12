import pyodbc

SQL_SERVER = "192.168.0.20"
SQL_DATABASE = "CrossChex_Att"
SQL_DRIVER = "{SQL Server}"

try:
    conn_str = (
        f"DRIVER={SQL_DRIVER};"
        f"SERVER={SQL_SERVER};"
        f"DATABASE={SQL_DATABASE};"
        "Trusted_Connection=yes;"
    )
    conn = pyodbc.connect(conn_str)
    cursor = conn.cursor()
    
    print("Peeking at UserUpdates (first 5 rows):")
    cursor.execute("SELECT TOP 5 * FROM UserUpdates")
    columns = [column[0] for column in cursor.description]
    print("Columns:", columns)
    
    for row in cursor.fetchall():
        print(row)
        
    cursor.close()
    conn.close()
except Exception as e:
    print(f"Error: {e}")
