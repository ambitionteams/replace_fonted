<?php

/*
| Team alerts for new orders (Telegram + email) and reminders for paid orders that are not active yet.
| Everything here is a fallback: /{admin path}/settings > Order alerts saves the live values in site_settings
| (the bot token encrypted). See App\Services\Notify\{NotifySettings,Telegram,OrderAlerts}.
*/

return [
    'telegram' => [
        // Bot token from @BotFather, e.g. 123456789:AA... Secret: prefer saving it in admin settings (encrypted at rest).
        'token' => env('TELEGRAM_BOT_TOKEN'),
        // Team chat(s): numeric chat IDs (groups start with -100) or @channelname, comma separated.
        'chat_ids' => env('TELEGRAM_CHAT_ID', ''),
        // Optional separate chat for the domain team. Empty = domain orders go to the team chat only.
        'domain_chat_ids' => env('TELEGRAM_DOMAIN_CHAT_ID', ''),
        'api_url' => env('TELEGRAM_API_URL', 'https://api.telegram.org'),
        'timeout' => 8,
    ],

    // Comma separated. Empty = config('ambition.contact.inquiry_recipient') / sales email (sales) and support email (domains).
    'sales_emails' => env('NOTIFY_SALES_EMAILS', ''),
    'domain_emails' => env('NOTIFY_DOMAIN_EMAILS', ''),

    // Paid orders with a service or domain still not active get a Telegram reminder at most this often (minutes).
    // Unpaid orders get the first "new order" alert only and are never reminded about.
    'reminder_minutes' => (int) env('ORDER_REMINDER_MINUTES', 30),
    // More due orders than this in one run are sent as one combined message.
    'reminder_batch' => 3,
    // Orders older than this are not reminded about (keeps imported or abandoned history quiet).
    'reminder_max_days' => 30,
    // Domain statuses that still need the domain team (registration is manual; transfers need starting and watching).
    'pending_domain_statuses' => ['pending', 'pending_transfer'],
    // A paid VPS / cloud service counts as not active until staff link it to a VPS node (power, console, reinstall).
    'vps_needs_node' => true,
];
