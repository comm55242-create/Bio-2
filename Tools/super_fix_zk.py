import re
import os

path = r'C:\Users\USER\Workspaces\htdocs\ZK\shared\middleware\zk_sqlserver_sync.py'
if not os.path.exists(path):
    print(f"File not found: {path}")
    exit(1)

with open(path, 'r') as f:
    lines = f.readlines()

new_lines = []
for line in lines:
    # 1. Map SET Name = ?, to SET street = ?,
    # We do this first to avoid mapping the Name from the badge fix
    if 'Name = ?,' in line:
        line = line.replace('Name = ?,', 'street = ?,')
    
    # 2. Map Badgenumber = ? to Name = ?
    line = line.replace('Badgenumber = ?', 'Name = ?')
    line = line.replace('u.Badgenumber = ?', 'u.Name = ?')
    line = line.replace('BadgeNumber = ?', 'Name = ?')
    
    # 3. Map column lists in INSERT
    # If a line has both "Badgenumber" and "Name", it's likely a column list
    if 'Badgenumber' in line and 'Name' in line:
        line = line.replace('Badgenumber', 'Name').replace('Name', 'street')
    elif 'BadgeNumber' in line and 'Name' in line:
        line = line.replace('BadgeNumber', 'Name').replace('Name', 'street')
    
    # 4. Catch remaining standalone Badgenumber references (except when joined with street above)
    line = line.replace('Badgenumber', 'Name')
    line = line.replace('BadgeNumber', 'Name')
    
    new_lines.append(line)

with open(path, 'w') as f:
    f.writelines(new_lines)

print("Super Fix Applied Successfully.")
