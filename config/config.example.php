<?php
/**
 * AI Job Hunter — configuration template.
 *
 * The installer writes config/config.php with real credentials.
 * Copy this file to config/config.php to configure the app manually.
 * NEVER commit config/config.php to version control.
 */
return [
    'app' => [
        'name'        => 'AI Job Hunter',
        'name_ar'     => 'صيّاد الوظائف الذكي',
        'url'         => 'https://example.com',
        'env'         => 'production',
        'debug'       => false,
        'key'         => 'CHANGE_ME_TO_64_RANDOM_CHARS',
        'timezone'    => 'UTC',
        'locale'      => 'en',
        'require_email_verification' => true,
        'registration_open' => true,
    ],
    'db' => [
        'driver'   => 'mysql',
        'host'     => 'localhost',
        'port'     => 3306,
        'database' => 'ai_job_hunter',
        'username' => 'root',
        'password' => '',
        'charset'  => 'utf8mb4',
        // sqlite is supported for local evaluation/testing only
        'sqlite_path' => null,
    ],
    'mail' => [
        'driver'     => 'log', // smtp | mail | log
        'host'       => '',
        'port'       => 587,
        'username'   => '',
        'password'   => '',
        'encryption' => 'tls', // tls | ssl | none
        'from_email' => 'no-reply@example.com',
        'from_name'  => 'AI Job Hunter',
        'timeout'    => 20,
    ],
    'cron' => [
        'secret' => 'CHANGE_ME_CRON_SECRET',
    ],
    'uploads' => [
        'max_bytes'  => 5 * 1024 * 1024,
        'allowed'    => ['pdf', 'docx', 'txt'],
    ],
    'ai' => [
        'timeout'          => 60,
        'max_output_chars' => 20000,
    ],
];
