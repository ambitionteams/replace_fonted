<?php

return [
    // URL path of the admin area and its staff login (/{path}/login). Change it in /{path}/settings (saved in site_settings),
    // like a renamed WHMCS admin folder; the old path then returns 404. ADMIN_PATH sets the default.
    'path' => env('ADMIN_PATH', 'admin'),

    // Staff must have two-factor sign-in on to open /admin. Keep this on in production.
    'require_two_factor' => (bool) env('ADMIN_REQUIRE_2FA', true),

    // A scheduled command is shown as unhealthy on /admin when its last good run is older than this.
    'cron_stale_hours' => 26,

    // Commands whose heartbeat the dashboard shows.
    'monitored_commands' => ['billing:generate-renewals', 'billing:send-reminders', 'billing:process-overdue', 'domains:sync', 'domains:check-ns', 'orders:remind-pending', 'billing:renewals-digest'],

    // Where /admin/themes installs uploaded ZIP themes (keep it on persistent storage that deploys do not replace).
    'themes_path' => env('ADMIN_THEMES_PATH') ?: storage_path('app/themes'),
];
