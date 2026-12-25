<?php

/*
| Billing, GST and payment gateways (Phase 4). Prices never live here: they come from PricingService.
|
| GST rule (place of supply = the customer's billing address):
|   India, same state as us  -> CGST 9% + SGST 9%
|   India, another state     -> IGST 18%
|   Outside India            -> export of services, zero-rated (0%), billed in USD (EUR when the client chose euros)
| Invoices are billed in INR for Indian addresses, or in the currency the client chose (GST stays). Elsewhere in USD by default, or in another active foreign
| currency (EUR) when the client picked it in the switcher (zero-rating needs foreign-currency payment).
| currency_by_country is also the first-visit display default: India -> INR, everywhere else -> USD (never EUR).
*/

$gstin = strtoupper((string) env('AMBITION_GSTIN', ''));

return [

    'gst_rate' => 18.0,

    // Our GST state code. Defaults to the first two digits of our GSTIN. Required to split CGST/SGST from IGST.
    'seller_state' => env('AMBITION_GST_STATE') ?: (preg_match('/^\d{2}/', $gstin) ? substr($gstin, 0, 2) : null),

    // SAC for "web hosting services" on every line, printed on the tax invoice.
    'sac' => env('AMBITION_SAC', '998315'),

    // Letter of Undertaking ARN for zero-rated exports (printed on export invoices when set).
    'lut_arn' => env('AMBITION_LUT_ARN'),

    'currency_by_country' => ['IN' => 'INR', '*' => 'USD'],

    // Tax invoice numbers are sequential per Indian financial year: AH/2026-27/00001.
    'invoice_prefix' => env('AMBITION_INVOICE_PREFIX', 'AH'),

    // New-order and one-off invoices (upgrades) are due this many days after they are raised.
    'due_days' => (int) env('BILLING_DUE_DAYS', 7),

    // Renewals (owner's rule, blueprint 5.1). A renewal invoice is a proforma (no tax invoice number until paid) raised
    // this many days before the service's next due date / the auto-renewing domain's expiry, and it falls due ON that
    // date. The client gets an email at each of reminder_days before the due date (the first one with the invoice; the
    // smallest is the "final, pay now" reminder). A missed day catches up with the latest reminder only.
    // On the due date (automation.suspend_after_days = 0) an unpaid service is suspended and billing staff are alerted.
    'renewal_invoice_days' => (int) env('BILLING_RENEWAL_INVOICE_DAYS', 10),
    'reminder_days' => array_values(array_unique(array_filter(array_map('intval', explode(',', (string) env('BILLING_REMINDER_DAYS', '10,5,3'))), fn ($d) => $d > 0))),

    'nameservers' => array_filter(explode(',', (string) env('AMBITION_NAMESERVERS', 'ns1.ambitionhost.in,ns2.ambitionhost.in'))),

    'payments' => [
        // Gateway tried first for each currency; another configured gateway that supports the currency is the fallback.
        // '*' = every other active currency (USD, EUR, ...).
        'preferred' => ['INR' => 'razorpay', '*' => 'stripe'],

        // Simulated gateway for local development and tests when no live keys are set.
        // It can NEVER run when APP_ENV=production, whatever this says.
        'test_mode' => (bool) env('PAYMENTS_TEST_MODE', true),
    ],

    // Icon per product group in the client area (Lucide names; `npm run icons` vendors them).
    'group_icons' => [
        'shared' => 'server', 'wordpress' => 'layout-template', 'vps' => 'cpu', 'cloud' => 'cloud', 'ai' => 'brain',
        'reseller' => 'users', 'email' => 'mail', 'ssl' => 'lock',
    ],

    // GST state codes (first two digits of a GSTIN).
    'states' => [
        '01' => 'Jammu and Kashmir', '02' => 'Himachal Pradesh', '03' => 'Punjab', '04' => 'Chandigarh',
        '05' => 'Uttarakhand', '06' => 'Haryana', '07' => 'Delhi', '08' => 'Rajasthan', '09' => 'Uttar Pradesh',
        '10' => 'Bihar', '11' => 'Sikkim', '12' => 'Arunachal Pradesh', '13' => 'Nagaland', '14' => 'Manipur',
        '15' => 'Mizoram', '16' => 'Tripura', '17' => 'Meghalaya', '18' => 'Assam', '19' => 'West Bengal',
        '20' => 'Jharkhand', '21' => 'Odisha', '22' => 'Chhattisgarh', '23' => 'Madhya Pradesh', '24' => 'Gujarat',
        '26' => 'Dadra and Nagar Haveli and Daman and Diu', '27' => 'Maharashtra', '29' => 'Karnataka', '30' => 'Goa',
        '31' => 'Lakshadweep', '32' => 'Kerala', '33' => 'Tamil Nadu', '34' => 'Puducherry',
        '35' => 'Andaman and Nicobar Islands', '36' => 'Telangana', '37' => 'Andhra Pradesh', '38' => 'Ladakh',
        '97' => 'Other Territory',
    ],

    // Ticket attachments: private disk, downloaded only through ownership-checked routes.
    'attachments' => [
        'disk' => env('TICKET_ATTACHMENTS_DISK', 'local'),
        'max_files' => 5,
        'max_kb' => 5120,
        'mimes' => ['jpg', 'jpeg', 'png', 'gif', 'webp', 'pdf', 'txt', 'log', 'csv', 'zip'],
    ],

    // Automation (php artisan schedule:run every minute), counted in days after the due date:
    // suspend services on an unpaid renewal (0 = on the due date), terminate them, cancel never-paid new orders.
    'automation' => [
        'suspend_after_days' => (int) env('BILLING_SUSPEND_AFTER_DAYS', 0),
        'terminate_after_days' => (int) env('BILLING_TERMINATE_AFTER_DAYS', 30),
        'cancel_unpaid_new_after_days' => (int) env('BILLING_CANCEL_UNPAID_ORDERS_DAYS', 14),
    ],
];
