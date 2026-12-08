<?php
/** Copy to config.php and fill in. config.php must never be reachable from the web: only /public is. */
return [
    // Address of the tool, no trailing slash.
    'base_url' => 'https://tool.backlinkaz.com',

    // MySQL: 'mysql:host=localhost;dbname=seotool;charset=utf8mb4'. SQLite is fine for a trial.
    'db_dsn'  => 'mysql:host=localhost;dbname=seotool;charset=utf8mb4',
    'db_user' => '',
    'db_pass' => '',

    // Long random string. Encrypts the Google tokens; changing it disconnects every Google account.
    'app_key' => '',

    // Google sign-in for Search Console. Easier to enter on the Settings page of the tool; Leave empty until the Google Cloud project exists.
    // Authorised redirect URI to register with Google: https://tool.backlinkaz.com/google/callback
    'google_client_id'     => '',
    'google_client_secret' => '',

    // Limits.
    'allow_register'     => true,
    'max_sites_per_user' => 20,
    'max_urls_per_site'  => 500,   // for a new website; an admin can raise it per website on its overview page
    'max_urls_limit'     => 5000,  // the highest value that page accepts
    'crawl_batch'        => 12,    // pages per batch
    'crawl_delay_ms'     => 250,   // pause between pages of one site
    'gsc_daily_limit'    => 1800,  // Google allows 2,000 URL inspections per site per day
    'rescan_days'        => 7,

    // Only for hosting without command-line cron: https://tool.backlinkaz.com/cron?key=THIS
    'cron_key' => '',

    // Never true on the live server: lets the crawler reach private addresses and shows error details.
    'allow_private_hosts' => false,
    'debug'               => false,
];
