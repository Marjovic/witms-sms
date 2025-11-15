# SMS Integration Guide - WeBuild WITMS

## Overview
This document describes the SMS notification integration using IPROG SMS API for the WeBuild Warehouse Inventory Tracking and Management System (WITMS).

## Features

### Implemented SMS Notifications
1. **Login Success Notification** - Sent when user successfully logs in
2. **Password Reset Notification** - Sent when password reset is requested
3. **Account Created Notification** - Can be sent when new account is created
4. **Custom Messages** - Support for custom SMS messages

### Key Features
- ✅ Automatic retry logic (configurable retries)
- ✅ Phone number validation and formatting
- ✅ Support for Philippine phone formats (+639XXXXXXXXX and 09XXXXXXXXX)
- ✅ Test mode for development
- ✅ Comprehensive logging
- ✅ Error handling without disrupting user experience
- ✅ Configurable notification types
- ✅ Environment-based configuration

## Configuration

### 1. SMS Configuration File
Location: `app/Config/Sms.php`

```php
public string $apiUrl = 'https://sms.iprogtech.com/api/v1/sms_messages';
public string $apiToken = 'your_api_token_here';
public bool $enabled = true;
public bool $testMode = false; // Set to true for testing
public int $maxRetries = 3;
public int $timeout = 30;
```

### 2. Environment Configuration (.env)
For production, it's recommended to store the API token in `.env`:

```properties
# Enable or disable SMS notifications
sms.enabled = true

# IPROG SMS API Token (IMPORTANT: Keep this secure!)
sms.apiToken = 'fda7ad38ae8f82d359fd22bf09ae826f8614459f'

# Test mode - if enabled, SMS won't be sent but will be logged
sms.testMode = false

# Enable/disable specific SMS notifications
sms.notifications.login_success = true
sms.notifications.password_reset = true
sms.notifications.account_created = true
```

### 3. Phone Number Requirements
Users must have valid phone numbers in the database:
- Format: `+639XXXXXXXXX` or `09XXXXXXXXX`
- Total digits: 11 (Philippine mobile numbers)
- The system automatically converts `09` format to `+639` format

## Usage Examples

### 1. Login Success Notification (Already Implemented)
Automatically sent when user logs in successfully through `Auth::login()`.

```php
// This is called automatically in Auth controller after successful login
$this->sendLoginSmsNotification($user, $role);
```

### 2. Password Reset Notification (Already Implemented)
Automatically sent when password reset is requested through `Auth::resetPassword()`.

```php
// This is called automatically in Auth controller during password reset
$this->sendPasswordResetSms($user, $resetToken);
```

### 3. Manual SMS Usage
You can send custom SMS from any controller:

```php
use App\Libraries\SmsService;

// In your controller
$smsService = new SmsService();

// Send custom message
$result = $smsService->sendCustomMessage(
    '639171234567',
    'John',
    'Doe',
    'Your order #12345 is ready for pickup.'
);

if ($result['success'] && $result['sent']) {
    // SMS sent successfully
    log_message('info', 'SMS sent: ' . $result['message']);
} else {
    // SMS failed
    log_message('error', 'SMS failed: ' . $result['message']);
}
```

### 4. Send Account Created Notification
```php
$smsService = new SmsService();

$userData = [
    'first_name' => 'John',
    'last_name' => 'Doe',
    'phone_number' => '639171234567',
    'role_name' => 'Warehouse Staff'
];

$result = $smsService->sendAccountCreatedNotification($userData, 'TempPass123!');
```

## Response Format

All SMS methods return an array with the following structure:

```php
[
    'success' => true/false,     // Whether the operation succeeded
    'message' => 'Status message',
    'sent' => true/false,        // Whether SMS was actually sent
    'response' => [...],         // API response (if successful)
    'attempts' => 1,             // Number of attempts made
    'test_mode' => true/false    // If in test mode
]
```

## Testing

### Enable Test Mode
Set in `app/Config/Sms.php` or `.env`:
```php
public bool $testMode = true;
```

When test mode is enabled:
- SMS messages are logged but NOT sent to API
- No charges incurred
- All operations return success
- Useful for development and testing

### Test the Integration

1. **Test Login SMS:**
   - Log in with a user account that has a valid phone number
   - Check logs at `writable/logs/log-YYYY-MM-DD.log`
   - Look for: `SMS SUCCESS | Phone: +639XXXXXXXXX`

2. **Test Password Reset SMS:**
   - Request password reset for account with valid phone
   - Check logs for SMS notification

3. **Check SMS Logs:**
```bash
# View recent SMS logs
tail -f writable/logs/log-2025-11-15.log | grep SMS
```

## Security Best Practices

### 1. Protect API Token
```php
// ❌ BAD - Hardcoding in config
public string $apiToken = 'fda7ad38ae8f82d359fd22bf09ae826f8614459f';

// ✅ GOOD - Using environment variable
public string $apiToken;

public function __construct() {
    $this->apiToken = env('sms.apiToken', '');
}
```

### 2. Validate Phone Numbers
The system automatically validates phone numbers before sending.

### 3. Rate Limiting
Consider implementing rate limiting to prevent SMS spam:
```php
// Example: Limit to 5 SMS per user per hour
if ($this->checkSmsRateLimit($userId)) {
    return $smsService->send($phone, $message);
}
```

## Troubleshooting

### Common Issues

#### 1. SMS Not Sending
**Symptoms:** No SMS received, logs show failures

**Solutions:**
- Check if `sms.enabled = true` in config
- Verify API token is correct
- Check phone number format
- Ensure user has phone number in database
- Review logs for specific error messages

#### 2. Invalid Phone Number
**Symptoms:** Error: "Invalid phone number format"

**Solutions:**
- Phone must be in format `+639XXXXXXXXX` or `09XXXXXXXXX`
- Check database field `phone_number` has valid data
- Verify phone number has exactly 11 digits

#### 3. API Connection Issues
**Symptoms:** "cURL Error" or "HTTP Error"

**Solutions:**
- Check internet connection
- Verify API URL is correct
- Check if SSL certificates are valid
- Increase timeout in config if needed

#### 4. No Phone Number in Database
**Symptoms:** "No phone number found for user"

**Solutions:**
- Ensure users table has `phone_number` field
- Update user records to include phone numbers
- Make phone number required during registration

### Checking Logs

```bash
# Windows PowerShell
Get-Content writable/logs/log-2025-11-15.log | Select-String "SMS"

# View all SMS related logs
Get-Content writable/logs/log-2025-11-15.log | Select-String "SMS" | Select-Object -Last 20
```

## Database Requirements

Ensure users table has phone number field:

```sql
ALTER TABLE users 
ADD COLUMN phone_number VARCHAR(20) NULL 
AFTER email;
```

## API Information

### IPROG SMS API Endpoint
- **URL:** https://sms.iprogtech.com/api/v1/sms_messages
- **Method:** POST
- **Content-Type:** application/x-www-form-urlencoded

### Required Parameters
- `api_token` - Your IPROG API token
- `message` - SMS message content
- `phone_number` - Recipient phone number

### Response Examples

**Success:**
```json
{
    "status": "success",
    "message": "SMS sent successfully",
    "message_id": "123456"
}
```

**Error:**
```json
{
    "status": "error",
    "message": "Invalid phone number"
}
```

## Cost Considerations

- Each SMS sent consumes credits from your IPROG account
- Monitor SMS usage through logs
- Use test mode during development to avoid charges
- Implement rate limiting to prevent excessive SMS usage

## Future Enhancements

Potential improvements:
1. SMS templates management
2. SMS delivery status tracking
3. SMS scheduling
4. Bulk SMS sending
5. SMS analytics dashboard
6. Two-factor authentication via SMS
7. SMS queue system for high volume

## Support

For issues related to:
- **SMS Integration:** Check logs and this documentation
- **IPROG API:** Contact IPROG support
- **WITMS System:** Contact IT Administrator

## Changelog

### Version 1.0.0 (2025-11-15)
- Initial SMS integration implementation
- Login success notifications
- Password reset notifications
- Test mode support
- Comprehensive error handling
- Phone number validation
- Automatic retry logic

---

**Last Updated:** November 15, 2025  
**Version:** 1.0.0  
**Author:** WITMS Development Team
