<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inquiries', function (Blueprint $table) {
            $table->id();
            $table->string('department', 32)->index();   // config('ambition.contact.departments') key
            $table->string('name', 120);
            $table->string('email');
            $table->string('phone', 32)->nullable();
            $table->string('company', 160)->nullable();
            $table->string('gstin', 15)->nullable();
            $table->string('subject', 160);
            $table->text('message');
            $table->string('status', 16)->default('new')->index(); // new | replied | closed (admin, Phase 5)
            $table->ipAddress('ip')->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inquiries');
    }
};
