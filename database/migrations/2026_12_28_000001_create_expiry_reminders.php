<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Log of expiry emails (owner 2026-12-28): one row per item, expiry date and stage; the unique key stops a second mail. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('expiry_reminders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('item_type', 10); // domain | service
            $table->unsignedBigInteger('item_id');
            $table->string('item_name');
            $table->string('email');
            $table->date('expires_on');
            $table->smallInteger('stage'); // days before the expiry date; negative = days after it
            $table->timestamp('sent_at')->index();
            $table->unique(['item_type', 'item_id', 'expires_on', 'stage']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('expiry_reminders');
    }
};
