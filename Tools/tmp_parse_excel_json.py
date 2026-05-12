import sys
import json
import os

try:
    from openpyxl import load_workbook
except ImportError:
    print(json.dumps({"error": "openpyxl is not installed"}))
    sys.exit(1)

def parse_excel(filepath):
    if not os.path.exists(filepath):
         return {"error": f"File not found: {filepath}"}
         
    try:
        wb = load_workbook(filename=filepath, read_only=True)
        sheet = wb.active # Use sheet 1
        
        rows = []
        header = []
        
        for i, row in enumerate(sheet.iter_rows()):
            if i == 0:
                header = [str(cell.value).strip() if cell.value else f"COL_{j}" for j, cell in enumerate(row)]
                continue
            
            values = []
            for cell in row:
                val = cell.value
                if val is None:
                    values.append("")
                else:
                    values.append(str(val).strip())
            
            # Map Row to Column Headers
            row_dict = {}
            for j, val in enumerate(values):
                if j < len(header):
                    row_dict[header[j]] = val
            
            if any(v for v in row_dict.values()): # Skip fully empty rows
                rows.append(row_dict)
                
        return {"rows": rows, "header": header}

    except Exception as e:
         return {"error": str(e)}

if __name__ == "__main__":
    if len(sys.argv) < 2:
        print(json.dumps({"error": "Missing target file path"}))
        sys.exit(1)
        
    target_file = sys.argv[1]
    result = parse_excel(target_file)
    print(json.dumps(result))
