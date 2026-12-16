<?php

// Merged with Laravel's default disks (local, public, s3).
return [
    'disks' => [
        // Private files (CSV imports). 'serve' => false: Laravel 12 otherwise registers a
        // /storage/{path} route for this disk, which answers missing public images with a 403.
        'local' => [
            'driver' => 'local',
            'root' => storage_path('app/private'),
            'serve' => false,
            'throw' => false,
            'report' => false,
        ],

        // Same as Laravel's default "public" disk (this key replaces it as a whole), plus explicit
        // permissions: files 0644 / folders 0755 so the web server can always read new uploads.
        'public' => [
            'driver' => 'local',
            'root' => storage_path('app/public'),
            'url' => rtrim((string) env('APP_URL'), '/').'/storage',
            'visibility' => 'public',
            'directory_visibility' => 'public',
            'permissions' => [
                'file' => ['public' => 0644, 'private' => 0600],
                'dir' => ['public' => 0755, 'private' => 0700],
            ],
            'throw' => false,
            'report' => false,
        ],

        // Builder images, stored on this server and served directly by the web server (no symlink
        // needed): public/uploads/YYYY/MM/<random>.<ext> -> APP_URL/uploads/YYYY/MM/...
        // public/uploads/.htaccess blocks scripts there. Default for MARKETING_IMAGE_DISK.
        'uploads' => [
            'driver' => 'local',
            'root' => public_path('uploads'),
            'url' => rtrim((string) env('APP_URL'), '/').'/uploads',
            'visibility' => 'public',
            'directory_visibility' => 'public',
            'permissions' => [
                'file' => ['public' => 0644, 'private' => 0644],
                'dir' => ['public' => 0755, 'private' => 0755],
            ],
            'throw' => true,
            'report' => false,
        ],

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
