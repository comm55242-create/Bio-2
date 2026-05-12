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
    conn = pyodbc.connect(conn_str)
    cursor = conn.cursor()
    
    print("Checking EmployeeID = '120566' or '170502' in att2000SQL1.dbo.UserUpdates...")
    cursor.execute("SELECT * FROM att2000SQL1.dbo.UserUpdates WHERE EmployeeID IN ('120566', '170502') OR BadgeNumber IN ('120566', '170502')")
    
    found = False
    for row in cursor.fetchall():
        print(f"FOUND: Badge='{row.BadgeNumber}', EmpID='{row.EmployeeID}', Name='{row.Name}'")
        found = True
        
    if not found:
        print("NOT FOUND in either column.")
        
    cursor.close()
    conn.close()
except Exception as e:
    print(f"Error: {e}")
