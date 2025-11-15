<?php

namespace Config;

use CodeIgniter\Config\BaseConfig;

class Sms extends BaseConfig
{
    /**
     * --------------------------------------------------------------------------
     * IPROG SMS API Configuration
     * --------------------------------------------------------------------------
     */
    
    /**
     * IPROG SMS API URL
     */
    public string $apiUrl = 'https://sms.iprogtech.com/api/v1/sms_messages';
    
    /**
     * IPROG SMS API Token
     * 
     * IMPORTANT: For production, store this in .env file as:
     * sms.apiToken = your_actual_token_here
     */
    public string $apiToken = '3a2f0a9ee5b89eec6b2b9d875c30934292ac3192';
    
    /**
     * Enable/Disable SMS notifications globally
     */
    public bool $enabled = true;
      /**
     * SMS notification settings for different events
     */
    public array $notifications = [
        'login_success' => true,
        'login_failed' => true,
        'password_reset' => true,
        'account_created' => true,
        'account_locked' => true,
    ];
    
    /**
     * Default SMS sender name (if supported by API)
     */
    public string $senderName = 'WeBuild WITMS';
    
    /**
     * SMS timeout in seconds
     */
    public int $timeout = 30;
    
    /**
     * Enable SMS logging
     */
    public bool $logging = true;
    
    /**
     * Maximum SMS retry attempts
     */
    public int $maxRetries = 3;
      /**
     * Phone number format validation pattern
     * Accepts: 639XXXXXXXXX (without + symbol as per IPROG API)
     */
    public string $phonePattern = '/^639\d{9}$/';
    
    /**
     * Test mode - if enabled, SMS won't be sent but will be logged
     */
    public bool $testMode = false;
    
    /**
     * Test phone number for development (used when testMode is true)
     * Format: 639XXXXXXXXX (without + symbol)
     */
}
