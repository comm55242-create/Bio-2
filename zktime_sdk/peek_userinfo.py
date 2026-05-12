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
    
    print("Peeking at USERINFO (UserCode, Badgenumber, Name):")
    cursor.execute("SELECT TOP 20 UserCode, Badgenumber, Name FROM USERINFO")
    for row in cursor.fetchall():
        print(f"UserCode: {row.UserCode}, Badge: {row.Badgenumber}, Name: {row.Name}")
        
    cursor.close()
    conn.close()
except Exception as e:
    print(f"Error: {e}")
