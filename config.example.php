<?php
declare(strict_types=1);

return [
    'db' => [
        'host' => '127.0.0.1',
        'user' => 'your_db_user',
        'password' => 'your_db_password',
        'database' => 'your_database',
        'charset' => 'utf8mb4',
    ],
    'wordpress_db' => [
        'host' => '127.0.0.1',
        'user' => 'your_wp_db_user',
        'password' => 'your_wp_db_password',
        'database' => 'your_wp_database',
        'charset' => 'utf8mb4',
        'prefix' => 'wp_',
        /** Trailing slash optional. Used to build gift design image URLs from _wp_attached_file. */
        'uploads_base_url' => 'https://allurethaispa.in/wp-content/uploads/',
    ],
    'dingg' => [
        'login_url' => 'https://api.dingg.app/api/v1/vendor/login',
        'get_all_business_url' => 'https://api.dingg.app/api/v1/vendor/get_all_business?by_group=false',
        'sales_target_url' => 'https://api.dingg.app/api/v1/vendor/target/all',
        /** sprintf; default Bearer %s. Use "%s" for raw token only in Authorization. */
        'authorization_value' => 'Bearer %s',
        /** Also send posToken: <token> (some vendor endpoints expect it). Set false if redundant. */
        'send_pos_token_header' => true,
        /** When true (default), error_log full vendor/bills (invoice search) URL, HTTP code, and response body (see bootstrap error_log path). */
        'log_invoice_search' => true,
        /** POST JSON { "id": <bill id> } — use {id} in URL for path-style endpoints, or leave empty until Dingg docs confirm */
        'cancel_bill_url' => '',
        /** Set to false only if cURL fails with SSL certificate errors (e.g. local dev). */
        'ssl_verify' => true,
        /** If true (default), failed HTTPS requests retry once with SSL verification off (fixes missing CA bundle on some hosts). */
        'ssl_insecure_retry' => true,
        'isWeb' => true,
        'fcm_token' => '',
        'encryption_key' => 'your_long_random_secret_for_encrypting_pos_token_in_session',
    ],
    'app' => [
        'name' => 'AllureOne',
        'session_name' => 'ALLUREONESESSID',
        'debug' => false,
        /** When true, gift lists only show orders whose billing_location matches the user's branch locality. Default false shows all. */
        'filter_gift_cards_by_branch_locality' => false,
        /** Secret for wp-giftcard-cron.php when invoked via HTTP (Hostinger cron wget/curl). CLI runs do not require this. */
        'giftcard_cron_key' => '',
        /** Secret for POST leads_api.php / POST check_membership_api.php — header X-Leads-Api-Key (external engines). */
        'leads_api_key' => '',
        /** Secret for POST google_reviews_api.php — header X-Google-Reviews-Api-Key (external Google reviews sync). */
        'google_reviews_api_key' => '',
        /** Secret for POST epiws / epiws.php — header X-Epiws-Api-Key (attendance swipe push to greytHR). */
        'epiws_api_key' => '',
        /** Timezone for gift card sale window in wp-giftcard-cron.php */
        'giftcard_cron_timezone' => 'Asia/Kolkata',
        /** Daily cron run hour (0–23). Window is previous day at this hour through run time (e.g. 21 = 9pm IST). */
        'giftcard_cron_run_hour' => 21,
    ],
    'pwa' => [
        /** mailto: or https:// URL for Web Push VAPID subject */
        'vapid_subject' => 'mailto:support@allure.com',
        /** Generate with: php pwa_vapid_generate.php */
        'vapid_public_key' => '',
        'vapid_private_key' => '',
        /** PWA install / taskbar icons (PNG, paths from site root). Use 192x192 and 512x512 for best results. */
        'icon_192' => 'assets/images/pwa-icon-192.png',
        'icon_512' => 'assets/images/pwa-icon-512.png',
        /** Shown when user adds to home screen on iOS */
        'apple_touch_icon' => 'assets/images/pwa-icon-192.png',
        /** Push notification icon (square PNG, e.g. 192x192) */
        'notification_icon' => 'assets/images/pwa-icon-192.png',
        /** Secret for POST pwa_announcement_api.php — header X-Announcement-Api-Key */
        'announcement_api_key' => '',
    ],
    'greythr' => [
        'base_url' => 'https://api.greythr.com',
        /** Company domain used for token host + x-greythr-domain header */
        'domain' => 'allurethai.greythr.com',
        'username' => '',
        'password' => '',
        'token_path' => '/uas/v1/oauth2/client-token',
        'attendance_insights_path' => '/attendance/v2/employee/insights',
        'attendance_muster_path' => '/attendance/v2/employee/muster',
        'attendance_swipes_path' => '/attendance/v2/employee/swipes',
        /** Set true when server CA bundle is configured (php.ini curl.cainfo / openssl.cafile). */
        'ssl_verify' => true,
    ],
    'meta_ads' => [
        'graph_version' => 'v21.0',
        'app_id' => '',
        'app_secret' => '',
        /** Marketing API user or system-user token with ads_read. Exchanged for a new long-lived token when invalid. */
        'access_token' => '',
        /** Optional act_123456789. Empty loads all ad accounts the token can access. */
        'ad_account_id' => '',
    ],
];
