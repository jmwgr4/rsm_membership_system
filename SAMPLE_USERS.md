# Sample User Accounts

This document lists all sample user accounts included in the system for testing and development purposes.

**⚠️ SECURITY WARNING: These are default test accounts. Change all passwords immediately in production environments!**

## Default Accounts (Included in database_export.sql)

### Administrator Account

| Field | Value |
|-------|-------|
| **Username** | `admin` |
| **Password** | `admin123` |
| **Email** | `admin@rsm.edu` |
| **Role** | Admin |
| **Status** | Active |
| **Access Level** | Full system access |

**Capabilities:**
- Manage all users and members
- Create and manage events
- Send announcements
- View all reports and analytics
- Configure system settings
- Manage email queue
- Access admin dashboard

---

## Additional Sample Accounts (Included in sample_users.sql)

### Officer Account

| Field | Value |
|-------|-------|
| **Username** | `officer` |
| **Password** | `officer123` |
| **Email** | `officer@rsm.edu` |
| **Role** | Officer |
| **Status** | Active |
| **Profile** | John M. Officer - Vice President |

**Capabilities:**
- Create and manage events
- Track attendance
- Create announcements
- View member directory
- Access officer dashboard
- Manage event attendance

### Member Account

| Field | Value |
|-------|-------|
| **Username** | `member` |
| **Password** | `member123` |
| **Email** | `member@rsm.edu` |
| **Role** | Member |
| **Status** | Active |
| **Profile** | Jane A. Member - 2nd Year IT |

**Capabilities:**
- View personal dashboard
- Update profile information
- View events and register
- View attendance history
- View announcements
- Upload profile picture

---

## Additional Test Accounts

### Test Administrator

| Field | Value |
|-------|-------|
| **Username** | `testadmin` |
| **Password** | `testadmin123` |
| **Email** | `testadmin@rsm.edu` |
| **Role** | Admin |
| **Status** | Active |

### Test Officer

| Field | Value |
|-------|-------|
| **Username** | `testofficer` |
| **Password** | `testofficer123` |
| **Email** | `testofficer@rsm.edu` |
| **Role** | Officer |
| **Status** | Active |

### Test Member

| Field | Value |
|-------|-------|
| **Username** | `testmember` |
| **Password** | `testmember123` |
| **Email** | `testmember@rsm.edu` |
| **Role** | Member |
| **Status** | Active |

---

## Quick Reference Table

| Username | Password | Role | Status |
|----------|----------|------|--------|
| admin | admin123 | Admin | Active |
| officer | officer123 | Officer | Active |
| member | member123 | Member | Active |
| testadmin | testadmin123 | Admin | Active |
| testofficer | testofficer123 | Officer | Active |
| testmember | testmember123 | Member | Active |

---

## Importing Sample Users

To add the additional sample users to your database:

### Method 1: Using MySQL Command Line
```bash
mysql -u root -p student_membership < sample_users.sql
```

### Method 2: Using phpMyAdmin
1. Open phpMyAdmin
2. Select `student_membership` database
3. Click "Import" tab
4. Choose `sample_users.sql` file
5. Click "Go"

### Method 3: Using MySQL Workbench
1. Open MySQL Workbench
2. Connect to your database
3. File → Open SQL Script
4. Select `sample_users.sql`
5. Execute the script

---

## Password Security

All passwords in this document are for **development and testing purposes only**.

### For Production:

1. **Change all default passwords immediately**
2. **Use strong passwords** (minimum 8 characters, mix of letters, numbers, symbols)
3. **Never share passwords** in production
4. **Enable two-factor authentication** if available
5. **Regularly audit user accounts**

### Generating Secure Passwords

You can generate new password hashes using PHP:

```bash
php -r "echo password_hash('your_secure_password', PASSWORD_DEFAULT);"
```

Then update the database:

```sql
UPDATE users SET password = 'generated_hash_here' WHERE username = 'admin';
```

---

## Role Permissions Summary

### Admin Role
- ✅ Full system access
- ✅ User management (create, edit, delete)
- ✅ Event management
- ✅ Announcement management
- ✅ System settings configuration
- ✅ Reports and analytics
- ✅ Email queue management

### Officer Role
- ✅ Event creation and management
- ✅ Attendance tracking
- ✅ Announcement creation
- ✅ Member directory access
- ✅ Event reports
- ❌ User management (limited)
- ❌ System settings

### Member Role
- ✅ Personal profile management
- ✅ Event viewing and registration
- ✅ Attendance history viewing
- ✅ Announcement viewing
- ❌ Event creation
- ❌ User management
- ❌ System settings

---

## Testing Scenarios

### Scenario 1: Admin Testing
1. Login as `admin` / `admin123`
2. Navigate to admin dashboard
3. Create a new event
4. Send an announcement
5. View member list
6. Check system settings

### Scenario 2: Officer Testing
1. Login as `officer` / `officer123`
2. Navigate to officer dashboard
3. Create an event
4. Track attendance for the event
5. Create an announcement
6. View member directory

### Scenario 3: Member Testing
1. Login as `member` / `member123`
2. Navigate to member dashboard
3. Update profile information
4. View upcoming events
5. Check attendance history
6. View announcements

### Scenario 4: Registration Testing
1. Logout from all accounts
2. Navigate to registration page
3. Register a new member account
4. Verify email (if enabled)
5. Login with new credentials

---

## Troubleshooting

### Cannot Login
- Verify the account exists in the database
- Check if account status is 'active'
- Ensure password is correct (case-sensitive)
- Clear browser cookies and cache
- Check database connection

### Account Not Found
- Verify sample_users.sql was imported
- Check users table in database
- Ensure username is spelled correctly

### Permission Denied
- Verify user role is correct
- Check if feature requires specific role
- Ensure account status is 'active'

---

## Notes

- All sample accounts have email addresses ending in `@rsm.edu`
- Profile information may need to be added separately
- Some accounts may require email verification (check settings)
- Session timeout is set to 30 minutes by default

---

**Last Updated**: 2024

**For Production Deployment**: Remove or disable all sample accounts and change all default passwords.
