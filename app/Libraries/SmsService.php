<?php

namespace App\Libraries;

use Config\Sms as SmsConfig;

/**
 * SMS Service Library
 * 
 * Handles SMS notifications using IPROG SMS API
 */
class SmsService
{
    protected $config;
    protected $apiUrl;
    protected $apiToken;
    
    public function __construct()
    {
        $this->config = new SmsConfig();
        $this->apiUrl = $this->config->apiUrl;
        $this->apiToken = $this->config->apiToken;
    }
    
    /**
     * Send SMS message
     * 
     * @param string $phoneNumber Recipient phone number
     * @param string $message SMS message content
     * @param array $options Additional options
     * @return array Response with success status and message
     */
    public function send(string $phoneNumber, string $message, array $options = []): array
    {
        // Check if SMS is enabled
        if (!$this->config->enabled) {
            $this->logSms($phoneNumber, $message, 'SMS service is disabled', false);
            return [
                'success' => false,
                'message' => 'SMS service is disabled',
                'sent' => false
            ];
        }
        
        // Check test mode
        if ($this->config->testMode) {
            $this->logSms($phoneNumber, $message, 'Test mode - SMS not sent', true);
            return [
                'success' => true,
                'message' => 'Test mode - SMS logged but not sent',
                'sent' => false,
                'test_mode' => true
            ];
        }
        
        // Validate and format phone number
        $formattedPhone = $this->formatPhoneNumber($phoneNumber);
        if (!$formattedPhone) {
            $this->logSms($phoneNumber, $message, 'Invalid phone number format', false);
            return [
                'success' => false,
                'message' => 'Invalid phone number format',
                'sent' => false
            ];
        }
        
        // Validate message
        if (empty(trim($message))) {
            $this->logSms($formattedPhone, $message, 'Empty message content', false);
            return [
                'success' => false,
                'message' => 'Message content cannot be empty',
                'sent' => false
            ];
        }
        
        // Prepare SMS data
        $data = [
            'api_token' => $this->apiToken,
            'message' => $message,
            'phone_number' => $formattedPhone
        ];
        
        // Merge additional options
        if (!empty($options)) {
            $data = array_merge($data, $options);
        }
        
        // Send SMS with retry logic
        $attempts = 0;
        $maxAttempts = $this->config->maxRetries;
        $response = null;
        $lastError = '';
        
        while ($attempts < $maxAttempts) {
            $attempts++;
            
            try {
                $response = $this->sendRequest($data);
                
                if ($response['success']) {
                    $this->logSms($formattedPhone, $message, 'SMS sent successfully', true, $response);
                    return [
                        'success' => true,
                        'message' => 'SMS sent successfully',
                        'sent' => true,
                        'response' => $response['data'],
                        'attempts' => $attempts
                    ];
                } else {
                    $lastError = $response['error'] ?? 'Unknown error';
                    log_message('warning', "SMS send attempt {$attempts}/{$maxAttempts} failed: {$lastError}");
                }
                
            } catch (\Exception $e) {
                $lastError = $e->getMessage();
                log_message('error', "SMS send exception on attempt {$attempts}/{$maxAttempts}: {$lastError}");
            }
            
            // Wait before retry (except on last attempt)
            if ($attempts < $maxAttempts) {
                sleep(2); // Wait 2 seconds before retry
            }
        }
        
        // All attempts failed
        $this->logSms($formattedPhone, $message, "Failed after {$attempts} attempts: {$lastError}", false);
        return [
            'success' => false,
            'message' => "Failed to send SMS after {$attempts} attempts: {$lastError}",
            'sent' => false,
            'attempts' => $attempts
        ];
    }
    
    /**
     * Send cURL request to IPROG SMS API
     * 
     * @param array $data Request data
     * @return array Response
     */
    private function sendRequest(array $data): array
    {
        $ch = curl_init($this->apiUrl);
        
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($data));
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Content-Type: application/x-www-form-urlencoded'
        ]);
        curl_setopt($ch, CURLOPT_TIMEOUT, $this->config->timeout);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
        
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        
        curl_close($ch);
        
        if ($curlError) {
            return [
                'success' => false,
                'error' => "cURL Error: {$curlError}"
            ];
        }
        
        if ($httpCode !== 200) {
            return [
                'success' => false,
                'error' => "HTTP Error {$httpCode}: {$response}"
            ];
        }
        
        // Try to decode JSON response
        $decodedResponse = json_decode($response, true);
        
        if (json_last_error() === JSON_ERROR_NONE) {
            return [
                'success' => true,
                'data' => $decodedResponse
            ];
        }
        
        return [
            'success' => true,
            'data' => $response
        ];
    }
      /**
     * Format phone number for SMS API (without + symbol)
     * Converts various formats to the API's expected format: 639XXXXXXXXX
     * 
     * @param string $phoneNumber Phone number to format
     * @return string|false Formatted phone number or false if invalid
     */
    private function formatPhoneNumber(string $phoneNumber)
    {
        // Remove all non-numeric characters (including +, spaces, dashes)
        $cleaned = preg_replace('/[^0-9]/', '', $phoneNumber);
        
        // Convert to international format 639XXXXXXXXX (without + symbol)
        if (strlen($cleaned) === 11 && substr($cleaned, 0, 2) === '09') {
            // 09XXXXXXXXX -> 639XXXXXXXXX
            $cleaned = '63' . substr($cleaned, 1);
        } elseif (strlen($cleaned) === 10 && substr($cleaned, 0, 1) === '9') {
            // 9XXXXXXXXX -> 639XXXXXXXXX
            $cleaned = '63' . $cleaned;
        } elseif (strlen($cleaned) === 13 && substr($cleaned, 0, 3) === '639') {
            // +639XXXXXXXXX was entered, now it's 639XXXXXXXXX (already cleaned)
            // Keep as is
        } elseif (strlen($cleaned) === 12 && substr($cleaned, 0, 2) === '63') {
            // 639XXXXXXXXX -> already correct
            // Keep as is
        }
        
        // Validate final format (must be 639XXXXXXXXX - 12 digits starting with 639)
        if (preg_match('/^639\d{9}$/', $cleaned)) {
            return $cleaned;
        }
        
        return false;
    }
      /**
     * Send login success notification
     * 
     * @param array $user User data
     * @return array Response
     */
    public function sendLoginNotification(array $user): array
    {
        if (!$this->config->notifications['login_success']) {
            return [
                'success' => false,
                'message' => 'Login notifications are disabled',
                'sent' => false
            ];
        }
        
        $firstName = $user['first_name'] ?? '';
        $lastName = $user['last_name'] ?? '';
        $role = $user['user_role'] ?? $user['role_name'] ?? 'User';
        
        // Set timezone to Philippine time (Asia/Manila - UTC+8)
        $originalTimezone = date_default_timezone_get();
        date_default_timezone_set('Asia/Manila');
        $loginTime = date('M d, Y g:i A');
        date_default_timezone_set($originalTimezone);
        
        $message = sprintf(
            "Hi %s %s, you have successfully logged in to WeBuild WITMS as %s on %s. If this wasn't you, please contact IT Administrator immediately.",
            $firstName,
            $lastName,
            $role,
            $loginTime
        );
        
        $phoneNumber = $user['phone_number'] ?? '';
        
        if (empty($phoneNumber)) {
            return [
                'success' => false,
                'message' => 'No phone number found for user',
                'sent' => false
            ];
        }
        
        return $this->send($phoneNumber, $message);
    }    /**
     * Send failed login attempt notification (wrong password)
     * 
     * @param array $user User data
     * @param string $reason Reason for failure
     * @return array Response
     */
    public function sendFailedLoginNotification(array $user, string $reason = 'incorrect password'): array
    {
        if (!$this->config->notifications['login_failed']) {
            return [
                'success' => false,
                'message' => 'Failed login notifications are disabled',
                'sent' => false
            ];
        }
        
        $firstName = $user['first_name'] ?? '';
        $lastName = $user['last_name'] ?? '';
        
        // Set timezone to Philippine time (Asia/Manila - UTC+8)
        $originalTimezone = date_default_timezone_get();
        date_default_timezone_set('Asia/Manila');
        $attemptTime = date('M d, Y g:i A');
        date_default_timezone_set($originalTimezone);
        
        // Customize message based on reason
        $reasonText = '';
        switch ($reason) {
            case 'incorrect password':
                $reasonText = 'incorrect password';
                break;
            case 'deactivated account':
                $reasonText = 'deactivated account';
                break;
            case 'account not found':
                $reasonText = 'invalid email address';
                break;
            default:
                $reasonText = $reason;
        }
        
        $message = sprintf(
            "SECURITY ALERT: Failed login attempt for your WeBuild WITMS account (%s %s) due to %s on %s. If this wasn't you, please contact IT Administrator immediately.",
            $firstName,
            $lastName,
            $reasonText,
            $attemptTime
        );
        
        $phoneNumber = $user['phone_number'] ?? '';
        
        if (empty($phoneNumber)) {
            return [
                'success' => false,
                'message' => 'No phone number found for user',
                'sent' => false
            ];
        }
        
        return $this->send($phoneNumber, $message);
    }
      /**
     * Send account locked notification
     * 
     * @param array $user User data
     * @return array Response
     */
    public function sendAccountLockedNotification(array $user): array
    {
        if (!$this->config->notifications['account_locked']) {
            return [
                'success' => false,
                'message' => 'Account locked notifications are disabled',
                'sent' => false
            ];
        }
        
        $firstName = $user['first_name'] ?? '';
        $lastName = $user['last_name'] ?? '';
        
        // Set timezone to Philippine time (Asia/Manila - UTC+8)
        $originalTimezone = date_default_timezone_get();
        date_default_timezone_set('Asia/Manila');
        $lockTime = date('M d, Y g:i A');
        date_default_timezone_set($originalTimezone);
        
        $message = sprintf(
            "SECURITY ALERT: Your WeBuild WITMS account (%s %s) has been locked on %s due to multiple failed login attempts. Please contact IT Administrator to unlock your account.",
            $firstName,
            $lastName,
            $lockTime
        );
        
        $phoneNumber = $user['phone_number'] ?? '';
        
        if (empty($phoneNumber)) {
            return [
                'success' => false,
                'message' => 'No phone number found for user',
                'sent' => false
            ];
        }
        
        return $this->send($phoneNumber, $message);
    }
      /**
     * Send password reset notification
     * 
     * @param array $user User data
     * @param string $resetToken Reset token
     * @return array Response
     */
    public function sendPasswordResetNotification(array $user, string $resetToken): array
    {
        if (!$this->config->notifications['password_reset']) {
            return [
                'success' => false,
                'message' => 'Password reset notifications are disabled',
                'sent' => false
            ];
        }
        
        $firstName = $user['first_name'] ?? '';
        $lastName = $user['last_name'] ?? '';
        
        // Set timezone to Philippine time (Asia/Manila - UTC+8)
        $originalTimezone = date_default_timezone_get();
        date_default_timezone_set('Asia/Manila');
        $requestTime = date('M d, Y g:i A');
        date_default_timezone_set($originalTimezone);
        
        $message = sprintf(
            "Hi %s %s, a password reset has been requested for your WeBuild WITMS account on %s. If you did not request this, please contact IT Administrator immediately. Reset link has been sent to your email.",
            $firstName,
            $lastName,
            $requestTime
        );
        
        $phoneNumber = $user['phone_number'] ?? '';
        
        if (empty($phoneNumber)) {
            return [
                'success' => false,
                'message' => 'No phone number found for user',
                'sent' => false
            ];
        }
        
        return $this->send($phoneNumber, $message);
    }
    
    /**
     * Send account created notification
     * 
     * @param array $user User data
     * @param string $tempPassword Temporary password
     * @return array Response
     */
    public function sendAccountCreatedNotification(array $user, string $tempPassword = ''): array
    {
        if (!$this->config->notifications['account_created']) {
            return [
                'success' => false,
                'message' => 'Account created notifications are disabled',
                'sent' => false
            ];
        }
        
        $firstName = $user['first_name'] ?? '';
        $lastName = $user['last_name'] ?? '';
        $role = $user['role_name'] ?? 'User';
        
        if (!empty($tempPassword)) {
            $message = sprintf(
                "Welcome to WeBuild WITMS, %s %s! Your account as %s has been created. Login credentials have been sent to your email. Temporary password: %s. Please change it after first login.",
                $firstName,
                $lastName,
                $role,
                $tempPassword
            );
        } else {
            $message = sprintf(
                "Welcome to WeBuild WITMS, %s %s! Your account as %s has been created. Login credentials have been sent to your email.",
                $firstName,
                $lastName,
                $role
            );
        }
        
        $phoneNumber = $user['phone_number'] ?? '';
        
        if (empty($phoneNumber)) {
            return [
                'success' => false,
                'message' => 'No phone number found for user',
                'sent' => false
            ];
        }
        
        return $this->send($phoneNumber, $message);
    }
    
    /**
     * Send custom SMS message
     * 
     * @param string $phoneNumber
     * @param string $firstName
     * @param string $lastName
     * @param string $customMessage
     * @return array Response
     */
    public function sendCustomMessage(string $phoneNumber, string $firstName, string $lastName, string $customMessage): array
    {
        $message = sprintf(
            "Hi %s %s, %s",
            $firstName,
            $lastName,
            $customMessage
        );
        
        return $this->send($phoneNumber, $message);
    }
    
    /**
     * Log SMS activity
     * 
     * @param string $phoneNumber
     * @param string $message
     * @param string $status
     * @param bool $success
     * @param array|null $response
     */
    private function logSms(string $phoneNumber, string $message, string $status, bool $success, ?array $response = null): void
    {
        if (!$this->config->logging) {
            return;
        }
        
        $logLevel = $success ? 'info' : 'error';
        $logMessage = sprintf(
            "SMS %s | Phone: %s | Status: %s | Message: %s",
            $success ? 'SUCCESS' : 'FAILED',
            $phoneNumber,
            $status,
            substr($message, 0, 100)
        );
        
        if ($response) {
            $logMessage .= ' | Response: ' . json_encode($response);
        }
        
        log_message($logLevel, $logMessage);
    }
    
    /**
     * Check if SMS service is available
     * 
     * @return bool
     */
    public function isAvailable(): bool
    {
        return $this->config->enabled && !empty($this->apiToken);
    }
    
    /**
     * Get SMS configuration
     * 
     * @return SmsConfig
     */
    public function getConfig(): SmsConfig
    {
        return $this->config;
    }
}
