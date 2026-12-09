<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Automatic VPS creation:
 * - vps_nodes.max_vms: how many VMs the node takes (null = no limit); full nodes are skipped for new orders
 * - vps_nodes.create_options: driver options for new VMs (Virtualizor server id, Proxmox target node / storage,
 *   SolusVM node group...), see VpsNode::CREATE_OPTIONS
 * - services.ip_address: the primary IP the panel assigned, shown in admin and kept after termination
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vps_nodes', function (Blueprint $table) {
            $table->unsignedInteger('max_vms')->nullable()->after('location');
            $table->json('create_options')->nullable()->after('os_templates');
        });
        Schema::table('services', function (Blueprint $table) {
            $table->string('ip_address', 45)->nullable()->after('vm_id');
        });
    }

    public function down(): void
    {
        Schema::table('services', function (Blueprint $table) {
            $table->dropColumn('ip_address');
        });
        Schema::table('vps_nodes', function (Blueprint $table) {
            $table->dropColumn(['max_vms', 'create_options']);
        });
    }
};
