<?php

// Merged with Laravel's default disks (local, public, s3).
return [
    'disks' => [
        // Email images uploaded straight to your public website over FTP(S), e.g. a Namecheap
        // cPanel FTP account limited to public_html/email-images. Used when
        // MARKETING_IMAGE_DISK=email_ftp. EMAIL_IMAGES_URL is the public address of that folder.
        'email_ftp' => [
            'driver' => 'ftp',
            'host' => env('EMAIL_IMAGES_FTP_HOST'),
            'username' => env('EMAIL_IMAGES_FTP_USERNAME'),
            'password' => env('EMAIL_IMAGES_FTP_PASSWORD'),
            'port' => (int) env('EMAIL_IMAGES_FTP_PORT', 21),
            'root' => env('EMAIL_IMAGES_FTP_ROOT', '/'),
            'ssl' => (bool) env('EMAIL_IMAGES_FTP_SSL', true),   // FTPS: encrypts the password in transit
            'passive' => true,
            'timeout' => 30,
            'url' => env('EMAIL_IMAGES_URL'),
            'visibility' => 'public',
            'throw' => true,
        ],
    ],
];
