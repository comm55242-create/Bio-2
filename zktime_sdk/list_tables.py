import pyodbc

server = "192.168.0.20"
dbs = ["CrossChex_Att", "att2000SQL1"]
driver = "{SQL Server}"

for db in dbs:
    print(f"--- DB: {db} ---")
    try:
        conn_str = f"DRIVER={driver};SERVER={server};DATABASE={db};Trusted_Connection=yes;"
        conn = pyodbc.connect(conn_str)
        cursor = conn.cursor()
        cursor.execute("SELECT TABLE_NAME FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_TYPE='BASE TABLE'")
        tables = [row.TABLE_NAME for row in cursor.fetchall()]
        
        # Filter for relevant tables
        relevant = [t for t in tables if "user" in t.lower() or "badge" in t.lower() or "update" in t.lower()]
        print(f"Relevant tables found (containing 'user', 'badge', 'update'):")
        for t in relevant:
            print(f"  {t}")
            
        cursor.close()
        conn.close()
    except Exception as e:
        print(f"Error connecting to {db}: {e}")
    print()
