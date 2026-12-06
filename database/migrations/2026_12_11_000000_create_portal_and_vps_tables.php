<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Client portal + VPS control:
 * - invoices.type: "tax" (a GST invoice) or "mass_pay" (one payment covering several unpaid invoices; never a tax invoice)
 * - vps_nodes: Virtualizor / Proxmox VE / SolusVM panels (credentials encrypted with the app key)
 * - services.vps_node_id + vm_id: the virtual machine a VPS service controls
 * - ssh_keys: a client's public keys, installed on OS reinstall
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->string('type', 16)->default('tax')->index()->after('status');
        });

        Schema::create('vps_nodes', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80);
            $table->string('driver', 24);                    // virtualizor, proxmox, solusvm (simulator outside production)
            $table->string('hostname');
            $table->unsignedInteger('port')->nullable();      // null = the driver default (4085, 8006, 5656)
            $table->text('credentials')->nullable();          // encrypted JSON
            $table->boolean('verify_tls')->default(true);
            $table->string('location', 80)->nullable();       // shown to the client, e.g. "Mumbai, India"
            $table->json('os_templates')->nullable();         // our OS slug => the panel's template / OS id
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::table('services', function (Blueprint $table) {
            $table->foreignId('vps_node_id')->nullable()->after('server_id')->constrained('vps_nodes')->nullOnDelete();
            $table->string('vm_id', 64)->nullable()->after('vps_node_id');
        });

        Schema::create('ssh_keys', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 60);
            $table->text('public_key');
            $table->string('fingerprint', 80);                // SHA256:… as ssh-keygen -l prints it
            $table->timestamps();
            $table->unique(['user_id', 'fingerprint']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ssh_keys');
        Schema::table('services', function (Blueprint $table) {
            $table->dropConstrainedForeignId('vps_node_id');
            $table->dropColumn('vm_id');
        });
        Schema::dropIfExists('vps_nodes');
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropIndex(['type']);
            $table->dropColumn('type');
        });
    }
};
