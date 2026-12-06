<?php

return [
    // Staff must have two-factor sign-in on to open /admin. Keep this on in production.
    'require_two_factor' => (bool) env('ADMIN_REQUIRE_2FA', true),

    // A scheduled command is shown as unhealthy on /admin when its last good run is older than this.
    'cron_stale_hours' => 26,

    // Commands whose heartbeat the dashboard shows.
    'monitored_commands' => ['billing:generate-renewals', 'billing:process-overdue', 'domains:sync'],

    // Where /admin/themes installs uploaded ZIP themes (keep it on persistent storage that deploys do not replace).
    'themes_path' => env('ADMIN_THEMES_PATH') ?: storage_path('app/themes'),
];
