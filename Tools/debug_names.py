import pyodbc
import sys

# Configuration from zktime_sync.py context
SQL_DRIVER = '{ODBC Driver 17 for SQL Server}'
SQL_SERVER = '(local)'
SQL_DATABASE = 'att2000SQL1'
SQL_USER = 'attendance_pipeline'
SQL_PASS = 'AttPipeline2026!Sec'

def debug_names():
    print(f"Connecting to {SQL_SERVER}...")
    try:
        conn_str = (
            f"DRIVER={SQL_DRIVER};"
            f"SERVER={SQL_SERVER};"
            f"DATABASE={SQL_DATABASE};"
            f"UID={SQL_USER};"
            f"PWD={SQL_PASS};"
        )
        conn = pyodbc.connect(conn_str, timeout=10)
        cursor = conn.cursor()
        
        print("Connected. Querying USERINFO for Badgenumber...")
        cursor.execute("SELECT TOP 10 Badgenumber, Name FROM USERINFO WHERE Badgenumber IS NOT NULL")
        
        rows = cursor.fetchall()
        print(f"Fetched {len(rows)} rows.")
        
        for row in rows:
            raw_badge = row.Badgenumber
            raw_name = row.Name
            
            badge_str = str(raw_badge).strip()
            name_str = str(raw_name).strip()
            
            print(f"Row: RawBadge={repr(raw_badge)} (Type: {type(raw_badge)}), BadgeStr='{badge_str}' -> Name='{name_str}'")

    except Exception as e:
        print(f"Error: {e}")

if __name__ == "__main__":
    debug_names()
