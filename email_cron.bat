@echo off
REM RSM Email Queue - One by one processing
REM Run every 2 minutes for 400+ emails/day

cd /d "c:\xampp\htdocs\membership_system"
php send_email_queue.php >> logs/cron.log 2>&1