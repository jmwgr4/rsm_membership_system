@echo off
REM Email Queue Processor for RSM Membership System
REM Run this batch file to process pending emails

echo RSM Email Queue Processor
echo ==========================
echo Starting email processing...

cd /d "c:\xampp\htdocs\membership_system"

REM Check if PHP is available
php --version >nul 2>&1
if %errorlevel% neq 0 (
    echo ERROR: PHP is not available in PATH
    echo Please ensure XAMPP is running and PHP is in your system PATH
    pause
    exit /b 1
)

REM Process email queue
php send_email_queue.php

REM Check if processing was successful
if %errorlevel% equ 0 (
    echo Email processing completed successfully
) else (
    echo Email processing encountered errors
)

echo.
echo Check logs/email_queue.log for detailed information
echo.

REM Optional: Create email backup (uncomment if needed)
REM echo Creating email backup...
REM php email_backup.php

pause