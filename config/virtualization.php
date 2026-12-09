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

    /*
    | Automatic creation (Provisioner::create for plans with server_module = vps). The VM is built with default_os
    | (the node must map it in its OS templates, else the plan package is used as the template) and a random root
    | password that is never stored or sent: the client sets their own with "Reset root password" in the panel.
    | A VPS order without a hostname gets vps{service id}.{hostname_suffix}.
    */
    'default_os' => env('VPS_DEFAULT_OS', 'ubuntu-24.04'),
    'hostname_suffix' => env('VPS_HOSTNAME_SUFFIX', parse_url((string) env('APP_URL', 'http://localhost'), PHP_URL_HOST) ?: 'localhost'),

    // Seconds to wait for a Proxmox clone / delete task before giving up (the error is recorded for a retry).
    'task_timeout' => (int) env('VPS_TASK_TIMEOUT', 180),
];
