<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Owner 2026-12-22: the site lives on ambitionhost.com. Only two addresses exist: support@ambitionhost.com and
 * sales@ambitionhost.com. A support / sales email saved at Settings on the old .in domain (or a billing@ address)
 * goes back to the config default, and saved email templates say ambitionhost.com instead of ambitionhost.in.
 * SMTP login settings are not touched.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('site_settings')) {
            foreach (['support_email', 'sales_email'] as $key) {
                $value = strtolower((string) DB::table('site_settings')->where('key', $key)->value('value'));
                if ($value !== '' && (str_contains($value, 'ambitionhost.in') || str_starts_with($value, 'billing@'))) {
                    DB::table('site_settings')->where('key', $key)->delete(); // back to support@ / sales@ambitionhost.com
                }
            }
            app(\App\Services\Brand\BrandService::class)->flush();
        }

        if (Schema::hasTable('email_templates')) {
            DB::table('email_templates')->orderBy('id')->get(['id', 'subject', 'body'])->each(function ($t) {
                $fix = fn (?string $text) => $text === null ? null : preg_replace(
                    ['/billing@ambitionhost\.(in|com)\b/i', '/(ambitionhost)\.in\b/i'],
                    ['support@ambitionhost.com', '$1.com'],
                    $text,
                );
                $subject = $fix($t->subject);
                $body = $fix($t->body);
                if ($subject !== $t->subject || $body !== $t->body) {
                    DB::table('email_templates')->where('id', $t->id)->update(['subject' => $subject, 'body' => $body]);
                }
            });
        }
    }

    public function down(): void
    {
        // Nothing to undo: the old addresses are retired.
    }
};
