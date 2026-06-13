# RSM Membership System

A comprehensive student membership management system with QR code attendance tracking, event management, announcements, and member profiles.

## Table of Contents

* [Features](#features)
* [Requirements](#requirements)
* [Installation](#installation)
* [Configuration](#configuration)
* [Database Setup](#database-setup)
* [Sample User Accounts](#sample-user-accounts)
* [Project Structure](#project-structure)
* [Usage](#usage)
* [Security Features](#security-features)
* [Troubleshooting](#troubleshooting)
* [Support](#support)

## Features

* **User Authentication \& Authorization**

  * Role-based access control (Admin, Officer, Member)
  * Secure password hashing
  * Session management with timeout
  * Email verification
  * Password reset functionality
* **Member Management**

  * Member registration and profiles
  * Profile picture uploads
  * Member directory
  * Officer management
* **Event Management**

  * Create and manage events
  * Event calendar view
  * Event archiving
  * Event details and location tracking
* **Attendance Tracking**

  * QR code-based attendance system
  * Check-in/check-out functionality
  * Attendance reports
  * Event attendance history
* **Announcements**

  * Create and send announcements
  * Priority levels (low, medium, high)
  * Email notifications (UPDATED: Using page instead of CLI as public hosting dont have CLI process)
  * Announcement history
* **Email System**

  * Queue-based email processing
  * SMTP configuration
  * Email verification
  * Notification system
* **Dashboard**

  * Role-specific dashboards
  * Statistics and analytics
  * Quick access to key features

## Requirements

### Server Requirements

* **PHP**: 7.4 or higher (8.0+ recommended)
* **MySQL**: 5.7 or higher (8.0+ recommended)
* **Web Server**: Apache 2.4+ or Nginx
* **Extensions**:

  * PDO
  * PDO\_MySQL
  * GD (for image processing)
  * OpenSSL
  * mbstring
  * curl

### Software

* XAMPP, WAMP, LAMP, or similar local development environment
* Composer (for dependency management)
* Git (optional, for version control)

## Installation

### Step 1: Clone or Download the Project

```bash
# If using Git
git clone <repository-url>
cd membership\_system

# Or download and extract the ZIP file to your web server directory
```

### Step 2: Install Dependencies

```bash
# Navigate to project directory
cd membership\_system

# Install Composer dependencies
composer install
```

This will install the following packages:

* `phpmailer/phpmailer` - Email functionality
* `vlucas/phpdotenv` - Environment variable management
* `phpoffice/phpspreadsheet` - Excel file handling

### Step 3: Configure Web Server

#### For XAMPP (Windows):

1. Copy the project folder to `C:\\xampp\\htdocs\\membership\_system`
2. Access via: `http://localhost/membership\_system`

#### For Apache:

1. Place project in your web root directory
2. Ensure `mod\_rewrite` is enabled
3. Set document root to project directory

#### For Nginx:

Configure your server block to point to the project directory.

### Step 4: Database Setup

1. **Create Database**:

```sql
   CREATE DATABASE student\_membership;
   ```

2. **Import Database Schema**:

   * Option A: Use the provided `database\_export.sql` file

```bash
     mysql -u root -p student\_membership < database\_export.sql
     ```

   * Option B: Import via phpMyAdmin

     * Open phpMyAdmin
     * Select `student\_membership` database
     * Click "Import"
     * Choose `database\_export.sql` file
     * Click "Go"
3. **Import Sample Users** (Optional):

```bash
   mysql -u root -p student\_membership < sample\_users.sql
   ```

### Step 5: Environment Configuration

1. **Create `.env` file**:

```bash
   cp .env.example .env
   ```

2. **Edit `.env` file** with your database credentials:

```env
   DB\_HOST=localhost
   DB\_NAME=student\_membership
   DB\_USER=root
   DB\_PASS=
   APP\_ENV=development
   ```

### Step 6: File Permissions

Set proper file permissions (Linux/Mac):

```bash
chmod 755 uploads/
chmod 644 config/database.php
```

For Windows, ensure the `uploads/` folder has write permissions.

### Step 7: Verify Installation

1. Open your browser and navigate to: `http://localhost/membership\_system`
2. You should see the landing page
3. Try logging in with sample credentials (see [Sample User Accounts](#sample-user-accounts))

## Configuration

### Database Configuration

Edit `config/database.php` or use `.env` file:

```php
DB\_HOST=localhost
DB\_NAME=student\_membership
DB\_USER=root
DB\_PASS=your\_password
```

### Email Configuration

Configure SMTP settings in the admin dashboard or directly in the database:

```sql
UPDATE settings SET value = 'smtp.gmail.com' WHERE setting\_key = 'smtp\_host';
UPDATE settings SET value = '587' WHERE setting\_key = 'smtp\_port';
UPDATE settings SET value = 'your-email@gmail.com' WHERE setting\_key = 'smtp\_username';
UPDATE settings SET value = 'your-app-password' WHERE setting\_key = 'smtp\_password';
UPDATE settings SET value = 'your-email@gmail.com' WHERE setting\_key = 'smtp\_from\_email';
```

**For Gmail:**

1. Enable 2-Factor Authentication
2. Generate an App Password
3. Use the App Password in SMTP settings

### Session Configuration

Session settings can be modified in `session\_config.php`:

* Session timeout: Default 30 minutes
* Session cookie settings
* Security parameters

## Database Setup

### Database Structure

The system uses the following main tables:

* `users` - User accounts and authentication
* `member\_profiles` - Extended member information
* `events` - Event management
* `attendance` - Attendance records
* `announcements` - System announcements
* `email\_queue` - Email processing queue
* `settings` - System configuration
* `password\_resets` - Password reset tokens
* `email\_verifications` - Email verification tokens

### Database Files

* **`database\_export.sql`** - Complete database schema with default admin user
* **`sample\_users.sql`** - Additional sample users for testing
* **`core/database.sql`** - Alternative database structure (legacy)

## Sample User Accounts

The system comes with pre-configured sample accounts for testing. **IMPORTANT: Change these passwords in production!**

### Default Admin Account

* **Username**: `admin`
* **Password**: `admin123`
* **Email**: `admin@rsm.edu`
* **Role**: Admin
* **Access**: Full system access

### Sample Accounts (if sample\_users.sql is imported)

See `SAMPLE\_USERS.md` for complete list of test accounts.

**Security Note**: All sample passwords should be changed immediately after installation in a production environment.

## Project Structure

```
membership\_system/
├── admin/                 # Admin-specific pages
├── api/                   # API endpoints
├── assets/                # Static assets (images, etc.)
├── auth/                  # Authentication pages
├── config/                # Configuration files
│   └── database.php      # Database configuration
├── core/                  # Core system files
├── css/                   # Stylesheets
├── docs/                  # Documentation
├── includes/              # Shared includes
├── js/                    # JavaScript files
├── partials/              # Reusable components
├── uploads/               # User uploads (profile pictures, etc.)
├── vendor/                # Composer dependencies
├── .env.example           # Environment variables template
├── composer.json          # PHP dependencies
├── database\_export.sql    # Main database dump
├── sample\_users.sql       # Sample user accounts
├── index.php              # Landing page
├── login.php              # Login page
├── register.php           # Registration page
└── README.md              # This file
```

## Usage

### For Administrators

1. **Login** with admin credentials
2. **Dashboard**: View system statistics and quick actions
3. **Member Management**: Approve registrations, manage members
4. **Event Management**: Create and manage events
5. **Announcements**: Create and send announcements
6. **Settings**: Configure system settings, SMTP, etc.
7. **Reports**: View attendance reports and analytics

### For Officers

1. **Login** with officer credentials
2. **Dashboard**: View officer-specific dashboard
3. **Events**: Create and manage events
4. **Attendance**: Track event attendance
5. **Announcements**: Create announcements
6. **Members**: View member directory

### For Members

1. **Register** for a new account or **Login** with existing credentials
2. **Dashboard**: View personal dashboard
3. **Profile**: Update profile information and picture
4. **Events**: View upcoming events and register
5. **Attendance**: View attendance history
6. **Announcements**: View system announcements

## Security Features

* **Password Hashing**: Uses PHP `password\_hash()` with bcrypt
* **SQL Injection Protection**: Prepared statements throughout
* **XSS Protection**: Input sanitization and output escaping
* **CSRF Protection**: Token-based CSRF protection
* **Session Security**: Secure session configuration
* **File Upload Security**: Validated file uploads
* **Rate Limiting**: Protection against brute force attacks
* **Email Verification**: Required for account activation

## Troubleshooting

### Database Connection Error

**Problem**: "Database connection failed"

**Solutions**:

1. Verify database credentials in `.env` or `config/database.php`
2. Ensure MySQL service is running
3. Check database name exists: `SHOW DATABASES;`
4. Verify user has proper permissions

### File Upload Errors

**Problem**: "File upload failed" or "Permission denied"

**Solutions**:

1. Check `uploads/` folder exists and has write permissions (755)
2. Verify PHP `upload\_max\_filesize` and `post\_max\_size` settings
3. Check file type is allowed
4. Ensure sufficient disk space

### Email Not Sending

**Problem**: Emails not being sent

**Solutions**:

1. Verify SMTP settings in database `settings` table
2. For Gmail, use App Password (not regular password)
3. Check firewall/port restrictions (587 for SMTP)
4. Review email queue status in admin dashboard
5. Check error logs in `logs/` directory

### Session Issues

**Problem**: "Session expired" or frequent logouts

**Solutions**:

1. Check `session\_config.php` timeout settings
2. Verify PHP session directory is writable
3. Check server timezone settings
4. Clear browser cookies and try again

### 500 Internal Server Error

**Problem**: Blank page or 500 error

**Solutions**:

1. Enable error display in `config/database.php` (development mode)
2. Check PHP error logs
3. Verify all required PHP extensions are installed
4. Check file permissions
5. Verify `.htaccess` configuration (if using Apache)

## Support

### Documentation

* See `docs/` directory for additional documentation
* `DEPLOYMENT\_GUIDE.md` for deployment instructions
* `docs/system\_test\_cases.md` for testing scenarios

### Common Issues

* Check the Troubleshooting section above
* Review error logs in `logs/` directory
* Verify all requirements are met

### Getting Help

1. Review the documentation in `docs/` folder
2. Check error logs for specific error messages
3. Verify configuration settings
4. Ensure all dependencies are installed

## License

This project is proprietary software. All rights reserved.

## Version

**Current Version**: 2.0.0

## Changelog

### Version 2.0.0

* Initial release
* User authentication and authorization
* Member management
* Event management
* Attendance tracking with QR codes
* Announcement system
* Email notifications
* Admin dashboard
* Officer dashboard
* Member dashboard

\---

## Last Update

January 9, 2026



**Maintained By**: RSM Development Team

\~Jimsen Mhar Hordista

\~Nicole Marie Molo	

\~Jun Mc Win Rollorata

