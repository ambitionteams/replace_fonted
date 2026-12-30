<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Owner's domain rules (notes/BLUEPRINT.md section 3):
 *  - Rule 2: a client asks for the EPP code (never shown from the API): a support ticket (epp_ticket_id) is opened and
 *    the request stays open (epp_requested_at) until the domain team sends the code and presses "Mark sent" (epp_sent_at).
 *  - Rule 3: per-TLD "auto-purchase": a paid registration / renewal of that TLD goes straight to the registrar API.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('domains', function (Blueprint $table) {
            $table->timestamp('epp_requested_at')->nullable();
            $table->unsignedInteger('epp_request_count')->default(0);
            $table->timestamp('epp_sent_at')->nullable();
            $table->unsignedBigInteger('epp_ticket_id')->nullable()->index(); // the support ticket of the open request
        });
        Schema::table('domain_tlds', function (Blueprint $table) {
            $table->boolean('auto_purchase')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('domains', function (Blueprint $table) {
            $table->dropIndex(['epp_ticket_id']);
            $table->dropColumn(['epp_requested_at', 'epp_request_count', 'epp_sent_at', 'epp_ticket_id']);
        });
        Schema::table('domain_tlds', function (Blueprint $table) {
            $table->dropColumn('auto_purchase');
        });
    }
};
