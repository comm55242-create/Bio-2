import os
import shutil

files_to_move = [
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

dest_dir = 'Cross_Validate'
if not os.path.exists(dest_dir):
    os.makedirs(dest_dir)

for file in files_to_move:
    if os.path.exists(file):
        with open(file, 'r', encoding='utf-8') as f:
            content = f.read()
        
        # Fix imports so they point to the parent folder
        content = content.replace("__DIR__ . '/configApp.php'", "dirname(__DIR__) . '/configApp.php'")
        content = content.replace("__DIR__ . '/config.php'", "dirname(__DIR__) . '/config.php'")
        # Fix exports path
        content = content.replace("__DIR__ . DIRECTORY_SEPARATOR . 'exports'", "dirname(__DIR__) . DIRECTORY_SEPARATOR . 'exports'")
        # Fix device status path
        content = content.replace("__DIR__ . '/device_status.csv'", "dirname(__DIR__) . '/device_status.csv'")
        
        # cross_validate_app.php redirects to itself on logout
        content = content.replace('header("Location: cross_validate_app.php");', 'header("Location: /Automation/Cross_Validate/cross_validate_app.php");')

        dest_path = os.path.join(dest_dir, file)
        with open(dest_path, 'w', encoding='utf-8') as f:
            f.write(content)
        
        os.remove(file)
        print(f"Moved and updated {file}")
