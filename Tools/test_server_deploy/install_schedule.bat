@echo off
echo Installing Attendance Pipeline Schedule...
cd /d "%~dp0"

:: Delete existing task if it exists (to ensure clean update)
schtasks /delete /tn "AttendanceAutomation" /f >nul 2>&1

:: Create task from XML
schtasks /create /tn "AttendanceAutomation" /xml "attendance_schedule.xml" /f

if %errorlevel% equ 0 (
    echo.
    echo [SUCCESS] Task "AttendanceAutomation" installed successfully!
    echo It will run at: 7:00, 9:30, 11:30, 13:30, 15:30, 17:30, 19:30, 23:30.
) else (
    echo.
    echo [ERROR] Failed to create task. Please run as Administrator.
)

pause
