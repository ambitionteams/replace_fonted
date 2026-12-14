<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * WHMCS sometimes has two client accounts with the same email (another letter case, e.g. Ravi@gmail.com and
 * ravi@gmail.com: one inbox). Here an email logs in to one account, so the second WHMCS client is merged into the
 * first: this table points its WHMCS id at that account, and its services, domains, invoices and tickets go there.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('whmcs_client_aliases', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('legacy_whmcs_client_id')->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('email')->nullable(); // the email as WHMCS had it, for staff
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('whmcs_client_aliases');
    }
};
