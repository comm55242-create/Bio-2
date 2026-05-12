import csv
f = open(r'C:\Users\USER\Workspaces\htdocs\bio-2\automation\cv_exports\All.csv', 'r')
reader = csv.reader(f)
header = next(reader)
print("Header:", header)

print("\n--- First 10 Rows ---")
count = 0
for row in reader:
    print(row)
    count += 1
    if count >= 10:
        break

f.close()
