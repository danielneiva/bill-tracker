<?php

return [

    /*
     |--------------------------------------------------------------------------
     | Gmail IMAP Connection
     |--------------------------------------------------------------------------
     |
     | IMAP connection settings for Gmail. Authentication uses an App Password
     | (generated at myaccount.google.com/apppasswords).
     |
     */

    'host' => env('GMAIL_IMAP_HOST', 'imap.gmail.com'),
    'port' => env('GMAIL_IMAP_PORT', 993),
    'encryption' => env('GMAIL_IMAP_ENCRYPTION', 'ssl'),
    'username' => env('GMAIL_USERNAME', ''),
    'password' => env('GMAIL_APP_PASSWORD', ''),

    /*
     |--------------------------------------------------------------------------
     | Maximum Results
     |--------------------------------------------------------------------------
     |
     | Maximum number of messages returned per fetch. Increase if you have
     | many bills due in the same window.
     |
     */

    'max_results' => 25,

];