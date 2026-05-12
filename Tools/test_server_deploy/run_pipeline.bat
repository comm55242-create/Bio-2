@echo off
REM =====================================================
REM Attendance Data Pipeline - TEST SERVER
REM =====================================================
REM 
REM Test Server: 192.168.0.20
REM Schedule: Every 10 minutes via Windows Task Scheduler
REM
REM Installation:
REM 1. Open Task Scheduler (taskschd.msc)
REM 2. Create Task -> Name: "Attendance Pipeline"
REM 3. Triggers: Daily, repeat every 10 minutes
REM 4. Actions: Start program
REM    Program: C:\xampp\htdocs\Automation\run_pipeline.bat
REM    Start in: C:\xampp\htdocs\Automation
REM =====================================================

REM Set PHP path (XAMPP)
set PHP_PATH=C:\xampp\php\php.exe

REM Set working directory
cd /d C:\xampp\htdocs\Automation

REM Run the pipeline
"%PHP_PATH%" -f "run_pipeline.php"

REM Exit with the PHP script's exit code
exit /b %ERRORLEVEL%
