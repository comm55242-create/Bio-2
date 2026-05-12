import pyodbc

SQL_SERVER = "192.168.0.20"
SQL_DATABASE = "CrossChex_Att"
SQL_DRIVER = "{SQL Server}"

def check_user(user_code):
    try:
        conn_str = (
            f"DRIVER={SQL_DRIVER};"
            f"SERVER={SQL_SERVER};"
            f"DATABASE={SQL_DATABASE};"
            "Trusted_Connection=yes;"
        )
        conn = pyodbc.connect(conn_str)
        cursor = conn.cursor()
        
        print(f"Querying for UserCode: {user_code}")
        cursor.execute("SELECT * FROM USERINFO WHERE UserCode = ?", user_code)
        
        row = cursor.fetchone()
        if row:
            print("Found record:")
            # Print columns nicely
            columns = [column[0] for column in cursor.description]
            for col, val in zip(columns, row):
                print(f"  {col}: {val}")
        else:
            print("No record found for this UserCode.")
            
        cursor.close()
        conn.close()
    except Exception as e:
        print(f"Error: {e}")

if __name__ == "__main__":
    check_user("120566")
