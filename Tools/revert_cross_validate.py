import os
import shutil

files_to_restore = [
    'cross_validate_app.php',
    'cross_validate_ajax.php',
    'cross_validate_csv.php',
    'cross_validate_raw.php',
    'recover_missing_ajax.php',
    'recover_missing_backend.php',
    'recover_missing_stream.php',
    'investigate_user_backend.php',
    'investigate_user.py',
    'payroll_export_backend.php',
    'bulk_device_search.py'
]

src_dir = 'Cross_Validate'
dest_dir = '.'
if not os.path.exists(src_dir):
    print("Cross_Validate folder not found.")
    exit()

for file in files_to_restore:
    src_path = os.path.join(src_dir, file)
    if os.path.exists(src_path):
        with open(src_path, 'r', encoding='utf-8') as f:
            content = f.read()
            
        content = content.replace("dirname(__DIR__) . '/configApp.php'", "__DIR__ . '/configApp.php'")
        content = content.replace("dirname(__DIR__) . '/config.php'", "__DIR__ . '/config.php'")
        content = content.replace("dirname(__DIR__) . DIRECTORY_SEPARATOR . 'exports'", "__DIR__ . DIRECTORY_SEPARATOR . 'exports'")
        content = content.replace("dirname(__DIR__) . '/device_status.csv'", "__DIR__ . '/device_status.csv'")
        content = content.replace('header("Location: /Automation/Cross_Validate/cross_validate_app.php");', 'header("Location: cross_validate_app.php");')

        dest_path = os.path.join(dest_dir, file)
        with open(dest_path, 'w', encoding='utf-8') as f:
            f.write(content)
        
        os.remove(src_path)
        print(f"Restored and updated {file}")

try:
    os.rmdir(src_dir)
    print("Removed empty Cross_Validate folder.")
except:
    pass
