<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 4/5 automation: account security (2FA, legacy WHMCS hashes, roles), provisioning servers and
 * registrars (credentials encrypted with the app key), DNS records, ticket attachments, audit log,
 * cron heartbeats and WHMCS import runs.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('legacy_password')->nullable()->after('password');      // WHMCS hash, replaced by bcrypt on first login
            $table->text('two_factor_secret')->nullable()->after('remember_token'); // encrypted
            $table->text('two_factor_recovery_codes')->nullable()->after('two_factor_secret'); // encrypted JSON of SHA-256 hashes
            $table->timestamp('two_factor_confirmed_at')->nullable()->after('two_factor_recovery_codes');
            $table->string('role', 16)->default('client')->index()->after('country'); // client, support, billing, admin
            $table->string('status', 16)->default('active')->after('role');          // active, inactive, closed
            $table->char('currency', 3)->nullable()->after('status');                // account currency carried over from WHMCS
        });

        Schema::create('servers', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80);
            $table->string('module', 24);                     // cpanel, directadmin
            $table->string('hostname');
            $table->unsignedInteger('port')->nullable();       // null = the module default (2087 WHM, 2222 DirectAdmin)
            $table->string('ip_address', 45)->nullable();
            $table->string('username', 64);
            $table->text('credentials');                       // encrypted: WHM API token / DirectAdmin login key
            $table->boolean('verify_tls')->default(true);
            $table->json('nameservers')->nullable();
            $table->unsignedInteger('max_accounts')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedBigInteger('legacy_whmcs_server_id')->nullable()->unique();
            $table->timestamps();
        });

        Schema::create('registrars', function (Blueprint $table) {
            $table->id();
            $table->string('module', 24)->unique();            // connectreseller, cosmotown, namecheap
            $table->string('name', 80);
            $table->text('credentials')->nullable();           // encrypted JSON (API keys, usernames)
            $table->boolean('sandbox')->default(true);
            $table->boolean('is_active')->default(false);
            $table->boolean('is_default')->default(false);
            $table->json('tlds')->nullable();                  // TLDs routed here; empty = only as the default
            $table->timestamps();
        });

        Schema::table('hosting_plans', function (Blueprint $table) {
            $table->string('server_module', 24)->nullable()->after('free_domain');  // cpanel, directadmin, null = manual
            $table->string('server_package', 64)->nullable()->after('server_module'); // package name on the server
        });

        Schema::table('services', function (Blueprint $table) {
            $table->foreignId('server_id')->nullable()->after('order_id')->constrained()->nullOnDelete();
            $table->string('username', 32)->nullable()->after('domain');
            $table->text('password')->nullable()->after('username');         // encrypted
            $table->string('pending_plan_slug', 64)->nullable()->after('plan_slug'); // downgrade applied at renewal
            $table->timestamp('suspended_at')->nullable()->after('next_due_at');
            $table->string('suspension_reason', 160)->nullable()->after('suspended_at');
            $table->timestamp('terminated_at')->nullable()->after('suspension_reason');
            $table->text('provisioning_error')->nullable()->after('terminated_at');
        });

        Schema::table('domains', function (Blueprint $table) {
            $table->foreignId('registrar_id')->nullable()->after('order_id')->constrained()->nullOnDelete();
            $table->boolean('registrar_lock')->default(true)->after('auto_renew');
            $table->text('sync_error')->nullable()->after('expires_at');
        });

        Schema::create('dns_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('domain_id')->constrained()->cascadeOnDelete();
            $table->string('type', 8);                          // A, AAAA, CNAME, MX, TXT, SRV, CAA
            $table->string('name', 253)->default('@');
            $table->text('content');
            $table->unsignedInteger('ttl')->default(3600);
            $table->unsignedSmallInteger('priority')->nullable();
            $table->timestamps();
        });

        Schema::create('ticket_attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ticket_message_id')->constrained()->cascadeOnDelete();
            $table->string('path');                             // on the private "local" disk
            $table->string('original_name', 160);
            $table->string('mime', 100)->nullable();
            $table->unsignedInteger('size');
            $table->timestamps();
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action', 64)->index();
            $table->nullableMorphs('subject');
            $table->json('meta')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->timestamp('created_at')->nullable()->index();
        });

        Schema::create('cron_runs', function (Blueprint $table) {
            $table->id();
            $table->string('command', 64)->index();
            $table->string('status', 16);                       // running, ok, failed
            $table->text('output')->nullable();
            $table->timestamp('started_at');
            $table->timestamp('finished_at')->nullable();
        });

        Schema::create('import_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status', 16);                       // running, completed, failed, rolled_back
            $table->boolean('dry_run')->default(false);
            $table->json('options')->nullable();
            $table->json('counts')->nullable();                 // table => [created, updated, skipped]
            $table->longText('log')->nullable();
            $table->timestamp('started_at');
            $table->timestamp('finished_at')->nullable();
        });
    }

    public function down(): void
    {
        foreach (['import_runs', 'cron_runs', 'audit_logs', 'ticket_attachments', 'dns_records'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('domains', function (Blueprint $table) {
            $table->dropConstrainedForeignId('registrar_id');
            $table->dropColumn(['registrar_lock', 'sync_error']);
        });
        Schema::table('services', function (Blueprint $table) {
            $table->dropConstrainedForeignId('server_id');
            $table->dropColumn(['username', 'password', 'pending_plan_slug', 'suspended_at', 'suspension_reason', 'terminated_at', 'provisioning_error']);
        });
        Schema::table('hosting_plans', function (Blueprint $table) {
            $table->dropColumn(['server_module', 'server_package']);
        });
        Schema::dropIfExists('registrars');
        Schema::dropIfExists('servers');
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['role']);
            $table->dropColumn(['legacy_password', 'two_factor_secret', 'two_factor_recovery_codes', 'two_factor_confirmed_at', 'role', 'status', 'currency']);
        });
    }
};
