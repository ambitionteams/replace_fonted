<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Email products bought from ResellerClub: number of mailboxes / users on the service, the provider's order id and
 * a JSON bag with the client's setup answers, DNS records and login links (no passwords: those use services.password).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('services', function (Blueprint $table) {
            $table->unsignedSmallInteger('quantity')->default(1)->after('cycle');
            $table->string('provider_order_id', 64)->nullable()->after('vm_id');
            $table->json('provider_data')->nullable()->after('provider_order_id');
        });
    }

    public function down(): void
    {
        Schema::table('services', function (Blueprint $table) {
            $table->dropColumn(['quantity', 'provider_order_id', 'provider_data']);
        });
    }
};
