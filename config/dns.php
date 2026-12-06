<?php

return [
    // IPv4 for the default A records when a domain has no hosting service with us yet (empty = only www CNAME).
    'default_ip' => env('DNS_DEFAULT_IP'),

    // Most records a zone may hold (client and admin editors).
    'max_records' => (int) env('DNS_MAX_RECORDS', 200),
];
