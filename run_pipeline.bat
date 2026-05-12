@echo off
REM =====================================================
REM Attendance Data Pipeline - Universal Launcher
REM =====================================================

REM 1. Set Working Directory to the folder where this script lives
cd /d "%~dp0"

REM 2. Determine PHP Path (Try standard XAMPP location, else assume PATH)
if exist "C:\xampp\php\php.exe" (
    set PHP_CMD="C:\xampp\php\php.exe"
) else (
    set PHP_CMD=php
)

REM 3. Run Pipeline
echo [Launcher] Starting Pipeline at %time%... >> pipeline_launcher.log
%PHP_CMD% "run_pipeline.php" >> pipeline_launcher.log 2>&1

REM 4. Check Exit Code
if %ERRORLEVEL% NEQ 0 (
    echo [Launcher] Pipeline Failed with Code %ERRORLEVEL% >> pipeline_launcher.log
) else (
    echo [Launcher] Pipeline Completed Successfully >> pipeline_launcher.log
)
exit /b %ERRORLEVEL%
