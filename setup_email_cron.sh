#!/bin/bash
# RSM Email Queue Cron Job Setup
# This script sets up automated email processing every 5 minutes

SCRIPT_DIR="c:/xampp/htdocs/membership_system"
CRON_COMMAND="*/5 * * * * cd $SCRIPT_DIR && php send_email_queue.php >> logs/cron.log 2>&1"

echo "Setting up cron job for email queue processing..."
echo "Cron command: $CRON_COMMAND"

# For Windows Task Scheduler (alternative to cron)
echo "For Windows, use Task Scheduler with this command:"
echo "Program: php"
echo "Arguments: send_email_queue.php"
echo "Start in: $SCRIPT_DIR"
echo "Trigger: Every 5 minutes"

# Create Windows batch file for Task Scheduler
cat > email_cron.bat << 'EOF'
@echo off
cd /d "c:\xampp\htdocs\membership_system"
php send_email_queue.php >> logs/cron.log 2>&1
EOF

echo "Created email_cron.bat for Windows Task Scheduler"
echo "Setup complete!"