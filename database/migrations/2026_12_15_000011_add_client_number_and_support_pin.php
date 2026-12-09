<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Client identity like WHMCS:
 * - users.client_number: the client ID shown as "Client #1234". Imported clients keep their WHMCS id (tblclients.id),
 *   new sign-ups take max + 1 (User::assignClientNumber()). Null for staff-only accounts.
 * - users.support_pin: a random 6-digit PIN (100000-999999) the client reads out on a call / WhatsApp so staff can
 *   verify them. Unique, never sequential.
 * Existing clients are backfilled: client_number = legacy_whmcs_client_id when set (and free), else sequential after
 * the highest number; every client gets a PIN.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->unsignedBigInteger('client_number')->nullable()->unique()->after('id');
            $table->string('support_pin', 6)->nullable()->unique()->after('client_number');
        });

        $clients = fn () => DB::table('users')->where(fn ($q) => $q->where('role', 'client')->orWhereNull('role'));

        // 1. Imported clients keep their WHMCS client id.
        $taken = [];
        foreach ($clients()->whereNotNull('legacy_whmcs_client_id')->orderBy('id')->get(['id', 'legacy_whmcs_client_id']) as $row) {
            $number = (int) $row->legacy_whmcs_client_id;
            if ($number > 0 && ! isset($taken[$number])) {
                DB::table('users')->where('id', $row->id)->update(['client_number' => $number]);
                $taken[$number] = true;
            }
        }

        // 2. Everyone else: sequential after the highest number.
        $next = (int) DB::table('users')->max('client_number');
        $clients()->whereNull('client_number')->orderBy('id')->select('id')->chunkById(500, function ($rows) use (&$next) {
            foreach ($rows as $row) {
                DB::table('users')->where('id', $row->id)->update(['client_number' => ++$next]);
            }
        });

        // 3. A random, unique 6-digit support PIN for every client.
        $used = array_flip(DB::table('users')->whereNotNull('support_pin')->pluck('support_pin')->all());
        $clients()->whereNull('support_pin')->orderBy('id')->select('id')->chunkById(500, function ($rows) use (&$used) {
            foreach ($rows as $row) {
                do {
                    $pin = (string) random_int(100000, 999999);
                } while (isset($used[$pin]));
                $used[$pin] = true;
                DB::table('users')->where('id', $row->id)->update(['support_pin' => $pin]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['client_number']);
            $table->dropUnique(['support_pin']);
            $table->dropColumn(['client_number', 'support_pin']);
        });
    }
};
