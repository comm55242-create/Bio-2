import sys
try:
    from openpyxl import load_workbook
except ImportError:
    print("Error: openpyxl is NOT installed. Attempting to install...")
    import subprocess
    subprocess.check_call([sys.executable, "-m", "pip", "install", "openpyxl"])
    from openpyxl import load_workbook

def inspect_excel(filepath):
    print(f"\n=== Inspecting: {filepath} ===")
    try:
        wb = load_workbook(filename=filepath, read_only=True)
        sheets = wb.sheetnames
        print(f"Sheets: {sheets}")
        
        if not sheets:
            print("No sheets found.")
            return

        sheet = wb[sheets[0]]
        print(f"Active Sheet: {sheet.title}")
        
        # Read header (Row 1)
        header = []
        for cell in sheet[1]:
            header.append(str(cell.value).strip() if cell.value else "EMPTY")
        print(f"Header: {header}")
        
        print("\nFirst 5 Data Rows:")
        # Read first 5 data rows
        count = 0
        for row in sheet.iter_rows(min_row=2):
            values = [str(cell.value).strip() if cell.value else "NONE" for cell in row]
            if any(v != "NONE" for v in values): # Skip fully empty rows
                print(values)
                count += 1
            if count >= 5:
                break

    except Exception as e:
        print(f"Error reading {filepath}: {e}")

inspect_excel(r"c:\Users\USER\Workspaces\htdocs\bio-2\automation\cv_exports\CODE CORRECTION.xlsx")
inspect_excel(r"c:\Users\USER\Workspaces\htdocs\bio-2\automation\cv_exports\Copy of CODE CORRECTION----.xlsx")
