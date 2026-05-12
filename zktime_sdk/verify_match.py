import pyodbc

conn_str = "DRIVER={ODBC Driver 17 for SQL Server};SERVER=.;DATABASE=CrossChex_Att;Trusted_Connection=yes;"
conn = pyodbc.connect(conn_str)
cursor = conn.cursor()

ids_to_check = ['1', '2', '131331']

print("Verifying User IDs against Database:")
print("-" * 40)

for vid in ids_to_check:
    cursor.execute("SELECT UserCode, Name FROM USERINFO WHERE UserCode = ?", (vid,))
    row = cursor.fetchone()
    if row:
        print(f"ID: {vid} -> Database Name: {row.Name}")
    else:
        print(f"ID: {vid} -> Database Name: NOT FOUND")

conn.close()
