from openpyxl import load_workbook
import json

filepath = r"c:\Users\USER\Workspaces\htdocs\bio-2\automation\cv_exports\CODE CORRECTION.xlsx"
out = f"=== Thorough Inspection of {filepath} ===\n"

try:
    wb = load_workbook(filename=filepath, read_only=True)
    sheet = wb.active

    header = [str(cell.value).strip() if cell.value else f"COL_{j}" for j, cell in enumerate(sheet[1])]
    out += f"Header: {header}\n"

    try:
        idx_uid = header.index('User_Id')
        idx_code = header.index('Employee Code')
        idx_loc = header.index('Location')
        idx_corr = header.index('CORECTION')
    except ValueError as e:
        out += f"Header mismatch: {e}\n"
        raise e

    count = 0
    found_rows = []

    for i, row in enumerate(sheet.iter_rows(min_row=2)):
        values = [str(cell.value).strip() if cell.value else "" for cell in row]
        
        if len(values) <= max(idx_uid, idx_code, idx_loc, idx_corr):
            continue
            
        u_id = values[idx_uid]
        code = values[idx_code]
        loc = values[idx_loc]
        corr = values[idx_corr]
        
        # Filter for rows that DO have a correction that isn't NONE or empty
        if corr and corr.lower() not in ['none', 'n/a', '']:
            count += 1
            found_rows.append([u_id, code, loc, corr])
            if count <= 100: # Increase count limit to see more
                 out += f"Row {i+2}: User_Id={u_id} | Code={code} | Loc={loc} | Corr={corr}\n"

    out += f"\nTotal rows with Correction data: {count}\n"

except Exception as e:
    out += f"Error: {e}\n"

with open(r"c:\Users\USER\Workspaces\htdocs\bio-2\automation\tmp_inspect_specific_output.txt", "w") as f:
    f.write(out)

print("Done! Check tmp_inspect_specific_output.txt")
