<?php

/*
| VPS control (client area /dashboard/vps/{service}, admin /admin/vps-nodes).
| Each VPS node maps these OS slugs to its own template / OS ids (edited per node); only mapped systems are offered.
*/

return [
    'os' => [
        'ubuntu-24.04' => 'Ubuntu 24.04 LTS',
        'debian-12' => 'Debian 12',
        'almalinux-9' => 'AlmaLinux 9',
        'rocky-9' => 'Rocky Linux 9',
        'windows-2022' => 'Windows Server 2022',
    ],

    // Seconds a live status reading is reused, so a page full of meters doesn't hammer the panel API.
    'status_cache_seconds' => 10,

    // How often the client page refreshes the telemetry while the tab is visible.
    'poll_seconds' => 15,

    'max_ssh_keys' => 10,
];
