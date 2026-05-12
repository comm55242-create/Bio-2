@echo off
title Attendance Recon Pro - Web Server (Port 9090)
echo ===================================================
echo Starting Attendance Recon Pro on Port 9090...
echo ===================================================
echo.
echo You can access the app from other computers at:
echo http://192.168.0.20:9090/cross_validate_app.php
echo.
echo (Press CTRL+C to stop the server)
echo.

cd /d C:\xampp\htdocs\Automation
C:\xampp\php\php.exe -S 0.0.0.0:9090 -d post_max_size=200M -d upload_max_filesize=200M -d max_execution_time=0
