<?php
/**
 * Attendance Recon Pro - Tabbed Web UI
 * Tabs: Cross-Validation | Investigation | Payroll Export | Devices
 * With Role-Based Access Control
 */
session_start();

// ==================== AUTHENTICATION ====================
// Hardcoded Roles & Credentials
$USERS = [
    'Administrator' => ['password' => 'Administrator@123@Melcom', 'role' => 'admin'],
    'Devices'       => ['password' => 'Devices@Melcom',           'role' => 'devices'],
    'Payrol'        => ['password' => 'Payrol@Melcom',            'role' => 'payroll'],
    'Investigate'   => ['password' => 'Investigate@Melcom',       'role' => 'investigate'],
    'Rakesh'        => ['password' => 'Password',                 'role' => 'rakesh']
];

// Handle Logout
if (isset($_GET['logout'])) {
    session_destroy();
    header("Location: cross_validate_app.php");
    exit;
}

// Handle Login
$loginError = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['login_username']) && isset($_POST['login_password'])) {
    $username = trim($_POST['login_username']);
    $password = trim($_POST['login_password']);
    
    // Case-insensitive user lookup
    $userFound = false;
    foreach ($USERS as $u => $data) {
        if (strcasecmp($username, $u) === 0) {
            $userFound = true;
            if ($password === $data['password']) {
                $_SESSION['user'] = $u;
                $_SESSION['role'] = $data['role'];
                header("Location: cross_validate_app.php");
                exit;
            } else {
                $loginError = "Invalid password.";
            }
            break;
        }
    }
    if (!$userFound) $loginError = "Unknown user.";
}

// Require Login
if (!isset($_SESSION['user'])) {
    // Show Login UI
    ?>
    <!DOCTYPE html>
    <html>
    <head>
        <meta charset="UTF-8">
        <title>Login - Attendance Recon Pro</title>
        <link rel="icon" type="image/png" href="assets/logo_circle.png">
        <style>
            * { box-sizing: border-box; margin: 0; padding: 0; }
            body { 
                background: #f1f5f9; 
                color: #1e293b; 
                font-family: 'Inter', 'Segoe UI', Arial, sans-serif; 
                height: 100vh; 
                overflow: hidden; 
            }
            .login-page { 
                display: flex; 
                height: 100vh; 
                width: 100%; 
            }
            .login-left { 
                flex: 1.2; 
                background: linear-gradient(rgba(30, 58, 138, 0.6), rgba(15, 23, 42, 0.7)), 
                            url('assets/melcom_mall.png') center/cover no-repeat; 
                display: flex; 
                flex-direction: column; 
                justify-content: center; 
                align-items: center; 
                padding: 60px; 
                color: white; 
                text-align: center;
                position: relative;
            }
            .login-left::before {
                content: "";
                position: absolute;
                top: 0; left: 0; right: 0; bottom: 0;
                background: url('https://www.transparenttextures.com/patterns/carbon-fibre.png');
                opacity: 0.1;
            }
            .login-left h2 { 
                font-size: 48px; 
                font-weight: 900; 
                text-transform: uppercase; 
                letter-spacing: -1px; 
                margin-bottom: 10px;
                text-shadow: 0 4px 12px rgba(0,0,0,0.3);
            }
            .login-left p { 
                font-size: 18px; 
                opacity: 0.9; 
                font-weight: 500;
                letter-spacing: 2px;
                text-transform: uppercase;
            }
            .login-right { 
                flex: 0.8; 
                background: white; 
                display: flex; 
                flex-direction: column; 
                justify-content: center; 
                align-items: center; 
                padding: 60px; 
                box-shadow: -10px 0 30px rgba(0,0,0,0.05);
                z-index: 10;
            }
            .login-form-container {
                width: 100%;
                max-width: 380px;
            }
            .brand-logo {
                text-align: center;
                margin-bottom: 40px;
            }
            .brand-logo svg {
                width: 60px;
                height: 60px;
                fill: #1e3a8a;
                margin-bottom: 16px;
            }
            .brand-logo h1 {
                font-size: 24px;
                font-weight: 800;
                color: #1e3a8a;
                letter-spacing: -0.5px;
            }
            .login-right .sub { color: #64748b; margin-bottom: 32px; font-size: 14px; text-align: center; }
            .input-group { margin-bottom: 24px; }
            .input-group label { display: block; font-size: 11px; font-weight: 800; color: #1e3a8a; margin-bottom: 8px; text-transform: uppercase; letter-spacing: 1px; }
            .input-group input { 
                width: 100%; 
                padding: 14px 16px; 
                border: 2px solid #e2e8f0; 
                border-radius: 12px; 
                font-size: 15px; 
                outline: none; 
                transition: all 0.3s; 
                background: #f8fafc;
                color: #1e293b;
            }
            .input-group input:focus { 
                border-color: #1e3a8a; 
                background: white;
                box-shadow: 0 4px 12px rgba(30, 58, 138, 0.08); 
            }
            .btn-login { 
                width: 100%; 
                padding: 16px; 
                background: #1e3a8a; 
                color: white; 
                border: none; 
                border-radius: 12px; 
                font-weight: 800; 
                font-size: 16px; 
                cursor: pointer; 
                transition: all 0.3s; 
                box-shadow: 0 8px 20px rgba(30, 58, 138, 0.2);
            }
            .btn-login:hover { 
                background: #172554; 
                transform: translateY(-2px);
                box-shadow: 0 12px 24px rgba(30, 58, 138, 0.3);
            }
            .btn-login:active { transform: translateY(0); }
            .err { 
                background: #fff1f2; 
                color: #be123c; 
                padding: 14px; 
                border-radius: 12px; 
                margin-bottom: 24px; 
                border: 1px solid #fecdd3; 
                font-size: 13px; 
                text-align: center; 
                font-weight: 600;
            }

            @media (max-width: 900px) {
                .login-left { display: none; }
                .login-right { flex: 1; padding: 40px 20px; }
            }
        </style>
    </head>
    <body>
        <div class="login-page">
            <div class="login-left">
                <h2>POS Monitor</h2>
                <p>Biometric Monitor</p>
            </div>
            <div class="login-right">
                <div class="login-form-container">
                    <div class="brand-logo">
                        <svg viewBox="0 0 24 24"><path d="M12,2A10,10 0 0,0 2,12A10,10 0 0,0 12,22A10,10 0 0,0 22,12A10,10 0 0,0 12,2M12,4A8,8 0 0,1 20,12A8,8 0 0,1 12,20A8,8 0 0,1 4,12A8,8 0 0,1 12,4M12,6A6,6 0 0,0 6,12A6,6 0 0,0 12,18A6,6 0 0,0 18,12A6,6 0 0,0 12,6M12,8A4,4 0 0,1 16,12A4,4 0 0,1 12,16A4,4 0 0,1 8,12A4,4 0 0,1 12,8Z" /></svg>
                        <h1>Attendance</h1>
                    </div>
                    <div class="sub">Administrator Login</div>
                    <?php if ($loginError): ?><div class="err"><?php echo htmlspecialchars($loginError); ?></div><?php endif; ?>
                    <form method="POST">
                        <div class="input-group">
                            <label>Username</label>
                            <input type="text" name="login_username" required autofocus placeholder="Enter your username">
                        </div>
                        <div class="input-group">
                            <label>Password</label>
                            <input type="password" name="login_password" required placeholder="••••••••">
                        </div>
                        <button type="submit" class="btn-login">Sign In</button>
                    </form>
                </div>
            </div>
        </div>
    </body>
    </html>
    <?php
    exit;
}

// User is authenticated
$ROLE = $_SESSION['role'];

require_once __DIR__ . '/configApp.php';

// ==================== CROSS-VALIDATION HANDLER ====================
$result = null;
$error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['file_a']) && isset($_FILES['file_b'])) {
    try {
        if ($_FILES['file_a']['error'] !== UPLOAD_ERR_OK || $_FILES['file_b']['error'] !== UPLOAD_ERR_OK) {
            throw new Exception("Upload failed. Check post_max_size (currently " . ini_get('post_max_size') . ").");
        }
        $uploadDir = __DIR__ . DIRECTORY_SEPARATOR . 'uploads';
        if (!is_dir($uploadDir)) @mkdir($uploadDir, 0777, true);
        $pathA = $uploadDir . DIRECTORY_SEPARATOR . 'temp_a_' . time() . '.csv';
        $pathB = $uploadDir . DIRECTORY_SEPARATOR . 'temp_b_' . time() . '.csv';
        move_uploaded_file($_FILES['file_a']['tmp_name'], $pathA);
        move_uploaded_file($_FILES['file_b']['tmp_name'], $pathB);
        $script = __DIR__ . DIRECTORY_SEPARATOR . 'cross_validate_raw.php';
        $cmd = "php \"$script\" \"$pathA\" \"$pathB\" --json 2>&1";
        $output = shell_exec($cmd);
        $jsonStart = strpos($output, '{');
        if ($jsonStart !== false) $result = json_decode(substr($output, $jsonStart), true);
        if (file_exists($pathA)) @unlink($pathA);
        if (file_exists($pathB)) @unlink($pathB);
        if (!$result) $error = "Failed to parse output. Raw: " . htmlspecialchars(substr($output, 0, 500));
    } catch (Exception $e) { $error = $e->getMessage(); }
}
$hasResult = ($result !== null);
$isPASS = ($hasResult && $result['status'] === 'PASS');

// ==================== INVESTIGATION HANDLER ====================
$invResult = null;
$invError = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['inv_user']) && isset($_POST['inv_source'])) {
    $invUser = trim($_POST['inv_user']);
    $invDevice = trim($_POST['inv_device'] ?? '');
    $invSource = trim($_POST['inv_source']);
    if (empty($invUser)) {
        $invError = "User Name/ID is required.";
    } elseif (in_array($invSource, ['devices', 'devices+server20']) && empty($invDevice)) {
        $invError = "Device Name is required when pulling from Devices.";
    } else {
        $invFrom = trim($_POST['inv_from'] ?? '');
        $invTo = trim($_POST['inv_to'] ?? '');
        $script = __DIR__ . DIRECTORY_SEPARATOR . 'investigate_user_backend.php';
        $cmd = "php \"$script\" --user \"$invUser\" --source \"$invSource\"";
        if ($invDevice) $cmd .= " --device \"$invDevice\"";
        if ($invFrom) $cmd .= " --from $invFrom";
        if ($invTo) $cmd .= " --to $invTo";
        $cmd .= " --json 2>&1";
        $output = shell_exec($cmd);
        $jsonStart = strpos($output, '{');
        if ($jsonStart !== false) $invResult = json_decode(substr($output, $jsonStart), true);
        if (!$invResult) { $invError = "Failed. Raw: " . htmlspecialchars(substr($output ?? '', 0, 500)); }
        elseif (isset($invResult['error'])) { $invError = $invResult['error']; $invResult = null; }
    }
}

// ==================== PAYROLL HANDLER ====================
$payResult = null;
$payError = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['pay_user']) && isset($_POST['pay_source'])) {
    $payUser = trim($_POST['pay_user']);
    $paySource = trim($_POST['pay_source']);
    if (empty($payUser)) {
        $payError = "User Name/Badge is required.";
    } else {
        $payFrom = trim($_POST['pay_from'] ?? '');
        $payTo = trim($_POST['pay_to'] ?? '');
        $script = __DIR__ . DIRECTORY_SEPARATOR . 'payroll_export_backend.php';
        $cmd = "php \"$script\" --user \"$payUser\" --source \"$paySource\"";
        if ($payFrom) $cmd .= " --from $payFrom";
        if ($payTo) $cmd .= " --to $payTo";
        $cmd .= " --json 2>&1";
        $output = shell_exec($cmd);
        $jsonStart = strpos($output, '{');
        if ($jsonStart !== false) $payResult = json_decode(substr($output, $jsonStart), true);
        if (!$payResult) { $payError = "Failed. Raw: " . htmlspecialchars(substr($output ?? '', 0, 500)); }
        elseif (isset($payResult['error'])) { $payError = $payResult['error']; $payResult = null; }
    }
}

// Load device list from Oracle (No longer using CSV)
require_once __DIR__ . '/config.php';
$deviceList = [];
$conn = getOracleConnection();
if ($conn) {
    $sql = "SELECT DEVICE_NO as ID, NAME, IP_ADDRESS as IP FROM DEVICES WHERE STATUS != 'Retired' ORDER BY NAME ASC";
    $stmt = oci_parse($conn, $sql);
    oci_execute($stmt);
    while (($row = oci_fetch_array($stmt, OCI_ASSOC)) !== false) {
        $deviceList[] = ['id' => $row['ID'], 'name' => $row['NAME'], 'ip' => $row['IP']];
    }
    oci_free_statement($stmt);
    oci_close($conn);
}

// Determine active tab based on role and requests
$activeTab = 'recon';
if ($ROLE === 'devices') $activeTab = 'devices';
if ($ROLE === 'payroll') $activeTab = 'payroll';
if ($ROLE === 'investigate') $activeTab = 'investigate';

if ($invResult || $invError || (isset($_POST['inv_user']))) $activeTab = 'investigate';
if ($payResult || $payError || (isset($_POST['pay_user']))) $activeTab = 'payroll';
if (isset($_GET['tab']) && $_GET['tab'] === 'devices') $activeTab = 'devices';

// Security Override
if ($ROLE === 'rakesh') $activeTab = 'investigate';
if ($ROLE === 'devices') $activeTab = 'devices';
if ($ROLE === 'payroll') $activeTab = 'payroll';
if ($ROLE === 'investigate') $activeTab = 'investigate';
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>Attendance Recon Pro</title>
    <style>
        :root {
            --bg-body: #f8fafc;
            --bg-card: #ffffff;
            --bg-sidebar: linear-gradient(180deg, #ffffff 0%, #f0f7ff 100%);
            --bg-input: #f1f5f9;
            --text-main: #0f172a;
            --text-sub: #64748b;
            --accent: #3b82f6;
            --border: #e2e8f0;
            --status-online: #22c55e;
            --status-offline: #ef4444;
            --status-pending: #f59e0b;
            --sidebar-width: 260px;
        }

        [data-theme="dark"] {
            --bg-body: #0b1120;
            --bg-card: #141b2d;
            --bg-sidebar: linear-gradient(180deg, #0f172a 50%, #0b1120 100%);
            --bg-input: #1e293b;
            --text-main: #f8fafc;
            --text-sub: #94a3b8;
            --accent: #3b82f6;
            --border: #1e293b;
            --status-online: #22c55e;
            --status-offline: #ef4444;
            --status-pending: #f59e0b;
        }

        body { background: var(--bg-body); color: var(--text-main); font-family: 'Inter', 'Segoe UI', Arial, sans-serif; min-height: 100vh; margin: 0; padding: 0; transition: background 0.3s, color 0.3s; overflow-x: hidden; }
        
        .app-layout { display: flex; min-height: 100vh; width: 100%; transition: all 0.3s ease; }
        
        .app-sidebar { 
            width: var(--sidebar-width); 
            background: var(--bg-sidebar); 
            border-right: 1px solid var(--border); 
            display: flex; flex-direction: column; 
            padding: 24px 16px; 
            position: fixed; top: 0; bottom: 0; left: 0;
            z-index: 50;
            transition: width 0.3s ease;
            overflow: hidden;
        }
        
        .sidebar-logo { display: flex; align-items: center; justify-content: center; margin-bottom: 40px; }
        .sidebar-logo svg { width: 40px; height: 40px; fill: var(--accent); }
        
        .app-main { 
            flex: 1; 
            margin-left: var(--sidebar-width); 
            display: flex; flex-direction: column; 
            min-height: 100vh; 
            transition: margin-left 0.3s ease;
        }
        
        .app-layout.collapsed .app-sidebar { width: 80px; }
        .app-layout.collapsed .app-main { margin-left: 80px; }
        .app-layout.collapsed .tab-text { display: none; }
        .app-layout.collapsed .tab { justify-content: center; padding: 14px 0; }
        
        .app-header {
            height: 80px; padding: 0 40px;
            display: flex; justify-content: space-between; align-items: center;
            border-bottom: 1px solid var(--border);
            background: var(--bg-body);
            position: sticky; top: 0; z-index: 40;
        }
        
        .app-content { padding: 40px; width: 100%; max-width: 1400px; margin: 0 auto; }

        /* Sidebar Navigation */
        .tabs { display: flex; flex-direction: column; gap: 8px; }
        .tab { 
            padding: 14px 20px; 
            background: transparent; color: var(--text-sub); 
            border: none; border-radius: 12px; 
            cursor: pointer; font-weight: 600; font-size: 14px; 
            transition: all 0.2s; display: flex; align-items: center; gap: 12px;
        }
        .tab svg { width: 20px; height: 20px; fill: currentColor; }
        .tab:hover { color: var(--text-main); background: var(--bg-input); }
        .tab.active { background: var(--accent); color: white; }
        
        .tab-content { display: none; background: var(--bg-card); border: 1px solid var(--border); border-radius: 16px; padding: 28px; box-shadow: 0 2px 8px rgba(0,0,0,0.02); }
        .tab-content.active { display: block; animation: fadeIn 0.4s ease-out; }
        #tab-devices.tab-content { background: transparent; border: none; padding: 0; box-shadow: none; }

        /* Components */
        .card-title { font-size: 16px; font-weight: 700; color: var(--text-main); margin-bottom: 16px; padding-bottom: 10px; border-bottom: 1px solid var(--border); }
        .row { display: flex; gap: 16px; margin-bottom: 16px; }
        .col { flex: 1; }
        .col label { display: block; font-size: 11px; font-weight: 700; color: var(--text-sub); text-transform: uppercase; letter-spacing: 1px; margin-bottom: 6px; }
        .input-field { width: 100%; padding: 12px 16px; background: var(--bg-input); border: 1px solid var(--border); border-radius: 8px; color: var(--text-main); font-size: 13px; outline: none; transition: all 0.2s; }
        .input-field:focus { border-color: var(--accent); background: var(--bg-card); box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.1); }
        select.input-field { cursor: pointer; }
        .btn { display: inline-flex; align-items: center; justify-content: center; gap: 8px; padding: 12px 24px; color: white; border: none; border-radius: 10px; font-size: 13px; font-weight: 700; cursor: pointer; transition: all 0.2s; box-shadow: 0 2px 4px rgba(0,0,0,0.05); }
        .btn:hover { transform: translateY(-2px); box-shadow: 0 6px 12px rgba(0,0,0,0.1); filter: brightness(1.05); }
        .btn-blue { background: var(--accent); }
        .btn-emerald { background: var(--status-online); }
        .btn-stop { background: var(--text-sub); }

        /* Devices Tab Enhanced Styles */
        .summary-grid { display: grid; grid-template-columns: repeat(4, 1fr); gap: 24px; margin-bottom: 32px; }
        .summary-card { 
            background: var(--bg-card); border-radius: 16px; padding: 24px; text-align: left; 
            border: 1px solid var(--border); box-shadow: 0 4px 12px rgba(0,0,0,0.02); 
            display: flex; flex-direction: column; justify-content: space-between;
        }
        
        .summary-header { display: flex; align-items: center; gap: 16px; margin-bottom: 20px; }
        .summary-icon { width: 48px; height: 48px; border-radius: 12px; display: flex; align-items: center; justify-content: center; }
        .summary-icon svg { width: 24px; height: 24px; fill: white; }
        
        .summary-card.total .summary-icon { background: var(--accent); }
        .summary-card.online .summary-icon { background: var(--status-online); }
        .summary-card.offline .summary-icon { background: var(--status-offline); }
        .summary-card.last .summary-icon { background: var(--status-pending); }
        
        .summary-card .val { font-size: 32px; font-weight: 800; line-height: 1; color: var(--text-main); margin-bottom: 6px; }
        .summary-card .lbl { font-size: 14px; font-weight: 600; color: var(--text-main); margin-bottom: 4px; }
        .summary-card .sub-lbl { font-size: 12px; color: var(--text-sub); }
        
        .summary-card.total .val { color: var(--accent); }
        .summary-card.online .val { color: var(--status-online); }
        .summary-card.offline .val { color: var(--status-offline); }
        .summary-card.last .val { color: var(--status-pending); font-size: 24px; font-family: 'Inter', sans-serif; }

        .device-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(200px, 1fr)); gap: 20px; }
        .device-card { 
            background: var(--bg-card); border-radius: 16px; padding: 24px 16px; text-align: center; 
            border: 1px solid var(--border); transition: all 0.2s;
            display: flex; flex-direction: column; align-items: center;
        }
        .device-card:hover { transform: translateY(-4px); box-shadow: 0 12px 24px rgba(0,0,0,0.08); border-color: var(--accent); }
        
        .node-icon { width: 48px; height: 48px; margin-bottom: 16px; border-radius: 12px; padding: 10px; }
        .device-card.online .node-icon { background: rgba(34, 197, 94, 0.1); border: 1px solid rgba(34, 197, 94, 0.2); }
        .device-card.offline .node-icon { background: rgba(239, 68, 68, 0.1); border: 1px solid rgba(239, 68, 68, 0.2); }
        .device-card.pinging .node-icon { background: rgba(245, 158, 11, 0.1); border: 1px solid rgba(245, 158, 11, 0.2); }
        .node-icon svg { width: 100%; height: 100%; }
        .device-card.online .node-icon svg { fill: var(--status-online); }
        .device-card.offline .node-icon svg { fill: var(--status-offline); }
        .device-card.pinging .node-icon svg { fill: var(--status-pending); }
        
        .device-name { font-weight: 800; font-size: 15px; color: var(--text-main); margin-bottom: 4px; }
        .device-ip { font-size: 12px; color: var(--text-sub); margin-bottom: 16px; }
        
        .status-badge { font-size: 10px; font-weight: 800; letter-spacing: 0.5px; padding: 6px 16px; border-radius: 20px; border: 1px solid transparent; text-transform: uppercase; }
        .status-badge.online { color: var(--status-online); border-color: rgba(34, 197, 94, 0.2); background: rgba(34, 197, 94, 0.05); }
        .status-badge.offline { color: var(--status-offline); border-color: rgba(239, 68, 68, 0.2); background: rgba(239, 68, 68, 0.05); }
        .status-badge.pinging { color: var(--status-pending); border-color: rgba(245, 158, 11, 0.2); background: rgba(245, 158, 11, 0.05); }
        
        .ping-time { font-size: 11px; color: var(--status-online); margin-top: 12px; font-weight: 600; display: flex; align-items: center; gap: 4px; justify-content: center; }
        .ping-time.offline { color: var(--text-sub); }
        .ping-dot { width: 6px; height: 6px; border-radius: 50%; background: currentColor; }

        .filter-pills { display: flex; gap: 8px; }
        .filter-pill { padding: 8px 16px; border-radius: 8px; border: 1px solid var(--border); background: var(--bg-card); color: var(--text-sub); font-size: 12px; font-weight: 600; cursor: pointer; transition: all 0.2s; }
        .filter-pill:hover { border-color: var(--accent); color: var(--accent); }
        .filter-pill.active { background: var(--accent); color: white; border-color: var(--accent); }

        .theme-toggle-btn { cursor: pointer; display: flex; align-items: center; justify-content: center; width: 40px; height: 40px; border-radius: 50%; background: var(--bg-input); border: 1px solid var(--border); transition: all 0.2s; }
        .theme-toggle-btn:hover { background: var(--bg-card); transform: translateY(-2px); box-shadow: 0 4px 12px rgba(0,0,0,0.05); }

        @keyframes fadeIn { from { opacity: 0; transform: translateY(10px); } to { opacity: 1; transform: translateY(0); } }
    </style>
    <link rel="icon" type="image/png" href="assets/logo_circle.png">
</head>
<body data-theme="light">
<div class="app-layout">
    <aside class="app-sidebar">
        <div class="sidebar-logo">
            <svg viewBox="0 0 24 24"><path d="M12,2A10,10 0 0,0 2,12A10,10 0 0,0 12,22A10,10 0 0,0 22,12A10,10 0 0,0 12,2M12,4A8,8 0 0,1 20,12A8,8 0 0,1 12,20A8,8 0 0,1 4,12A8,8 0 0,1 12,4M12,6A6,6 0 0,0 6,12A6,6 0 0,0 12,18A6,6 0 0,0 18,12A6,6 0 0,0 12,6M12,8A4,4 0 0,1 16,12A4,4 0 0,1 12,16A4,4 0 0,1 8,12A4,4 0 0,1 12,8Z" /></svg>
        </div>
        <div class="tabs" <?php echo $ROLE==='rakesh'?'style="display:none"':''; ?>>
            <?php if ($ROLE === 'admin'): ?>
            <button class="tab <?php echo $activeTab==='recon'?'active':''; ?>" onclick="switchTab('recon')">
                <svg viewBox="0 0 24 24"><path d="M13,3V9H21V3M13,21H21V11H13M3,21H11V15H3M3,13H11V3H3V13Z"/></svg>
                <span class="tab-text">Dashboard</span>
            </button>
            <?php endif; ?>
            <?php if ($ROLE === 'admin' || $ROLE === 'devices'): ?>
            <button class="tab <?php echo $activeTab==='devices'?'active':''; ?>" onclick="switchTab('devices')">
                <svg viewBox="0 0 24 24"><path d="M4,6H20V16H4M20,18A2,2 0 0,0 22,16V6C22,4.89 21.1,4 20,4H4C2.89,4 2,4.89 2,6V16A2,2 0 0,0 4,18H0V20H24V18H20Z"/></svg>
                <span class="tab-text">Devices</span>
            </button>
            <?php endif; ?>
            <?php if ($ROLE === 'admin' || $ROLE === 'investigate' || $ROLE === 'rakesh'): ?>
            <button class="tab <?php echo $activeTab==='investigate'?'active':''; ?>" onclick="switchTab('investigate')">
                <svg viewBox="0 0 24 24"><path d="M9.5,3A6.5,6.5 0 0,1 16,9.5C16,11.11 15.41,12.59 14.44,13.73L14.71,14H15.5L20.5,19L19,20.5L14,15.5V14.71L13.73,14.44C12.59,15.41 11.11,16 9.5,16A6.5,6.5 0 0,1 3,9.5A6.5,6.5 0 0,1 9.5,3M9.5,5C7,5 5,7 5,9.5C5,12 7,14 9.5,14C12,14 14,12 14,9.5C14,7 12,5 9.5,5Z"/></svg>
                <span class="tab-text">Investigation</span>
            </button>
            <?php endif; ?>
            <?php if ($ROLE === 'admin' || $ROLE === 'payroll'): ?>
            <button class="tab <?php echo $activeTab==='payroll'?'active':''; ?>" onclick="switchTab('payroll')">
                <svg viewBox="0 0 24 24"><path d="M14 2H6C4.9 2 4 2.9 4 4V20C4 21.1 4.9 22 6 22H18C19.1 22 20 21.1 20 20V8L14 2M18 20H6V4H13V9H18V20M16 11V18.1L13.9 16L11.8 18.1L9.7 16L7.6 18.1L5.5 16V11H16Z"/></svg>
                <span class="tab-text">Reports</span>
            </button>
            <?php endif; ?>
        </div>
    </aside>

    <main class="app-main">
        <header class="app-header" style="background: linear-gradient(135deg, #0f172a, #1e3a8a); padding: 16px 32px; border-bottom: 1px solid rgba(255,255,255,0.1); box-shadow: 0 4px 12px rgba(0,0,0,0.1);">
            <div style="display: flex; align-items: center; gap: 24px;">
                <div class="sidebar-toggle-btn" onclick="toggleSidebar()" title="Toggle Sidebar" style="cursor: pointer; padding: 8px; border-radius: 8px; background: rgba(255,255,255,0.1); display: flex; align-items: center; justify-content: center; transition: background 0.2s;">
                    <svg viewBox="0 0 24 24" style="width: 24px; height: 24px; fill: #ffffff;"><path d="M3,6H21V8H3V6M3,11H21V13H3V11M3,16H21V18H3V16Z" /></svg>
                </div>
                <div>
                    <h1 style="font-size: 22px; font-weight: 800; margin-bottom: 2px; color: #ffffff; letter-spacing: -0.5px;">Biometric Monitor</h1>
                    <p style="font-size: 13px; color: #94a3b8; margin: 0; font-weight: 500;">Monitor and manage your biometric devices</p>
                </div>
            </div>
            <div style="display: flex; align-items: center; gap: 24px;">
                <div class="theme-toggle-btn" onclick="toggleTheme()" title="Switch Theme" style="cursor: pointer; width: 40px; height: 40px; border-radius: 50%; background: rgba(255,255,255,0.1); display: flex; align-items: center; justify-content: center; transition: background 0.2s;">
                    <svg viewBox="0 0 24 24" style="width: 20px; height: 20px; fill: #ffffff;"><path d="M12,18C11.11,18 10.26,17.8 9.5,17.45C11.56,16.5 13,14.42 13,12C13,9.58 11.56,7.5 9.5,6.55C10.26,6.2 11.11,6 12,6A6,6 0 0,1 18,12A6,6 0 0,1 12,18M20,8.69V4H15.31L12,0.69L8.69,4H4V8.69L0.69,12L4,15.31V20H8.69L12,23.31L15.31,20H20V15.31L23.31,12L20,8.69Z"/></svg>
                </div>
                <div style="display: flex; align-items: center; gap: 12px; border-left: 1px solid rgba(255,255,255,0.2); padding-left: 24px;">
                    <div style="width: 40px; height: 40px; background: linear-gradient(135deg, #3b82f6, #2563eb); border-radius: 50%; display: flex; align-items: center; justify-content: center; color: white; box-shadow: 0 4px 6px rgba(0,0,0,0.1);">
                        <svg viewBox="0 0 24 24" style="width: 20px; height: 20px; fill: #ffffff;"><path d="M12,4A4,4 0 0,1 16,8A4,4 0 0,1 12,12A4,4 0 0,1 8,8A4,4 0 0,1 12,4M12,14C16.42,14 20,15.79 20,18V20H4V18C4,15.79 7.58,14 12,14Z" /></svg>
                    </div>
                    <div style="display: flex; flex-direction: column;">
                        <span style="font-size: 14px; font-weight: 700; color: #ffffff;"><?php echo htmlspecialchars($_SESSION['user']); ?></span>
                        <a href="?logout=1" style="font-size: 11px; color: #fbbf24; text-decoration: none; font-weight: 600; text-transform: uppercase; letter-spacing: 0.5px;">Administrator</a>
                    </div>
                </div>
            </div>
        </header>

        <div class="app-content" id="mainWrap">


    <!-- ==================== TAB 1: CROSS-VALIDATION ==================== -->
    <div class="tab-content <?php echo $activeTab==='recon'?'active':''; ?>" id="tab-recon">
        <div class="loading-overlay" id="loader">
            <div class="spinner"></div>
            <div class="loading-text" id="loaderText">Processing...</div>
            <div class="loading-detail" id="loaderDetail">Please wait.</div>
            <div class="progress-bar"><div class="progress-fill"></div></div>
        </div>
        <?php if ($error): ?><div class="err"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>

        <form method="POST" enctype="multipart/form-data" id="reconForm">
            <div class="row">
                <div class="col">
                    <label>File A &mdash; Manager's CSV</label>
                    <div class="drop" id="dropA">
                        <div class="ico">&#128196;</div>
                        <div class="fname" id="na">Click or drag CSV here</div>
                        <input type="file" name="file_a" accept=".csv" required onchange="fileSelected('na','dropA',this)">
                    </div>
                </div>
                <div class="col">
                    <label>File B &mdash; Pipeline CSV</label>
                    <div class="drop" id="dropB">
                        <div class="ico">&#128640;</div>
                        <div class="fname" id="nb">Click or drag CSV here</div>
                        <input type="file" name="file_b" accept=".csv" required onchange="fileSelected('nb','dropB',this)">
                    </div>
                </div>
            </div>
            <button type="submit" class="btn btn-blue" id="submitBtn">&#9889; Start Comparison</button>
        </form>

        <!-- AJAX results container -->
        <div id="reconResultsAjax"></div>

        <?php if ($hasResult): ?>
        <div class="results">
            <div style="text-align:center"><div class="badge <?php echo $result['status']; ?>"><?php echo $isPASS ? '&#10004; PERFECT MATCH' : '&#9888; DISCREPANCIES FOUND'; ?></div></div>
            <div class="sg">
                <div class="sc"><div class="sv"><?php echo number_format($result['totalA']); ?></div><div class="sl">File A Punches</div></div>
                <div class="sc"><div class="sv"><?php echo number_format($result['totalB']); ?></div><div class="sl">File B Punches</div></div>
                <div class="sc"><div class="sv" style="color:#22c55e"><?php echo number_format($result['matched']); ?></div><div class="sl">Matched</div></div>
            </div>
            <div class="info-panel">
                <div class="info-title">CSV Column Detection</div>
                <div style="margin-bottom:8px;"><span style="color:#64748b;">File A:</span> <span style="font-family:monospace;"><?php echo htmlspecialchars(implode(' | ', $result['headersA'] ?? [])); ?></span></div>
                <div style="margin-bottom:8px;"><span style="color:#64748b;">File B:</span> <span style="font-family:monospace;"><?php echo htmlspecialchars(implode(' | ', $result['headersB'] ?? [])); ?></span></div>
                <div style="border-top:1px solid #e2e8f0;padding-top:8px;margin-top:8px;"><span style="color:#64748b;">Key:</span> <span style="color:#22c55e;font-weight:600;">Name + Date/Time + DeviceName — Raw counts (no dedup)</span></div>
            </div>
            <?php if (!empty($result['samplesA']) || !empty($result['samplesB'])): ?>
            <div class="info-panel">
                <div class="info-title">Sample Data (First 5 Rows)</div>
                <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;">
                    <div>
                        <div style="color:#64748b;font-size:10px;margin-bottom:4px;">File A:</div>
                        <table style="width:100%;border-collapse:collapse;font-size:11px;"><tr style="color:#64748b;"><td style="padding:2px 4px;">Name</td><td style="padding:2px 4px;">Time</td><td style="padding:2px 4px;">Device</td></tr>
                        <?php foreach (($result['samplesA'] ?? []) as $s): ?><tr style="border-top:1px solid #e2e8f0;"><td style="padding:2px 4px;color:#1e293b;"><?php echo htmlspecialchars($s['name']); ?></td><td style="padding:2px 4px;color:#92400e;"><?php echo htmlspecialchars($s['date']); ?></td><td style="padding:2px 4px;color:#047857;"><?php echo htmlspecialchars($s['devName']); ?></td></tr><?php endforeach; ?>
                        </table>
                    </div>
                    <div>
                        <div style="color:#64748b;font-size:10px;margin-bottom:4px;">File B:</div>
                        <table style="width:100%;border-collapse:collapse;font-size:11px;"><tr style="color:#64748b;"><td style="padding:2px 4px;">Name</td><td style="padding:2px 4px;">Time</td><td style="padding:2px 4px;">Device</td></tr>
                        <?php foreach (($result['samplesB'] ?? []) as $s): ?><tr style="border-top:1px solid #e2e8f0;"><td style="padding:2px 4px;color:#1e293b;"><?php echo htmlspecialchars($s['name']); ?></td><td style="padding:2px 4px;color:#92400e;"><?php echo htmlspecialchars($s['date']); ?></td><td style="padding:2px 4px;color:#047857;"><?php echo htmlspecialchars($s['devName']); ?></td></tr><?php endforeach; ?>
                        </table>
                    </div>
                </div>
            </div>
            <?php endif; ?>
            <?php if (!$isPASS): ?>
                <?php if (!empty($result['sampleMismatches'])): ?>
                <div class="info-panel">
                    <div class="info-title" style="color:#ef4444;">Sample Mismatches (First 10)</div>
                    <table style="width:100%;border-collapse:collapse;font-size:11px;">
                        <tr style="color:#64748b;"><td style="padding:3px 5px;">Name</td><td style="padding:3px 5px;">Time</td><td style="padding:3px 5px;">Device</td><td style="padding:3px 5px;">Status</td><td style="padding:3px 5px;">A</td><td style="padding:3px 5px;">B</td></tr>
                        <?php foreach ($result['sampleMismatches'] as $m): ?>
                        <tr style="border-top:1px solid #e2e8f0;">
                            <td style="padding:3px 5px;color:#1e293b;"><?php echo htmlspecialchars($m['name']); ?></td>
                            <td style="padding:3px 5px;color:#92400e;"><?php echo htmlspecialchars($m['date']); ?></td>
                            <td style="padding:3px 5px;color:#047857;"><?php echo htmlspecialchars($m['devName']); ?></td>
                            <td style="padding:3px 5px;color:<?php echo $m['type']==='Missing in A'?'#ef4444':'#f97316'; ?>;"><?php echo $m['type']; ?></td>
                            <td style="padding:3px 5px;"><?php echo $m['a']; ?></td>
                            <td style="padding:3px 5px;"><?php echo $m['b']; ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </table>
                </div>
                <?php endif; ?>
                <div class="sg" style="grid-template-columns:repeat(2,1fr);">
                    <div class="sc"><div class="sv" style="color:#ef4444"><?php echo number_format($result['missingInA']); ?></div><div class="sl">Missing in File A</div></div>
                    <div class="sc"><div class="sv" style="color:#ef4444"><?php echo number_format($result['missingInB']); ?></div><div class="sl">Missing in File B</div></div>
                </div>
                <p style="text-align:center;"><a class="dl" href="cross_validation_report.csv">&#11015; Download Mismatch Report (CSV)</a></p>

                <?php if ($result['missingInB'] > 0): ?>
                <!-- RECOVERY SECTION -->
                <div style="margin-top:24px;border-top:1px solid #e2e8f0;padding-top:20px;">
                    <div class="info-title" style="color:#d97706;font-size:12px;margin-bottom:12px;">&#128269; RECOVER MISSING RECORDS (<?php echo number_format($result['missingInB']); ?> missing from Pipeline)</div>
                    <div class="row">
                        <div class="col">
                            <label>Search Source</label>
                            <select class="input-field" id="recoverSource">
                                <option value="server20">&#128451; Server 20 (Oracle) — Verify if truly missing</option>
                                <option value="devices">&#128225; Devices — Check if stuck on devices</option>
                                <option value="server23">&#128421; Server 23 (SQL Server) — Check ZK database</option>
                            </select>
                        </div>
                        <div class="col" style="flex:0 0 auto;display:flex;align-items:flex-end;">
                            <button class="btn btn-amber" style="width:auto;padding:10px 20px;margin:0;" id="recoverBtn" onclick="startRecovery()">&#128269; Search</button>
                        </div>
                    </div>
                    <div id="recoverResults" style="margin-top:16px;"></div>
                </div>
                <?php endif; ?>
            <?php endif; ?>
        </div>
        <?php endif; ?>
    </div>

    <!-- ==================== TAB 2: INVESTIGATION ==================== -->
    <div class="tab-content <?php echo $activeTab==='investigate'?'active':''; ?>" id="tab-investigate">
        <div id="invErrorBox" class="err" style="display:none;"></div>

        <style>
            .premium-form-container {
                background: var(--bg-card);
                padding: 32px;
                border-radius: 16px;
                border: 1px solid var(--border);
                margin-bottom: 24px;
                box-shadow: 0 10px 25px -5px rgba(0,0,0,0.05), 0 8px 10px -6px rgba(0,0,0,0.01);
                transition: transform 0.3s ease, box-shadow 0.3s ease;
            }
            .premium-form-container:hover {
                box-shadow: 0 20px 25px -5px rgba(0,0,0,0.05), 0 8px 10px -6px rgba(0,0,0,0.01);
            }
            .premium-label {
                display: block;
                font-size: 11px;
                font-weight: 700;
                color: var(--text-sub);
                text-transform: uppercase;
                letter-spacing: 1.2px;
                margin-bottom: 8px;
            }
            .premium-input {
                width: 100%;
                padding: 14px 16px;
                background: var(--bg-body);
                border: 1px solid var(--border);
                border-radius: 8px;
                font-size: 14px;
                color: var(--text-main);
                outline: none;
                transition: all 0.2s ease;
            }
            .premium-input:focus {
                border-color: #3b82f6;
                box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.15);
                background: var(--bg-card);
            }
            .premium-row {
                display: flex;
                gap: 32px;
                margin-bottom: 24px;
                align-items: flex-end;
            }
            .premium-col {
                flex: 1;
            }
            .btn-emerald-premium {
                background: linear-gradient(135deg, #10b981 0%, #059669 100%);
                color: white;
                border: none;
                padding: 14px 28px;
                border-radius: 8px;
                font-weight: 700;
                font-size: 14px;
                cursor: pointer;
                box-shadow: 0 4px 6px -1px rgba(16, 185, 129, 0.3);
                transition: all 0.2s ease;
                display: inline-flex;
                align-items: center;
                gap: 8px;
            }
            .btn-emerald-premium:hover {
                transform: translateY(-2px);
                box-shadow: 0 10px 15px -3px rgba(16, 185, 129, 0.4);
            }
        </style>
        <form onsubmit="fetchInvestigate(event)" id="invForm">
            <div class="premium-form-container">
                <div class="premium-row">
                    <div class="premium-col">
                        <label class="premium-label">User Identity <span style="font-weight:400; opacity:0.7; text-transform:none; letter-spacing:0;">(Badge or Name)</span></label>
                        <input type="text" name="inv_user" id="inv_user_field" class="premium-input" placeholder="Search..." required>
                    </div>
                    <div class="premium-col">
                        <label class="premium-label">Data Source</label>
                        <select name="inv_source" class="premium-input" required id="invSourceSelect" onchange="toggleDeviceField()">
                            <option value="devices">Hardware</option>
                            <option value="server20"> Server 20 (Oracle)</option>
                            <option value="devices+server20"> Cross-Sync (H + S)</option>
                            <option value="server23"> Server 23</option>
                        </select>
                    </div>
                </div>
                
                <div class="premium-row" id="deviceRow">
                    <div class="premium-col">
                        <label class="premium-label">Specific Terminal <span id="deviceOptional" style="font-weight:400; opacity:0.7; text-transform:none; letter-spacing:0;">(Optional)</span></label>
                        <select name="inv_device" class="premium-input" id="invDeviceSelect">
                            <option value="">Scan all online machines...</option>
                            <?php foreach ($deviceList as $dev): ?>
                            <option value="<?php echo htmlspecialchars($dev['name']); ?>">
                                <?php echo htmlspecialchars($dev['name']); ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                
                <div class="premium-row">
                    <div class="premium-col">
                        <label class="premium-label">Horizon Start</label>
                        <input type="date" name="inv_from" class="premium-input">
                    </div>
                    <div class="premium-col">
                        <label class="premium-label">Horizon End</label>
                        <input type="date" name="inv_to" class="premium-input">
                    </div>
                </div>
                
                <div style="margin-top: 12px;">
                    <button type="submit" class="btn-emerald-premium" id="invBtn">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg>
                        Find User Intelligence
                    </button>
                </div>

                <?php if ($ROLE === 'rakesh'): ?>
                <div id="rakeshControls" style="margin-top: 24px; display: flex; gap: 16px; border-top: 1px solid var(--border); padding-top: 20px; align-items: center; border-radius: 8px;">
                    <div style="flex:1; color: var(--text-sub); font-size: 13px; display: flex; align-items: center; padding-left: 4px;">
                        <span id="stackCount" style="font-weight:800; font-size: 16px; color: var(--text-main); margin-right:8px; background: var(--bg-input); padding: 4px 12px; border-radius: 12px;">0</span> records currently in your list
                    </div>
                    <button type="button" class="btn btn-blue" onclick="downloadRakeshCSV()" id="btnDownload" style="display:none; margin:0; padding: 12px 24px; font-weight: 600; box-shadow: 0 4px 6px -1px rgba(37, 99, 235, 0.2);">📥 Download Cumulative CSV</button>
                    <button type="button" class="btn" onclick="clearStack()" id="btnClear" style="display:none; margin:0; padding: 12px 24px; font-weight: 600; background: var(--bg-input); color: var(--text-main); border: 1px solid var(--border);">🗑️ Clear List</button>
                </div>
                <?php endif; ?>

                <!-- Inline Progress Bar -->
                <div class="inline-loader" id="invInlineLoader">
                    <div style="display: flex; justify-content: space-between; font-size: 11px; font-weight: 700;">
                        <span id="invLoaderText" style="color: #2563eb;">Processing...</span>
                        <span id="invLoaderPct" style="color: #64748b;">0%</span>
                    </div>
                    <div class="progress-thin"><div class="progress-thin-fill" id="invProgressBar"></div></div>
                </div>
            </div>
        </form>

        <div id="invResultsArea"></div>
    </div>

    <!-- ==================== TAB 3: PAYROLL EXPORT ==================== -->
    <div class="tab-content <?php echo $activeTab==='payroll'?'active':''; ?>" id="tab-payroll">
        <div class="loading-overlay" id="payLoader">
            <div class="spinner"></div>
            <div class="loading-text" id="payLoaderText">Generating Export...</div>
            <div class="loading-detail" id="payLoaderDetail">Please wait.</div>
            <div class="progress-bar"><div class="progress-fill"></div></div>
        </div>

        <form onsubmit="fetchPayroll(event)" id="payForm">
            <div style="background: var(--bg-card); padding: 24px; border-radius: 12px; border: 1px solid var(--border); margin-bottom: 24px; box-shadow: 0 1px 3px rgba(0,0,0,0.05);">
                <div class="row">
                    <div class="col">
                        <label>Search Mode</label>
                        <div class="filter-controls" style="width:100%; display:flex;">
                            <button type="button" class="filter-btn active" id="mode-user" onclick="setPayMode('user')" style="flex:1;">By User</button>
                            <button type="button" class="filter-btn" id="mode-device" onclick="setPayMode('device')" style="flex:1;">By Device (Full Branch)</button>
                        </div>
                        <input type="hidden" name="pay_mode" id="pay_mode" value="user">
                    </div>
                    <div class="col">
                        <label>Remote Source</label>
                        <select name="pay_source" class="input-field" required style="padding:10px;">
                            <option value="server23">🖥️ Server 23 (SQL Server)</option>
                            <option value="server20">🗄️ Server 20 (Oracle)</option>
                            <option value="devices">🛰️ ZKTeco Devices (Live Pull)</option>
                        </select>
                    </div>
                </div>

                <div class="row" id="payUserRow">
                    <div class="col">
                        <label>User Identity <span style="color:#64748b;font-weight:400;">(Badge or Name)</span></label>
                        <input type="text" name="pay_user" id="pay_user_field" class="input-field" placeholder="e.g. AC162 or JOHN SMITH" style="padding: 12px;">
                    </div>
                </div>

                <div class="row" id="payDeviceRow" style="display:none;">
                    <div class="col">
                        <label>Select Device / Branch</label>
                        <select name="pay_device" id="pay_device_field" class="input-field" style="padding: 12px;">
                            <option value="">Choose a branch...</option>
                            <?php foreach ($deviceList as $dev): ?>
                            <option value="<?php echo htmlspecialchars($dev['name']); ?>">
                                <?php echo htmlspecialchars($dev['name']); ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="row">
                    <div class="col"><label>Start Date</label><input type="date" name="pay_from" class="input-field"></div>
                    <div class="col"><label>End Date</label><input type="date" name="pay_to" class="input-field"></div>
                </div>
                
                <button type="submit" class="btn btn-emerald" id="payBtn" style="padding:14px;">💱 Generate Specialized Export</button>
            </div>
        </form>

        <div id="payResultsArea"></div>
    </div>

    <!-- ==================== TAB 4: DEVICES ==================== -->
    <div class="tab-content <?php echo $activeTab==='devices'?'active':''; ?>" id="tab-devices">
        <div class="summary-grid">
            <div class="summary-card total">
                <div class="val" id="devTotal">0</div>
                <div class="lbl">Registered Nodes</div>
            </div>
            <div class="summary-card online">
                <div class="val" id="devOnline">0</div>
                <div class="lbl">Pulse Active</div>
            </div>
            <div class="summary-card offline">
                <div class="val" id="devOffline">0</div>
                <div class="lbl">Unreachable</div>
            </div>
            <div class="summary-card last">
                <div class="val" id="devLastCheck">--:--</div>
                <div class="lbl">Last Heartbeat</div>
            </div>
        </div>

        <div class="device-refresh-bar" style="margin-bottom: 32px; background: #ffffff; padding: 16px 24px; border-radius: 12px; border: 1px solid #cbd5e1; display: flex; justify-content: space-between; align-items: center; box-shadow: 0 2px 8px rgba(0,0,0,0.05);">
            <div style="display: flex; align-items: center; gap: 32px;">
                <div class="filter-pills">
                    <div class="filter-pill active" id="filter-all" onclick="filterDevices('all')">All Nodes</div>
                    <div class="filter-pill" id="filter-online" onclick="filterDevices('online')">Pulse Active</div>
                    <div class="filter-pill" id="filter-offline" onclick="filterDevices('offline')">Unreachable</div>
                </div>
                <div id="devStatus" style="color: #64748b; font-weight: 800; font-size: 11px; text-transform: uppercase; letter-spacing: 1px; display: flex; align-items: center; gap: 8px;">
                    <span style="width: 8px; height: 8px; border-radius: 50%; background: #f59e0b; display: inline-block;"></span>
                    System Ready
                </div>
            </div>
            <div style="display: flex; align-items: center; gap: 24px;">
                <div id="devCountdown" style="color: #64748b; font-size: 11px; font-weight: 800; font-family: 'Consolas', monospace; background: #f8fafc; padding: 6px 12px; border-radius: 8px;"></div>
                <button onclick="refreshDevices()" id="btnRefresh" class="btn btn-blue" style="margin:0; padding: 10px 24px; font-size: 12px; border-radius: 8px;">⚡ Run Pulse Scan</button>
                <button onclick="stopPinging()" id="btnStop" class="btn btn-stop" style="margin:0; display:none; padding: 10px 24px; font-size: 12px; border-radius: 8px;">⏸ Stop</button>
            </div>
        </div>

        <div class="device-grid" id="devGrid"></div>
    </div>
</div> <!-- End mainWrap -->
</main> <!-- End app-main -->
</div> <!-- End app-layout -->

<script>
function toggleSidebar() {
    document.querySelector('.app-layout').classList.toggle('collapsed');
}

function toggleTheme() {
    const body = document.body;
    const currentTheme = body.getAttribute('data-theme') || 'light';
    const newTheme = currentTheme === 'light' ? 'dark' : 'light';
    body.setAttribute('data-theme', newTheme);
    localStorage.setItem('recon_theme', newTheme);
    
    const btn = document.querySelector('.theme-toggle-btn');
    if (btn) btn.innerHTML = newTheme === 'light' ? '0' : '1';
}

(function() {
    const savedTheme = localStorage.getItem('recon_theme');
    if (savedTheme) {
        document.addEventListener('DOMContentLoaded', () => {
            document.body.setAttribute('data-theme', savedTheme);
            const btn = document.querySelector('.theme-toggle-btn');
            if (btn) btn.innerHTML = savedTheme === 'light' ? '0' : '1';
        });
    }
})();

// JSON Safety Helper (Strips PHP Warnings)
function parseSafeJSON(raw) {
    try {
        const start = raw.indexOf('{');
        const end = raw.lastIndexOf('}');
        if (start === -1 || end === -1) throw new Error("No JSON record found in response.");
        return JSON.parse(raw.substring(start, end + 1));
    } catch (e) {
        throw new Error("Data Error: " + e.message + "<br><small>Raw Output: " + raw.substring(0, 300) + "...</small>");
    }
}

// Payroll Tab Logic
function setPayMode(mode) {
    document.getElementById('pay_mode').value = mode;
    document.getElementById('mode-user').classList.toggle('active', mode === 'user');
    document.getElementById('mode-device').classList.toggle('active', mode === 'device');
    document.getElementById('payUserRow').style.display = (mode === 'user' ? 'flex' : 'none');
    document.getElementById('payDeviceRow').style.display = (mode === 'device' ? 'flex' : 'none');
    document.getElementById('pay_user_field').required = (mode === 'user');
    document.getElementById('pay_device_field').required = (mode === 'device');
}

function fetchPayroll(e) {
    e.preventDefault();
    const form = e.target;
    showLoader('payLoader', 'payLoaderText', 'payLoaderDetail', 'Generating Payroll...', 'Processing records...');
    document.getElementById('payBtn').disabled = true;
    document.getElementById('payResultsArea').innerHTML = '';

    const fd = new FormData(form);
    const xhr = new XMLHttpRequest();
    xhr.open('POST', 'payroll_export_backend.php', true);
    xhr.onload = function() {
        document.getElementById('payLoader').classList.remove('show');
        document.getElementById('payBtn').disabled = false;
        if (xhr.status === 200) {
            try {
                const data = parseSafeJSON(xhr.responseText);
                if (data.error) {
                    document.getElementById('payResultsArea').innerHTML = '<div class="err">' + data.error + '</div>';
                } else {
                    renderPayrollResults(data);
                }
            } catch (err) {
                document.getElementById('payResultsArea').innerHTML = '<div class="err">' + err.message + '</div>';
            }
        } else {
            document.getElementById('payResultsArea').innerHTML = '<div class="err">Server Error (HTTP ' + xhr.status + ')</div>';
        }
    };
    xhr.send(fd);
}

function renderPayrollResults(r) {
    let html = '<div class="results" style="animation:fadeIn 0.5s ease;">';
    html += '<div class="sg">';
    html += '<div class="sc"><div class="sv" style="font-size:16px;">' + r.displayName + '</div><div class="sl">Target</div></div>';
    html += '<div class="sc"><div class="sv" style="color:#059669">' + Number(r.total_records).toLocaleString() + '</div><div class="sl">Records Exported</div></div>';
    html += '<div class="sc"><div class="sv" style="color:#d97706;font-size:14px;">' + r.date_from + ' \u2192 ' + r.date_to + '</div><div class="sl">Range</div></div>';
    html += '</div>';

    if (r.total_records > 0) {
        html += '<div class="info-panel"><div class="info-title" style="color:#059669;">Output Preview (First 20)</div>';
        html += '<div class="payroll-preview">' + (r.sample || []).join('\n') + '</div></div>';
        html += '<div class="row" style="margin-top:20px;">';
        html += '<div class="col" style="text-align:center;"><a class="btn btn-emerald" style="text-decoration:none;" href="' + r.payroll_file + '">\u2b07 Download TXT</a></div>';
        html += '<div class="col" style="text-align:center;"><a class="btn btn-blue" style="text-decoration:none;" href="' + r.csv_file + '">\u2b07 Download CSV</a></div>';
        html += '</div>';
    } else {
        html += '<div class="err" style="text-align:center;background:#f8fafc;color:#64748b;">No records found for this criteria.</div>';
    }
    html += '</div>';
    document.getElementById('payResultsArea').innerHTML = html;
}

// Tab Switching
function switchTab(id) {
    document.querySelectorAll('.tab').forEach(t => t.classList.remove('active'));
    document.querySelectorAll('.tab-content').forEach(c => c.classList.remove('active'));
    
    // Find the actual button/tab header
    document.querySelectorAll('.tab').forEach(function(t) {
        if (t.innerText.toLowerCase().includes(id.toLowerCase())) t.classList.add('active');
    });
    
    document.getElementById('tab-' + id).classList.add('active');
}

function fileSelected(nameId, dropId, input) {
    if (input.files.length > 0) {
        document.getElementById(nameId).textContent = input.files[0].name + ' (' + (input.files[0].size / 1048576).toFixed(1) + ' MB)';
        document.getElementById(dropId).classList.add('active');
    }
}

function showLoader(loaderId, textId, detailId, text, detail) {
    document.getElementById(loaderId).classList.add('show');
    document.getElementById(textId).textContent = text;
    document.getElementById(detailId).textContent = detail;
}

document.getElementById('reconForm').addEventListener('submit', function(e) {
    e.preventDefault();
    var form = this;
    var fileA = form.querySelector('[name=file_a]');
    var fileB = form.querySelector('[name=file_b]');
    if (!fileA.files.length || !fileB.files.length) { alert('Please select both files.'); return; }
    
    var sizeA = (fileA.files[0].size / 1048576).toFixed(1);
    var sizeB = (fileB.files[0].size / 1048576).toFixed(1);
    showLoader('loader', 'loaderText', 'loaderDetail', 'Uploading & Comparing...', 'File A: ' + sizeA + ' MB | File B: ' + sizeB + ' MB');
    document.getElementById('submitBtn').disabled = true;
    document.getElementById('submitBtn').textContent = 'Processing...';
    document.getElementById('reconResultsAjax').innerHTML = '';
    
    var fd = new FormData();
    fd.append('file_a', fileA.files[0]);
    fd.append('file_b', fileB.files[0]);
    
    var xhr = new XMLHttpRequest();
    xhr.open('POST', 'cross_validate_ajax.php', true);
    xhr.upload.onprogress = function(e) {
        if (e.lengthComputable) {
            var pct = Math.round(e.loaded / e.total * 100);
            document.getElementById('loaderDetail').textContent = 'Uploading... ' + pct + '%';
            if (pct >= 100) document.getElementById('loaderDetail').textContent = 'Comparing records... This may take a minute.';
        }
    };
    xhr.onload = function() {
        document.getElementById('loader').classList.remove('show');
        document.getElementById('submitBtn').disabled = false;
        document.getElementById('submitBtn').textContent = '\u26a1 Start Comparison';
        if (xhr.status === 200) {
            try {
                var data = parseSafeJSON(xhr.responseText);
                if (data.error) {
                    document.getElementById('reconResultsAjax').innerHTML = '<div class="err">' + data.error + '</div>';
                } else {
                    renderReconResults(data);
                }
            } catch(e) {
                document.getElementById('reconResultsAjax').innerHTML = '<div class="err">' + e.message + '</div>';
            }
        } else {
            document.getElementById('reconResultsAjax').innerHTML = '<div class="err">Server error (HTTP ' + xhr.status + ')</div>';
        }
    };
    xhr.onerror = function() {
        document.getElementById('loader').classList.remove('show');
        document.getElementById('submitBtn').disabled = false;
        document.getElementById('submitBtn').textContent = '\u26a1 Start Comparison';
        document.getElementById('reconResultsAjax').innerHTML = '<div class="err">Network error. Check connection.</div>';
    };
    xhr.send(fd);
});

function renderReconResults(r) {
    var isPASS = (r.status === 'PASS');
    var html = '<div class="results" style="animation:fadeIn 0.5s ease;">';
    
    // Status badge
    html += '<div style="text-align:center"><div class="badge ' + r.status + '">' + (isPASS ? '\u2714 PERFECT MATCH' : '\u26a0 DISCREPANCIES FOUND') + '</div></div>';
    
    // Stats
    html += '<div class="sg">';
    html += '<div class="sc"><div class="sv">' + Number(r.totalA).toLocaleString() + '</div><div class="sl">File A Punches (' + Number(r.file_a_records).toLocaleString() + ' rows)</div></div>';
    html += '<div class="sc"><div class="sv">' + Number(r.totalB).toLocaleString() + '</div><div class="sl">File B Punches (' + Number(r.file_b_records).toLocaleString() + ' rows)</div></div>';
    html += '<div class="sc"><div class="sv" style="color:#22c55e">' + Number(r.matched).toLocaleString() + '</div><div class="sl">Matched</div></div>';
    html += '</div>';
    
    // Column detection
    html += '<div class="info-panel">';
    html += '<div class="info-title">CSV Column Detection</div>';
    html += '<div style="margin-bottom:8px;"><span style="color:#64748b;">File A:</span> <span style="font-family:monospace;">' + (r.headersA || []).join(' | ') + '</span></div>';
    html += '<div style="margin-bottom:8px;"><span style="color:#64748b;">File B:</span> <span style="font-family:monospace;">' + (r.headersB || []).join(' | ') + '</span></div>';
    html += '<div style="border-top:1px solid #e2e8f0;padding-top:8px;margin-top:8px;"><span style="color:#64748b;">Key:</span> <span style="color:#22c55e;font-weight:600;">Name + Date/Time + Device No + Device Name</span></div>';
    html += '</div>';
    
    if (!isPASS) {
        // Sample mismatches
        if (r.sampleMismatches && r.sampleMismatches.length > 0) {
            html += '<div class="info-panel">';
            html += '<div class="info-title" style="color:#ef4444;">Sample Mismatches (First 10)</div>';
            html += '<table style="width:100%;border-collapse:collapse;font-size:11px;"><tr style="color:#64748b;"><td style="padding:3px 5px;">Name</td><td style="padding:3px 5px;">Time</td><td style="padding:3px 5px;">D.No</td><td style="padding:3px 5px;">Device</td><td style="padding:3px 5px;">Status</td><td style="padding:3px 5px;">A</td><td style="padding:3px 5px;">B</td></tr>';
            for (var i = 0; i < r.sampleMismatches.length; i++) {
                var m = r.sampleMismatches[i];
                var sc = m.type === 'Missing in A' ? '#ef4444' : '#f97316';
                html += '<tr style="border-top:1px solid #e2e8f0;"><td style="padding:3px 5px;color:#1e293b;">' + m.name + '</td><td style="padding:3px 5px;color:#92400e;">' + m.date + '</td><td style="padding:4px 5px;color:#64748b;font-weight:700;">' + m.devNo + '</td><td style="padding:3px 5px;color:#047857;">' + m.devName + '</td><td style="padding:3px 5px;color:' + sc + ';">' + m.type + '</td><td style="padding:3px 5px;">' + m.a + '</td><td style="padding:3px 5px;">' + m.b + '</td></tr>';
            }
            html += '</table></div>';
        }
        
        // Missing counts
        html += '<div class="sg" style="grid-template-columns:repeat(2,1fr);">';
        html += '<div class="sc"><div class="sv" style="color:#ef4444">' + Number(r.missingInA).toLocaleString() + '</div><div class="sl">Missing in File A</div></div>';
        html += '<div class="sc"><div class="sv" style="color:#ef4444">' + Number(r.missingInB).toLocaleString() + '</div><div class="sl">Missing in File B</div></div>';
        html += '</div>';
        
        // Download link
        html += '<p style="text-align:center;"><a class="dl" href="cv_exports/cross_validation_report.csv">\u2b07 Download Mismatch Report (CSV)</a></p>';
        
        // Recovery section
        if (r.missingInB > 0) {
            html += '<div style="margin-top:24px;border-top:1px solid #e2e8f0;padding-top:20px;">';
            html += '<div class="info-title" style="color:#d97706;font-size:12px;margin-bottom:12px;">\ud83d\udd0d RECOVER MISSING RECORDS (' + Number(r.missingInB).toLocaleString() + ' missing from Pipeline)</div>';
            html += '<div class="row"><div class="col"><label>Search Source</label><select class="input-field" id="recoverSource"><option value="server20">\ud83d\uddc1 Server 20 (Oracle) — Verify if truly missing</option><option value="devices">\ud83d\udce1 Devices — Check if stuck on devices</option><option value="server23">\ud83d\udda5 Server 23 (SQL Server) — Check ZK database</option></select></div><div class="col" style="flex:0 0 auto;display:flex;align-items:flex-end;"><button class="btn btn-amber" style="width:auto;padding:10px 20px;margin:0;" id="recoverBtn" onclick="startRecovery()">\ud83d\udd0d Search</button></div></div>';
            html += '<div id="recoverResults" style="margin-top:16px;"></div>';
            html += '</div>';
        }
    }
    
    html += '</div>';
    document.getElementById('reconResultsAjax').innerHTML = html;
}

function toggleDeviceField() {
    var src = document.getElementById('invSourceSelect').value;
    var row = document.getElementById('deviceRow');
    var devSelect = document.getElementById('invDeviceSelect');
    
    if (src === 'devices' || src === 'devices+server20') {
        row.style.display = 'flex';
        // devSelect.required = true; // Disabled to avoid focus errors, validation handled by PHP/AJAX
    } else {
        row.style.display = 'none';
        devSelect.required = false;
    }
}

// Initial toggle
toggleDeviceField();

function fetchInvestigate(event) {
    if (event) event.preventDefault();
    
    var form = document.getElementById('invForm');
    var fd = new FormData(form);
    
    var resArea = document.getElementById('invResultsArea');
    var errBox = document.getElementById('invErrorBox');
    var loader = document.getElementById('invInlineLoader');
    var pb = document.getElementById('invProgressBar');
    var pctText = document.getElementById('invLoaderPct');
    var btn = document.getElementById('invBtn');
    
    // Reset UI
    resArea.innerHTML = '';
    errBox.style.display = 'none';
    loader.classList.add('show');
    pb.style.width = '5%';
    btn.disabled = true;
    btn.innerHTML = '\u231b Searching...';
    
    var xhr = new XMLHttpRequest();
    xhr.open('POST', 'investigate_user_backend.php', true);
    
    // Smooth Progress simulation
    var pct = 5;
    var timer = setInterval(function() {
        if (pct < 95) {
            pct += (95 - pct) * 0.1;
            pb.style.width = pct + '%';
            pctText.textContent = Math.round(pct) + '%';
        }
    }, 400);

    xhr.onload = function() {
        clearInterval(timer);
        loader.classList.remove('show');
        btn.disabled = false;
        btn.innerHTML = '\ud83d\udd0d Find User Intelligence';
        
        if (xhr.status === 200) {
            try {
                var data = parseSafeJSON(xhr.responseText);
                if (data.error) {
                    errBox.textContent = data.error;
                    errBox.style.display = 'block';
                } else {
                    renderInvestigationResults(data);
                }
            } catch(e) {
                errBox.innerHTML = e.message;
                errBox.style.display = 'block';
            }
        } else {
            errBox.textContent = 'Server Unavailable (HTTP ' + xhr.status + ')';
            errBox.style.display = 'block';
        }
    };
    
    xhr.onerror = function() {
        clearInterval(timer);
        loader.classList.remove('show');
        btn.disabled = false;
        errBox.textContent = 'Network offline or timeout.';
        errBox.style.display = 'block';
    };
    
    xhr.send(fd);
}

    function renderInvestigationResults(data) {
        var isRakesh = (<?php echo json_encode($ROLE==='rakesh'); ?>);
        var samples = data.sample || [];
        
        // FOR RAKESH: Automatically redirect to the Stacking / Summary engine
        if (isRakesh) {
            // Clear the raw results area FIRST
            document.getElementById('invResultsArea').innerHTML = '';
            if (samples.length > 0) {
                addToStack(samples);
            }
            return;
        }

        var area = document.getElementById('invResultsArea');
    var html = '<div class="results" style="animation:fadeIn 0.6s ease; border-top:none; margin-top:0;">';
    
    // Stats Grid
    html += '<div class="sg">';
    html += '<div class="sc"><div class="sv" style="font-size:16px;">' + data.source.toUpperCase() + '</div><div class="sl">Source</div></div>';
    html += '<div class="sc"><div class="sv" style="font-size:16px;">' + data.user + '</div><div class="sl">Badge ID</div></div>';
    html += '<div class="sc"><div class="sv" style="color:#16a34a">' + Number(data.matched_records).toLocaleString() + '</div><div class="sl">Records Located</div></div>';
    html += '</div>';

    // Results with Live Filter
    if (data.sample && data.sample.length > 0) {
        html += '<div class="info-panel" style="background: white; border: 1px solid #e2e8f0;">';
        html += '<div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:12px;">';
        html += '<div class="info-title" style="margin:0;">Intelligence Preview (Top 100)</div>';
        
        // Filter Input
        html += '<div style="position:relative; width: 250px;">';
        html += '<input type="text" id="invTableFilter" onkeyup="filterInvTable()" placeholder="Filter results..." ';
        html += 'style="width:100%; border:1px solid #cbd5e1; border-radius:6px; padding:6px 10px 6px 30px; font-size:12px; outline:none;">';
        html += '<span style="position:absolute; left:10px; top:8px; color:#94a3b8; font-size:14px;">\ud83d\udd0d</span>';
        html += '</div>';
        html += '</div>';

        html += '<table id="invTable" style="width:100%; border-collapse:collapse; font-size:11px;">';
        html += '<tr style="color:#64748b; font-weight:700;"><td style="padding:8px 5px;">USERID</td><td style="padding:8px 5px;">NAME</td><td style="padding:8px 5px;">DATE</td><td style="padding:8px 5px;">TIME</td><td style="padding:8px 5px;">DEVICE</td><td style="padding:8px 5px;">SOURCE</td></tr>';
        
        data.sample.slice(0, 100).forEach(function(r) {
            var fullDt = (r.DateTime || r['Date/Time'] || '');
            var dParts = fullDt.split(' ');
            var dateOnly = dParts[0] || '';
            var timeOnly = dParts[1] || '';

            html += '<tr style="border-top:1px solid #f1f5f9;">';
            html += '<td style="padding:8px 5px; color:#64748b;">' + r.USERID + '</td>';
            html += '<td style="padding:8px 5px; font-weight:600; color:#1e293b;">' + r.Name + '</td>';
            html += '<td style="padding:8px 5px; color:#1e293b;">' + dateOnly + '</td>';
            html += '<td style="padding:8px 5px; color:#92400e; font-weight:600;">' + timeOnly + '</td>';
            html += '<td style="padding:8px 5px; color:#059669;">' + r.DeviceName + '</td>';
            html += '<td style="padding:8px 5px; color:#2563eb;">' + (r.Source || '') + '</td>';
            html += '</tr>';
        });
        
        html += '</table></div>';
        
        <?php if ($ROLE !== 'rakesh'): ?>
        if (data.file) {
            html += '<div style="text-align:center; padding-top:10px;">';
            html += '<a class="btn btn-blue" style="display:inline-block; width:auto; text-decoration:none; padding:12px 40px;" href="' + data.file + '">\u2b07 Download Complete Audit Log (.csv)</a>';
            html += '</div>';
        }
        <?php endif; ?>
    } else {
        html += '<div style="text-align:center; padding:50px; color:#94a3b8; background:white; border-radius:8px; border:1px dashed #cbd5e1;">\u26a0 No records found in the current time horizon.</div>';
    }

    html += '</div>';
    area.innerHTML = html;
}

function filterInvTable() {
    var input = document.getElementById("invTableFilter");
    var filter = input.value.toUpperCase();
    var table = document.getElementById("invTable");
    if (!table) return;
    var tr = table.getElementsByTagName("tr");

    for (var i = 1; i < tr.length; i++) {
        var found = false;
        var td = tr[i].getElementsByTagName("td");
        for (var j = 0; j < td.length; j++) {
            if (td[j].textContent.toUpperCase().indexOf(filter) > -1) {
                found = true;
                break;
            }
        }
        tr[i].style.display = found ? "" : "none";
    }
}

document.getElementById('payForm').addEventListener('submit', function() {
    var src = document.querySelector('[name=pay_source]').value;
    showLoader('payLoader', 'payLoaderText', 'payLoaderDetail', 'Generating Payroll Export...', 'Querying ' + (src === 'server20' ? 'Server 20 Oracle' : 'Server 23 SQL Server'));
    document.getElementById('payBtn').disabled = true;
    document.getElementById('payBtn').textContent = 'Generating...';
});

// Correct the duplicate toggle function by keeping the one with correct labels
function toggleDeviceField() {
    var src = document.getElementById('invSourceSelect').value;
    var devRow = document.getElementById('deviceRow');
    var devLabel = document.getElementById('deviceOptional');
    var devSelect = document.getElementById('invDeviceSelect');
    
    if (src === 'devices' || src === 'devices+server20') {
        if (devRow) devRow.style.display = 'flex';
        if (devLabel) devLabel.textContent = '(required for device sources)';
        devSelect.setAttribute('required', 'required');
    } else {
        if (devRow) devRow.style.display = 'none';
        if (devLabel) devLabel.textContent = '(optional \u2014 filter by device)';
        devSelect.removeAttribute('required');
    }
}
toggleDeviceField();

// ==================== RECOVERY ====================
function startRecovery() {
    var source = document.getElementById('recoverSource').value;
    var btn = document.getElementById('recoverBtn');
    var div = document.getElementById('recoverResults');
    var labels = {'server20':'Server 20 Oracle','devices':'Devices','server23':'Server 23 SQL Server'};
    
    btn.disabled = true;
    btn.textContent = 'Searching...';
    
    // For devices: use SSE streaming for live progress
    if (source === 'devices') {
        div.innerHTML = '<div id="recoveryProgress"></div><div id="recoveryDeviceGrid" style="display:grid;grid-template-columns:repeat(auto-fill,minmax(220px,1fr));gap:8px;margin-top:12px;"></div><div id="recoveryFinal"></div>';
        
        var progDiv = document.getElementById('recoveryProgress');
        var gridDiv = document.getElementById('recoveryDeviceGrid');
        var finalDiv = document.getElementById('recoveryFinal');
        
        progDiv.innerHTML = '<div style="text-align:center;padding:12px;"><span class="device-spinner"></span> Initializing device search...</div>';
        
        var evtSource = new EventSource('recover_missing_stream.php?source=devices');
        
        evtSource.addEventListener('init', function(e) {
            var d = JSON.parse(e.data);
            progDiv.innerHTML = '<div style="background:#eff6ff;border:1px solid #93c5fd;border-radius:8px;padding:12px;text-align:center;color:#1e40af;font-size:13px;"><span class="device-spinner"></span> Searching <strong>' + d.totalMissing + ' missing records</strong> across devices...</div>';
        });
        
        evtSource.addEventListener('status', function(e) {
            var d = JSON.parse(e.data);
            progDiv.innerHTML = '<div style="background:#eff6ff;border:1px solid #93c5fd;border-radius:8px;padding:12px;text-align:center;color:#1e40af;font-size:13px;"><span class="device-spinner"></span> ' + d.message + '</div>';
        });
        
        evtSource.addEventListener('devices', function(e) {
            var d = JSON.parse(e.data);
            progDiv.innerHTML = '<div style="background:#eff6ff;border:1px solid #93c5fd;border-radius:8px;padding:12px;text-align:center;color:#1e40af;font-size:13px;"><span class="device-spinner"></span> Searching <strong>' + d.totalDevices + ' devices</strong>... <span id="recoveryCounter" style="font-weight:700;">0/' + d.totalDevices + '</span></div>';
            // Pre-render device cards in pending state
            var html = '';
            for (var i = 0; i < d.deviceList.length; i++) {
                var dev = d.deviceList[i];
                html += '<div class="device-card pinging" id="recDev_' + dev.name.replace(/[^a-zA-Z0-9]/g, '_') + '" style="padding:10px;text-align:center;font-size:11px;">';
                html += '<div style="font-weight:600;font-size:12px;">\ud83d\udce1 ' + dev.name + '</div>';
                html += '<div style="color:#64748b;">' + dev.records + ' records</div>';
                html += '<div class="device-status pinging" style="margin-top:4px;">\u23f3 Waiting...</div>';
                html += '</div>';
            }
            gridDiv.innerHTML = html;
        });
        
        evtSource.addEventListener('device_start', function(e) {
            var d = JSON.parse(e.data);
            var cardId = 'recDev_' + d.device.replace(/[^a-zA-Z0-9]/g, '_');
            var card = document.getElementById(cardId);
            if (card) {
                card.className = 'device-card pinging';
                card.innerHTML = '<div style="font-weight:600;font-size:12px;">\ud83d\udce1 ' + d.device + '</div>'
                    + '<div style="color:#64748b;">' + d.recordsToSearch + ' records | ' + d.uniqueUsers + ' users</div>'
                    + '<div class="device-status pinging" style="margin-top:4px;"><span class="device-spinner" style="width:12px;height:12px;border-width:1.5px;margin-right:4px;"></span> Connecting...</div>';
            }
            var counter = document.getElementById('recoveryCounter');
            if (counter) counter.textContent = d.index + '/' + d.total;
        });
        
        evtSource.addEventListener('device_done', function(e) {
            var d = JSON.parse(e.data);
            var cardId = 'recDev_' + d.device.replace(/[^a-zA-Z0-9]/g, '_');
            var card = document.getElementById(cardId);
            if (card) {
                var isOk = d.found > 0;
                var hasErr = d.error !== null;
                var cls = hasErr ? 'offline' : (isOk ? 'online' : 'offline');
                card.className = 'device-card ' + cls;
                
                var html = '<div style="font-weight:600;font-size:12px;">\ud83d\udce1 ' + d.device + '</div>';
                if (hasErr) {
                    html += '<div style="color:#dc2626;font-size:10px;margin-top:2px;">\u2717 ' + d.error + '</div>';
                } else {
                    html += '<div style="color:#64748b;font-size:10px;">' + Number(d.totalRecordsOnDevice).toLocaleString() + ' records on device</div>';
                }
                html += '<div style="margin-top:6px;display:flex;justify-content:center;gap:12px;">';
                html += '<div style="text-align:center;"><div style="font-size:16px;font-weight:700;color:#16a34a;">' + d.found + '</div><div style="font-size:9px;color:#64748b;">Found</div></div>';
                html += '<div style="text-align:center;"><div style="font-size:16px;font-weight:700;color:#dc2626;">' + d.notFound + '</div><div style="font-size:9px;color:#64748b;">Missing</div></div>';
                html += '</div>';
                card.innerHTML = html;
            }
            
            // Update running totals in progress bar
            progDiv.innerHTML = '<div style="background:#eff6ff;border:1px solid #93c5fd;border-radius:8px;padding:12px;color:#1e40af;font-size:13px;">'
                + '<div style="display:flex;justify-content:space-between;align-items:center;">'
                + '<span><span class="device-spinner"></span> Searching devices... <strong>' + d.index + '/' + d.total + '</strong></span>'
                + '<span style="font-size:12px;">\u2713 Found: <strong style="color:#16a34a;">' + d.runningTotalFound + '</strong> | \u2717 Missing: <strong style="color:#dc2626;">' + d.runningTotalNotFound + '</strong></span>'
                + '</div></div>';
        });
        
        evtSource.addEventListener('done', function(e) {
            var data = JSON.parse(e.data);
            evtSource.close();
            btn.disabled = false;
            btn.textContent = '\ud83d\udd0d Search';
            // Update progress bar to done
            progDiv.innerHTML = '<div style="background:#f0fdf4;border:1px solid #86efac;border-radius:8px;padding:12px;color:#166534;font-size:13px;text-align:center;">'
                + '\u2713 Search complete! Found <strong>' + data.found + '</strong> of <strong>' + data.totalMissing + '</strong> missing records.</div>';
            // Render final results below grid
            renderRecoveryResults(data);
        });
        
        evtSource.addEventListener('error_event', function(e) {
            var d = JSON.parse(e.data);
            evtSource.close();
            btn.disabled = false;
            btn.textContent = '\ud83d\udd0d Search';
            div.innerHTML = '<div class="err">' + d.error + '</div>';
        });
        
        evtSource.onerror = function() {
            evtSource.close();
            btn.disabled = false;
            btn.textContent = '\ud83d\udd0d Search';
        };
        return;
    }
    
    // For non-device sources: use AJAX as before
    div.innerHTML = '<div style="text-align:center;padding:20px;"><span class="device-spinner"></span> Searching ' + labels[source] + ' for missing records... This may take several minutes.</div>';
    
    var xhr = new XMLHttpRequest();
    xhr.open('GET', 'recover_missing_ajax.php?action=search&source=' + source, true);
    xhr.onload = function() {
        btn.disabled = false;
        btn.textContent = '\ud83d\udd0d Search';
        if (xhr.status === 200) {
            try {
                var data = JSON.parse(xhr.responseText);
                renderRecoveryResults(data);
            } catch(e) {
                div.innerHTML = '<div class="err">Error parsing response: ' + e.message + '</div>';
            }
        } else {
            div.innerHTML = '<div class="err">Server error: ' + xhr.status + '</div>';
        }
    };
    xhr.onerror = function() {
        btn.disabled = false;
        btn.textContent = '\ud83d\udd0d Search';
        div.innerHTML = '<div class="err">Network error. Check connection.</div>';
    };
    xhr.send();
}

function renderRecoveryResults(data) {
    var div = document.getElementById('recoverResults');
    if (data.error) {
        div.innerHTML = '<div class="err">' + data.error + '</div>';
        return;
    }
    
    var labels = {'server20':'Server 20 Oracle','devices':'Devices','server23':'Server 23 SQL Server'};
    var html = '';
    
    // Summary stats
    html += '<div class="sg" style="grid-template-columns:repeat(3,1fr);">';
    html += '<div class="sc"><div class="sv" style="color:#d97706;">' + data.totalMissing + '</div><div class="sl">Total Missing</div></div>';
    html += '<div class="sc"><div class="sv" style="color:#16a34a;">' + data.found + '</div><div class="sl">Found in ' + labels[data.source] + '</div></div>';
    html += '<div class="sc"><div class="sv" style="color:#dc2626;">' + data.notFound + '</div><div class="sl">Still Missing</div></div>';
    html += '</div>';
    
    // Per-device breakdown
    if (data.deviceSummary && data.deviceSummary.length > 0) {
        html += '<div class="info-panel"><div class="info-title" style="color:#2563eb;">Per-Device Breakdown (' + data.deviceSummary.length + ' devices)</div>';
        html += '<table style="width:100%;border-collapse:collapse;font-size:11px;">';
        html += '<tr style="color:#64748b;background:#f8fafc;"><td style="padding:5px 8px;font-weight:600;">Device</td><td style="padding:5px 8px;font-weight:600;text-align:center;">Found</td><td style="padding:5px 8px;font-weight:600;text-align:center;">Not Found</td><td style="padding:5px 8px;font-weight:600;text-align:center;">Total</td></tr>';
        for (var i = 0; i < data.deviceSummary.length; i++) {
            var ds = data.deviceSummary[i];
            var total = ds.found + ds.notFound;
            var rowBg = ds.found > 0 ? '#f0fdf4' : '#fef2f2';
            html += '<tr style="border-top:1px solid #e2e8f0;background:' + rowBg + ';">';
            html += '<td style="padding:4px 8px;color:#1e293b;font-weight:500;">\ud83d\udce1 ' + ds.device + '</td>';
            html += '<td style="padding:4px 8px;text-align:center;color:#16a34a;font-weight:600;">' + ds.found + '</td>';
            html += '<td style="padding:4px 8px;text-align:center;color:#dc2626;">' + ds.notFound + '</td>';
            html += '<td style="padding:4px 8px;text-align:center;color:#64748b;">' + total + '</td>';
            html += '</tr>';
        }
        html += '</table></div>';
    }
    
    // Interpretation message
    if (data.source === 'server20') {
        if (data.found > 0) {
            html += '<div style="background:#f0fdf4;border:1px solid #86efac;border-radius:8px;padding:12px;margin-bottom:12px;color:#166534;font-size:13px;">';
            html += '<strong>\u2713 ' + data.found + ' records</strong> exist in Server 20. They may have been counted differently during comparison (duplicates, time rounding, etc).';
            html += '</div>';
        }
        if (data.notFound > 0) {
            html += '<div style="background:#fef2f2;border:1px solid #fca5a5;border-radius:8px;padding:12px;margin-bottom:12px;color:#991b1b;font-size:13px;">';
            html += '<strong>\u2717 ' + data.notFound + ' records</strong> are truly missing from Server 20. Try searching Devices or Server 23 next.';
            html += '</div>';
        }
    } else if (data.source === 'server23' || data.source === 'devices') {
        if (data.found > 0) {
            html += '<div style="background:#f0fdf4;border:1px solid #86efac;border-radius:8px;padding:12px;margin-bottom:12px;color:#166534;font-size:13px;">';
            html += '<strong>\u2713 ' + data.found + ' records</strong> found in ' + labels[data.source] + '! These can be synced to Server 20.';
            html += '</div>';
        }
        if (data.notFound > 0) {
            html += '<div style="background:#fef2f2;border:1px solid #fca5a5;border-radius:8px;padding:12px;margin-bottom:12px;color:#991b1b;font-size:13px;">';
            html += '<strong>\u2717 ' + data.notFound + ' records</strong> not found in ' + labels[data.source] + ' either.';
            html += '</div>';
        }
    }
    
    // Sample found records
    if (data.sampleFound && data.sampleFound.length > 0) {
        html += '<div class="info-panel"><div class="info-title" style="color:#16a34a;">Found Records (Sample)</div>';
        html += '<table style="width:100%;border-collapse:collapse;font-size:11px;">';
        html += '<tr style="color:#64748b;"><td style="padding:3px 5px;">Name</td><td style="padding:3px 5px;">Date/Time</td><td style="padding:3px 5px;">Device</td></tr>';
        for (var i = 0; i < data.sampleFound.length; i++) {
            var r = data.sampleFound[i];
            html += '<tr style="border-top:1px solid #e2e8f0;">';
            html += '<td style="padding:3px 5px;color:#1e293b;">' + r.name + '</td>';
            html += '<td style="padding:3px 5px;color:#92400e;">' + r.date + '</td>';
            html += '<td style="padding:3px 5px;color:#047857;">' + r.deviceName + '</td>';
            html += '</tr>';
        }
        html += '</table></div>';
    }
    
    // Sync button if applicable — now goes to preview first
    if (data.canSync) {
        html += '<div style="text-align:center;margin-top:12px;">';
        html += '<button class="btn btn-emerald" style="width:auto;padding:12px 30px;display:inline-block;" id="syncBtn" onclick="previewSync()">';
        html += '\u2b06\ufe0f Preview ' + data.found + ' Records Before Sync</button>';
        html += '</div>';
    }
    
    div.innerHTML = html;
}

function previewSync() {
    var btn = document.getElementById('syncBtn');
    var div = document.getElementById('recoverResults');
    
    btn.disabled = true;
    btn.textContent = 'Loading preview...';
    
    var xhr = new XMLHttpRequest();
    xhr.open('GET', 'recover_missing_ajax.php?action=preview', true);
    xhr.onload = function() {
        btn.disabled = false;
        if (xhr.status === 200) {
            try {
                var data = JSON.parse(xhr.responseText);
                if (data.error) {
                    div.innerHTML += '<div class="err" style="margin-top:12px;">' + data.error + '</div>';
                    return;
                }
                renderSyncPreview(data);
            } catch(e) {
                div.innerHTML += '<div class="err" style="margin-top:12px;">Error: ' + e.message + '</div>';
            }
        }
    };
    xhr.send();
}

function renderSyncPreview(data) {
    var div = document.getElementById('recoverResults');
    var html = div.innerHTML;
    
    // Remove old sync button
    var oldBtn = document.getElementById('syncBtn');
    if (oldBtn) oldBtn.parentElement.remove();
    
    // Warning banner
    html += '<div style="background:#fef3c7;border:1px solid #f59e0b;border-radius:8px;padding:12px;margin-top:16px;color:#92400e;font-size:13px;">';
    html += '<strong>\u26a0\ufe0f Review before inserting!</strong> The following <strong>' + data.totalRecords + ' records</strong> will be inserted into Oracle Server 20 <code>ATTENDANCE_DATA</code> table.<br>';
    html += '<span style="font-size:11px;color:#78716c;">Source: ' + data.source + ' | Duplicates are prevented by CHECKSUM.</span>';
    html += '</div>';
    
    // Preview table
    html += '<div class="info-panel" style="margin-top:12px;max-height:400px;overflow-y:auto;">';
    html += '<div class="info-title" style="color:#d97706;">Data to Insert (' + data.totalRecords + ' rows)</div>';
    html += '<table style="width:100%;border-collapse:collapse;font-size:10px;font-family:monospace;">';
    html += '<tr style="color:#64748b;position:sticky;top:0;background:#f8fafc;">';
    html += '<td style="padding:4px 5px;font-weight:700;">#</td>';
    html += '<td style="padding:4px 5px;font-weight:700;">BADGENUMBER</td>';
    html += '<td style="padding:4px 5px;font-weight:700;">NAME</td>';
    html += '<td style="padding:4px 5px;font-weight:700;">CHECKTIME</td>';
    html += '<td style="padding:4px 5px;font-weight:700;">MACHINE_NO</td>';
    html += '<td style="padding:4px 5px;font-weight:700;">MACHINEALIAS</td>';
    html += '<td style="padding:4px 5px;font-weight:700;">CHECKSUM</td>';
    html += '</tr>';
    
    for (var i = 0; i < data.records.length; i++) {
        var r = data.records[i];
        html += '<tr style="border-top:1px solid #e2e8f0;">';
        html += '<td style="padding:3px 5px;color:#94a3b8;">' + (i+1) + '</td>';
        html += '<td style="padding:3px 5px;color:#2563eb;">' + r.badge + '</td>';
        html += '<td style="padding:3px 5px;color:#1e293b;">' + r.name + '</td>';
        html += '<td style="padding:3px 5px;color:#92400e;">' + r.checkTime + '</td>';
        html += '<td style="padding:3px 5px;color:#64748b;">' + r.machineNo + '</td>';
        html += '<td style="padding:3px 5px;color:#047857;">' + r.machineAlias + '</td>';
        html += '<td style="padding:3px 5px;color:#94a3b8;font-size:9px;">' + r.checksum + '</td>';
        html += '</tr>';
    }
    html += '</table></div>';
    
    // Confirm / Cancel buttons
    html += '<div style="text-align:center;margin-top:12px;display:flex;gap:12px;justify-content:center;">';
    html += '<button class="btn" style="width:auto;padding:12px 30px;background:#94a3b8;display:inline-block;" onclick="document.getElementById(\'recoverResults\').innerHTML=\'\';">\u274c Cancel</button>';
    html += '<button class="btn btn-emerald" style="width:auto;padding:12px 30px;display:inline-block;" id="confirmSyncBtn" onclick="confirmSync()">';
    html += '\u2705 Confirm \u2014 Insert ' + data.totalRecords + ' Records into Server 20</button>';
    html += '</div>';
    
    div.innerHTML = html;
}

function confirmSync() {
    var btn = document.getElementById('confirmSyncBtn');
    var div = document.getElementById('recoverResults');
    
    btn.disabled = true;
    btn.textContent = 'Syncing to Server 20...';
    
    var xhr = new XMLHttpRequest();
    xhr.open('GET', 'recover_missing_ajax.php?action=sync', true);
    xhr.onload = function() {
        if (xhr.status === 200) {
            try {
                var data = parseSafeJSON(xhr.responseText);
                if (data.error) {
                    btn.disabled = false;
                    btn.textContent = '\u2705 Retry Sync';
                    var errDiv = document.createElement('div');
                    errDiv.className = 'err';
                    errDiv.style.marginTop = '12px';
                    errDiv.textContent = data.error;
                    div.appendChild(errDiv);
                } else {
                    // Hide both buttons
                    btn.style.display = 'none';
                    var cancelBtns = div.querySelectorAll('button');
                    cancelBtns.forEach(function(b) { b.style.display = 'none'; });
                    
                    // Show success message
                    var msg = document.createElement('div');
                    msg.style.cssText = 'background:#f0fdf4;border:1px solid #86efac;border-radius:8px;padding:16px;margin-top:12px;text-align:center;color:#166534;font-size:14px;';
                    var txt = '<strong>\u2705 Successfully synced ' + data.synced + ' records to Server 20!</strong>';
                    if (data.errors > 0) txt += '<br><span style="color:#d97706;">(' + data.errors + ' errors)</span>';
                    msg.innerHTML = txt;
                    div.appendChild(msg);
                }
            } catch(e) {
                btn.disabled = false;
                btn.textContent = '\u2705 Retry Sync';
                var errDiv = document.createElement('div');
                errDiv.className = 'err';
                errDiv.style.marginTop = '12px';
                errDiv.innerHTML = e.message;
                div.appendChild(errDiv);
            }
        }
    };
    xhr.onerror = function() {
        btn.disabled = false;
        btn.textContent = '\u2705 Retry Sync';
    };
    xhr.send();
}

// ==================== DEVICE MONITORING ====================
var devicesLoaded = false;
var devRefreshInterval = null;
var devCountdownTimer = null;
var devNextRefresh = 0;
var currentEventSource = null;
var currentFilter = 'all';

function makeDeviceNode(name, ip, status, offlineMsg, lastSeen) {
    var cls = status || 'pinging';
    var statusLabel = (cls === 'online') ? 'Online' : (cls === 'offline' ? 'Offline' : 'Pulse Check');
    
    var svg = '<div class="node-icon"><svg viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">'
            + '<path d="M4,6H20V16H4M20,18A2,2 0 0,0 22,16V6C22,4.89 21.1,4 20,4H4C2.89,4 2,4.89 2,6V16A2,2 0 0,0 4,18H0V20H24V18H20Z"/>'
            + '</svg></div>';
    
    var html = svg
             + '<div class="device-name" title="' + name + '">' + name + '</div>'
             + '<div class="device-ip">' + ip + '</div>'
             + '<div class="status-badge ' + cls + '">' + statusLabel + '</div>';
    
    if (cls === 'offline') {
        var durationText = (offlineMsg && offlineMsg !== 'Never seen') ? 'Last seen: ' + offlineMsg : (offlineMsg || 'Unknown state');
        html += '<div class="ping-time offline">' + durationText + '</div>';
    } else if (cls === 'online') {
        html += '<div class="ping-time online"><div class="ping-dot"></div> Ping &bull; < 1ms</div>';
    } else {
        html += '<div class="ping-time pinging">Checking...</div>';
    }
    return html;
}

function stopPinging() {
    if (currentEventSource) {
        currentEventSource.close();
        currentEventSource = null;
    }
    document.getElementById('devStatus').innerHTML = '<span style="color:#64748b;">Monitoring Paused</span>';
    document.getElementById('btnStop').style.display = 'none';
    document.getElementById('btnRefresh').style.display = 'inline-block';
    
    document.querySelectorAll('.device-card.pinging').forEach(function(c) {
        c.classList.remove('pinging');
        c.classList.add('offline');
        c.querySelector('.status-badge').className = 'status-badge offline';
        c.querySelector('.status-badge').innerHTML = 'Stopped';
        c.querySelector('.ping-time').className = 'ping-time offline';
        c.querySelector('.ping-time').innerHTML = 'Stopped';
    });
}

function filterDevices(type) {
    currentFilter = type;
    document.querySelectorAll('.filter-pill').forEach(function(b) { b.classList.remove('active'); });
    document.getElementById('filter-' + type).classList.add('active');
    
    document.querySelectorAll('.device-card').forEach(function(c) {
        if (type === 'all') {
            c.style.display = 'flex';
        } else {
            c.style.display = c.classList.contains(type) ? 'flex' : 'none';
        }
    });
}

function refreshDevices() {
    devicesLoaded = true;
    if (currentEventSource) currentEventSource.close();
    
    document.getElementById('btnRefresh').style.display = 'none';
    document.getElementById('btnStop').style.display = 'inline-block';
    document.getElementById('devStatus').innerHTML = '<span class="device-spinner"></span> Initializing...';
    
    document.getElementById('devGrid').innerHTML = '';

    var listXhr = new XMLHttpRequest();
    listXhr.open('GET', 'device_list_backend.php', true);
    listXhr.onload = function() {
        if (listXhr.status === 200) {
            try {
                var listData = JSON.parse(listXhr.responseText);
                document.getElementById('devTotal').textContent = listData.total;
                renderPingingCards(listData.devices);
                startPingStream();
                return;
            } catch(e) {}
        }
        startPingStream();
    };
    listXhr.send();

    devNextRefresh = 1800; 
    if (devCountdownTimer) clearInterval(devCountdownTimer);
    devCountdownTimer = setInterval(function() {
        devNextRefresh--;
        if (devNextRefresh <= 0) {
            refreshDevices();
        } else {
            var m = Math.floor(devNextRefresh / 60);
            var s = devNextRefresh % 60;
            document.getElementById('devCountdown').textContent = 'Auto-sync in ' + m + ':' + (s < 10 ? '0' : '') + s;
        }
    }, 1000);
}

function renderPingingCards(devices) {
    var html = '';
    for (var i = 0; i < devices.length; i++) {
        var d = devices[i];
        var isHidden = (currentFilter !== 'all');
        html += '<div class="device-card pinging" id="dev-card-' + d.id + '" style="' + (isHidden ? 'display:none' : '') + '">';
        html += makeDeviceNode(d.name, d.ip, 'pinging');
        html += '</div>';
    }
    document.getElementById('devGrid').innerHTML = html;
}

function startPingStream() {
    currentEventSource = new EventSource('device_ping_stream.php');
    
    currentEventSource.addEventListener('device', function(e) {
        var d = JSON.parse(e.data);
        var card = document.getElementById('dev-card-' + d.id);
        if (!card) return;
        
        var cls = d.online ? 'online' : 'offline';
        card.className = 'device-card ' + cls;
        
        if (currentFilter !== 'all' && currentFilter !== cls) {
            card.style.display = 'none';
        } else {
            card.style.display = 'flex';
        }

        card.innerHTML = makeDeviceNode(d.name, d.ip, cls, d.offlineDuration, d.lastSuccess);
        
        document.getElementById('devOnline').textContent = d.onlineCount;
        document.getElementById('devOffline').textContent = d.offlineCount;
        document.getElementById('devStatus').innerHTML = '<span class="device-spinner" style="width:12px;height:12px;"></span> Scanning... ' + d.progress;
    });
    
    currentEventSource.addEventListener('done', function(e) {
        var d = JSON.parse(e.data);
        document.getElementById('devLastCheck').textContent = d.timestamp.split(' ')[1];
        document.getElementById('devStatus').innerHTML = '<span style="color:#10b981;">\u2713</span> Scan Complete (' + d.timestamp + ')';
        document.getElementById('btnStop').style.display = 'none';
        document.getElementById('btnRefresh').style.display = 'inline-block';
        currentEventSource.close();
    });
    
    currentEventSource.onerror = function() {
        if (currentEventSource) {
            currentEventSource.close();
            document.getElementById('devStatus').innerHTML = '<span style="color:#ef4444;">\u26a0</span> Connection Lost';
            document.getElementById('btnStop').style.display = 'none';
            document.getElementById('btnRefresh').style.display = 'inline-block';
        }
    };
}

// Auto-load if devices tab is active on page load
<?php if ($activeTab === 'devices'): ?>
refreshDevices();
<?php endif; ?>
</script>

<!-- Log Viewer Overlay -->
<div id="logOverlay" style="display:none; position:fixed; top:0; left:0; width:100%; height:100%; background:rgba(0,0,0,0.7); z-index:9999; backdrop-filter:blur(3px);">
    <div style="position:absolute; top:10%; left:10%; width:80%; height:80%; background:#0f172a; color:#38bdf8; border-radius:12px; box-shadow:0 25px 50px -12px rgba(0,0,0,0.5); display:flex; flex-direction:column; border:1px solid #334155;">
        <div style="padding:15px 20px; border-bottom:1px solid #334155; display:flex; justify-content:space-between; align-items:center;">
            <div style="font-weight:700; display:flex; align-items:center; gap:8px;">
                <span class="pulse-red" style="width:10px; height:10px; background:#ef4444; border-radius:50%;"></span>
                LIVE BACKEND DEBUG LOG
            </div>
            <button onclick="toggleLogs()" style="background:none; border:none; color:#94a3b8; cursor:pointer; font-size:24px;">&times;</button>
        </div>
        <pre id="logContent" style="flex:1; overflow-y:auto; padding:20px; font-family:monospace; font-size:12px; line-height:1.5; color:#e2e8f0; margin:0;"></pre>
        <div style="padding:15px 20px; background:#1e293b; border-top:1px solid #334155; display:flex; justify-content:space-between; align-items:center;">
            <div style="font-size:11px; color:#64748b;" id="logPathInfo">automation/logs/backend.log</div>
            <button onclick="refreshLogs()" class="btn btn-blue" style="width:auto; padding:6px 15px; font-size:12px;">Refresh Log</button>
        </div>
    </div>
</div>

<button onclick="toggleLogs()" style="position:fixed; bottom:20px; right:20px; z-index:9998; background:#0f172a; color:white; border:none; border-radius:50px; padding:10px 20px; font-size:12px; cursor:pointer; box-shadow:0 10px 15px -3px rgba(0,0,0,0.3); display:flex; align-items:center; gap:8px; border:1px solid #334155; animation: pulse-blue 2s infinite;">
    📜 View Backend Logs
</button>

<style>
@keyframes pulse-blue {
    0% { box-shadow: 0 0 0 0 rgba(56, 189, 248, 0.5); }
    70% { box-shadow: 0 0 0 15px rgba(56, 189, 248, 0); }
    100% { box-shadow: 0 0 0 0 rgba(56, 189, 248, 0); }
}
</style>

<script>
function toggleLogs() {
    var overlay = document.getElementById('logOverlay');
    if (overlay.style.display === 'none') {
        overlay.style.display = 'block';
        refreshLogs();
    } else {
        overlay.style.display = 'none';
    }
}

function refreshLogs() {
    var content = document.getElementById('logContent');
    content.textContent = 'Loading logs...';
    fetch('view_logs.php')
        .then(response => response.json())
        .then(data => {
            content.textContent = data.log || 'No log data found.';
            if (data.path) document.getElementById('logPathInfo').textContent = data.path;
            content.scrollTop = 0;
        })
        .catch(err => {
            content.textContent = 'Failed to load logs: ' + err.message;
        });
}
</script>

<!-- ==================== RAKESH STACKING LOGIC ==================== -->
<script>
var stackedRecords = [];

function addToStack(newRecords) {
    let dailyMap = {};
    
    newRecords.forEach(function(r) {
        let fullDt = (r.DateTime || r['Date/Time'] || '');
        let parts = fullDt.split(' ');
        let date = parts[0] || '';
        let time = parts[1] || '';
        if (!date || !time) return;

        let key = r.USERID + "_" + date;
        
        if (!dailyMap[key]) {
            dailyMap[key] = {
                userid: r.Name || r.USERID, // Use H664 as Employee Code
                date: date,
                name: '', // Empty for manual input
                inTime: time,
                inLoc: r.DeviceName,
                outTime: time,
                outLoc: r.DeviceName,
                empLoc: 'HO'
            };
        } else {
            if (time < dailyMap[key].inTime) {
                dailyMap[key].inTime = time;
                dailyMap[key].inLoc = r.DeviceName;
            }
            if (time > dailyMap[key].outTime) {
                dailyMap[key].outTime = time;
                dailyMap[key].outLoc = r.DeviceName;
            }
        }
    });

    Object.values(dailyMap).forEach(function(processed) {
        let exists = stackedRecords.find(s => s.userid === processed.userid && s.date === processed.date);
        if (!exists) {
            stackedRecords.push(processed);
        } else {
            if (processed.inTime < exists.inTime) {
                exists.inTime = processed.inTime;
                exists.inLoc = processed.inLoc;
            }
            if (processed.outTime > exists.outTime) {
                exists.outTime = processed.outTime;
                exists.outLoc = processed.outLoc;
            }
        }
    });
    
    renderStackedTable();
}

function clearStack() {
    if (confirm('Are you sure you want to clear your current investigation list?')) {
        stackedRecords = [];
        renderStackedTable();
        document.getElementById('invResultsArea').innerHTML = '';
    }
}

function renderStackedTable() {
    var area = document.getElementById('invResultsArea');
    var countText = document.getElementById('stackCount');
    var btnDL = document.getElementById('btnDownload');
    var btnClr = document.getElementById('btnClear');
    
    if (!countText) return;
    
    countText.textContent = stackedRecords.length;
    
    if (stackedRecords.length === 0) {
        if (btnDL) btnDL.style.display = 'none';
        if (btnClr) btnClr.style.display = 'none';
        return;
    }
    
    if (btnDL) btnDL.style.display = 'inline-flex';
    if (btnClr) btnClr.style.display = 'inline-flex';
    
    var html = '<div class="info-panel" style="background: var(--bg-card); border: 1px solid var(--border); box-shadow: 0 4px 12px rgba(0,0,0,0.05); border-radius: 12px; margin-top: 24px; overflow: hidden; padding: 0;">';
    html += '<div class="info-title" style="color: var(--text-main); display:flex; justify-content:space-between; align-items:center; background: var(--bg-body); padding: 16px 24px; margin: 0; border-bottom: 1px solid var(--border);">';
    html += '<span style="font-size: 15px; font-weight: 700;">\ud83d\udcca Investigation Summary (In-Out Format)</span>';
    html += '<span style="font-size:12px; color: var(--text-sub); font-weight:500; background: var(--bg-input); padding: 4px 10px; border-radius: 20px;">Grouping raw logs by Employee & Date</span>';
    html += '</div>';
    
    html += '<div style="overflow-x:auto; padding: 0;"><table style="width:100%; border-collapse:collapse; font-size:12px; min-width:900px;">';
    html += '<tr style="color: var(--text-sub); font-weight:600; background: var(--bg-body);">';
    html += '<td style="padding:14px 16px; border-bottom: 2px solid var(--border);">Employee Code</td>';
    html += '<td style="padding:14px 16px; border-bottom: 2px solid var(--border);">Date</td>';
    html += '<td style="padding:14px 16px; border-bottom: 2px solid var(--border); width:220px;">Name</td>';
    html += '<td style="padding:14px 16px; border-bottom: 2px solid var(--border);">Incoming Time</td>';
    html += '<td style="padding:14px 16px; border-bottom: 2px solid var(--border);">Clock Location</td>';
    html += '<td style="padding:14px 16px; border-bottom: 2px solid var(--border);">Outgoing Time</td>';
    html += '<td style="padding:14px 16px; border-bottom: 2px solid var(--border);">Clock Location</td>';
    html += '<td style="padding:14px 16px; border-bottom: 2px solid var(--border);">EMP Location</td>';
    html += '</tr>';
    
    stackedRecords.forEach(function(r, idx) {
        html += '<tr style="border-bottom:1px solid var(--border); transition: background 0.2s;" onmouseover="this.style.background=\'var(--bg-input)\'" onmouseout="this.style.background=\'transparent\'">';
        html += '<td style="padding:14px 16px; color: var(--text-main); font-weight:700;">' + r.userid + '</td>';
        html += '<td style="padding:14px 16px; color: var(--text-sub);">' + r.date + '</td>';
        html += '<td style="padding:14px 16px;"><input type="text" value="' + r.name + '" onchange="updateStackName(' + idx + ', this.value)" placeholder="Enter Name..." style="width:100%; background: var(--bg-body); color: var(--text-main); border:1px solid var(--border); border-radius:6px; padding:8px 12px; font-size:12px; outline: none; transition: border 0.2s;"></td>';
        html += '<td style="padding:14px 16px; color: #10b981; font-weight:700;">' + r.inTime + '</td>';
        html += '<td style="padding:14px 16px; color: var(--text-sub);">' + r.inLoc + '</td>';
        var outColor = (r.inTime === r.outTime) ? 'var(--text-sub)' : '#ef4444';
        html += '<td style="padding:14px 16px; color: ' + outColor + '; font-weight:700;">' + (r.inTime === r.outTime ? '--:--' : r.outTime) + '</td>';
        html += '<td style="padding:14px 16px; color: var(--text-sub);">' + (r.inTime === r.outTime ? 'N/A' : r.outLoc) + '</td>';
        html += '<td style="padding:14px 16px; color: var(--text-main); font-weight:800;">' + r.empLoc + '</td>';
        html += '</tr>';
    });
    
    html += '</table></div></div>';
    area.innerHTML = html;
}

function updateStackName(idx, val) {
    if (stackedRecords[idx]) {
        stackedRecords[idx].name = val;
    }
}

function downloadRakeshCSV() {
    if (stackedRecords.length === 0) return;
    var csv = 'Employee Code,Date,Name,Incoming time,Clock Location,Outgoing time,Clock Location,EMP Location\n';
    stackedRecords.forEach(function(r) {
        var safeName = (r.name || '').replace(/"/g, '""');
        var outTime = (r.inTime === r.outTime ? '' : r.outTime);
        var outLoc = (r.inTime === r.outTime ? '' : r.outLoc);
        csv += '"' + r.userid + '","' + r.date + '","' + safeName + '","' + r.inTime + '","' + r.inLoc + '","' + outTime + '","' + outLoc + '","' + r.empLoc + '"\n';
    });
    var blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
    var link = document.createElement("a");
    var url = URL.createObjectURL(blob);
    link.setAttribute("href", url);
    link.setAttribute("download", "Investigation_Summary_" + new Date().toISOString().slice(0,10) + ".csv");
    link.style.visibility = 'hidden';
    document.body.appendChild(link);
    link.click();
    document.body.removeChild(link);
}

function toggleTheme() {
    const body = document.body;
    const currentTheme = body.getAttribute('data-theme') || 'light';
    const newTheme = currentTheme === 'light' ? 'dark' : 'light';
    body.setAttribute('data-theme', newTheme);
    localStorage.setItem('recon_theme', newTheme);
    
    const btn = document.querySelector('.theme-toggle-btn');
    if (btn) {
        btn.innerHTML = newTheme === 'light' 
            ? '<svg viewBox="0 0 24 24" style="width: 20px; height: 20px; fill: #ffffff;"><path d="M12,18C11.11,18 10.26,17.8 9.5,17.45C11.56,16.5 13,14.42 13,12C13,9.58 11.56,7.5 9.5,6.55C10.26,6.2 11.11,6 12,6A6,6 0 0,1 18,12A6,6 0 0,1 12,18M20,8.69V4H15.31L12,0.69L8.69,4H4V8.69L0.69,12L4,15.31V20H8.69L12,23.31L15.31,20H20V15.31L23.31,12L20,8.69Z"/></svg>' 
            : '<svg viewBox="0 0 24 24" style="width: 20px; height: 20px; fill: #ffffff;"><path d="M3.55,18.54L4.96,19.95L6.76,18.16L5.34,16.74M11,22.45C11.32,22.45 13,22.45 13,22.45V19.5H11M12,5.5A6,6 0 0,0 6,11.5A6,6 0 0,0 12,17.5A6,6 0 0,0 18,11.5C18,8.18 15.31,5.5 12,5.5M20,12.5H23V10.5H20M17.24,18.16L19.04,19.95L20.45,18.54L18.66,16.74M20.45,4.46L19.04,3.05L17.24,4.84L18.66,6.26M13,0.55H11V3.5H13M4.96,3.05L3.55,4.46L5.34,6.26L6.76,4.84M3.5,10.5H0.5V12.5H3.5"/></svg>';
    }
}

(function() {
    const savedTheme = localStorage.getItem('recon_theme');
    if (savedTheme) {
        document.addEventListener('DOMContentLoaded', () => {
            document.body.setAttribute('data-theme', savedTheme);
            const btn = document.querySelector('.theme-toggle-btn');
            if (btn) {
                btn.innerHTML = savedTheme === 'light' 
                    ? '<svg viewBox="0 0 24 24" style="width: 20px; height: 20px; fill: #ffffff;"><path d="M12,18C11.11,18 10.26,17.8 9.5,17.45C11.56,16.5 13,14.42 13,12C13,9.58 11.56,7.5 9.5,6.55C10.26,6.2 11.11,6 12,6A6,6 0 0,1 18,12A6,6 0 0,1 12,18M20,8.69V4H15.31L12,0.69L8.69,4H4V8.69L0.69,12L4,15.31V20H8.69L12,23.31L15.31,20H20V15.31L23.31,12L20,8.69Z"/></svg>' 
                    : '<svg viewBox="0 0 24 24" style="width: 20px; height: 20px; fill: #ffffff;"><path d="M3.55,18.54L4.96,19.95L6.76,18.16L5.34,16.74M11,22.45C11.32,22.45 13,22.45 13,22.45V19.5H11M12,5.5A6,6 0 0,0 6,11.5A6,6 0 0,0 12,17.5A6,6 0 0,0 18,11.5C18,8.18 15.31,5.5 12,5.5M20,12.5H23V10.5H20M17.24,18.16L19.04,19.95L20.45,18.54L18.66,16.74M20.45,4.46L19.04,3.05L17.24,4.84L18.66,6.26M13,0.55H11V3.5H13M4.96,3.05L3.55,4.46L5.34,6.26L6.76,4.84M3.5,10.5H0.5V12.5H3.5"/></svg>';
            }
        });
    }
})();
</script>
</body>
</html>
