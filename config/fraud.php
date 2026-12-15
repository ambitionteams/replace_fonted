<?php

/*
| Fraud check on new client orders (App\Services\Orders\FraudCheck). Points add up to a risk score (max 100):
| medium from `medium`, high from `high`. Staff see the score and reasons on the order and in the Telegram / mail alert.
*/

return [
    'medium' => 30,
    'high' => 60,

    'points' => [
        'country_mismatch' => 30,   // IP country is not the billing country
        'disposable_email' => 40,   // temporary / throw-away email address
        'shared_phone' => 25,       // the same phone number is on other accounts
        'shared_ip' => 20,          // other accounts ordered from the same IP in the last 30 days
        'past_fraud' => 50,         // this client had an order marked fraud before
        'new_account' => 10,        // account made less than 30 minutes before the order
    ],

    // Throw-away email providers. Add more with env FRAUD_DISPOSABLE_DOMAINS="a.com,b.net".
    'disposable_domains' => array_values(array_filter(array_merge([
        'mailinator.com', 'guerrillamail.com', 'guerrillamail.net', 'guerrillamail.org', 'sharklasers.com', 'grr.la',
        '10minutemail.com', '10minutemail.net', 'tempmail.com', 'temp-mail.org', 'temp-mail.io', 'tempmail.net', 'tempmailo.com',
        'tempr.email', 'throwawaymail.com', 'yopmail.com', 'yopmail.net', 'yopmail.fr', 'getnada.com', 'nada.email',
        'trashmail.com', 'trashmail.de', 'dispostable.com', 'maildrop.cc', 'mailnesia.com', 'mintemail.com', 'mohmal.com',
        'emailondeck.com', 'fakeinbox.com', 'spamgourmet.com', 'mailcatch.com', 'moakt.com', 'tmail.ws', 'tmpmail.org',
        'tmpmail.net', 'burnermail.io', 'inboxkitten.com', 'mail.tm', 'mail.gw', 'emailfake.com', 'fakemail.net',
        'mytemp.email', 'tempinbox.com', 'discard.email', 'spambox.us', 'trbvm.com', 'cuvox.de', 'armyspy.com',
        'dayrep.com', 'einrot.com', 'fleckens.hu', 'gustr.com', 'jourrapide.com', 'rhyta.com', 'superrito.com',
        'teleworm.us', 'mailpoof.com', 'linshiyouxiang.net', '1secmail.com', '1secmail.net', '1secmail.org',
        'byom.de', 'minuteinbox.com', 'emltmp.com', 'spam4.me', 'harakirimail.com', 'mvrht.net', 'owlymail.com',
    ], array_map('trim', explode(',', strtolower((string) env('FRAUD_DISPOSABLE_DOMAINS', ''))))))),
];
