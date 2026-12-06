<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** DNS hosting: providers (Cloudflare API or our own PowerDNS VPS), a zone per domain, record sync state. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dns_providers', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80);
            $table->string('driver', 24);                       // cloudflare | powerdns
            $table->string('api_url', 255)->nullable();         // PowerDNS API base, e.g. https://dns1.example.net:8081
            $table->string('account_id', 64)->nullable();       // Cloudflare account id / PowerDNS server id
            $table->text('credentials')->nullable();            // encrypted API token / key
            $table->json('nameservers')->nullable();            // PowerDNS: the NS hostnames of our cluster
            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::table('domains', function (Blueprint $table) {
            $table->foreignId('dns_provider_id')->nullable()->constrained('dns_providers')->nullOnDelete();
            $table->string('dns_zone_id', 128)->nullable();
            $table->json('dns_nameservers')->nullable();        // NS the provider assigned to this zone
            $table->timestamp('dns_synced_at')->nullable();
            $table->text('dns_error')->nullable();
        });

        Schema::table('dns_records', function (Blueprint $table) {
            $table->boolean('proxied')->default(false);
            $table->string('remote_id', 64)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('dns_records', fn (Blueprint $table) => $table->dropColumn(['proxied', 'remote_id']));
        Schema::table('domains', function (Blueprint $table) {
            $table->dropConstrainedForeignId('dns_provider_id');
            $table->dropColumn(['dns_zone_id', 'dns_nameservers', 'dns_synced_at', 'dns_error']);
        });
        Schema::dropIfExists('dns_providers');
    }
};
