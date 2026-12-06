<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Orders, GST invoices, payments and what they buy (services, domains).
 * Amounts are snapshots taken from PricingService when the invoice is raised; the catalogue can change later.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('number', 32)->unique();
            $table->char('currency', 3);
            $table->string('status', 16)->default('pending'); // pending, paid, cancelled
            $table->decimal('total', 12, 2);
            $table->timestamps();
        });

        Schema::create('services', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->string('plan_slug', 64);
            $table->string('group', 32);
            $table->string('cycle', 16);
            $table->string('domain')->nullable();                // primary domain, when the plan is for a website
            $table->string('status', 16)->default('pending');   // pending, active, suspended, cancelled
            $table->char('currency', 3);
            $table->decimal('recurring_amount', 12, 2);
            $table->timestamp('activated_at')->nullable();
            $table->timestamp('next_due_at')->nullable();
            $table->unsignedBigInteger('legacy_whmcs_service_id')->nullable()->unique();
            $table->timestamps();
            $table->index(['user_id', 'status']);
        });

        Schema::create('domains', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name')->index();                  // unique among live domains, enforced by BillingService
            $table->string('tld', 32);
            $table->string('status', 24)->default('pending');   // pending, active, pending_transfer, expired, cancelled
            $table->char('currency', 3);
            $table->decimal('recurring_amount', 12, 2);         // renewal price per year
            $table->boolean('auto_renew')->default(true);
            $table->json('nameservers')->nullable();
            $table->text('epp_code')->nullable();               // encrypted cast; transfer-in code until the transfer completes
            $table->timestamp('registered_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->unsignedBigInteger('legacy_whmcs_domain_id')->nullable()->unique();
            $table->timestamps();
        });

        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->string('number', 32)->nullable()->unique();  // tax invoice number, assigned when paid
            $table->string('status', 16)->default('unpaid');    // unpaid, paid, cancelled
            $table->char('currency', 3);
            $table->string('tax_type', 16);                     // intra (CGST+SGST), inter (IGST), export, none
            $table->decimal('tax_rate', 5, 2)->default(0);
            $table->decimal('subtotal', 12, 2);
            $table->decimal('cgst', 12, 2)->default(0);
            $table->decimal('sgst', 12, 2)->default(0);
            $table->decimal('igst', 12, 2)->default(0);
            $table->decimal('total', 12, 2);
            $table->string('place_of_supply', 80)->nullable();
            $table->json('billing');                            // customer name, company, GSTIN and address at invoice time
            $table->date('due_at');
            $table->timestamp('paid_at')->nullable();
            $table->unsignedBigInteger('legacy_whmcs_invoice_id')->nullable()->unique();
            $table->timestamps();
            $table->index(['user_id', 'status']);
        });

        Schema::create('invoice_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 24);       // new_service, new_domain, renew_service, renew_domain, upgrade_service
            $table->foreignId('service_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('domain_id')->nullable()->constrained()->nullOnDelete();
            $table->string('description');
            $table->string('sac', 8)->nullable();
            $table->decimal('amount', 12, 2);  // taxable value
            $table->json('meta')->nullable();  // cycle, years, to_slug, ...
            $table->timestamps();
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $table->string('gateway', 16);                       // razorpay, stripe, test
            $table->string('gateway_order_id')->nullable()->index();
            $table->string('gateway_payment_id')->nullable()->unique();
            $table->char('currency', 3);
            $table->decimal('amount', 12, 2);
            $table->string('status', 16)->default('created');   // created, captured, failed
            $table->json('payload')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['payments', 'invoice_items', 'invoices', 'domains', 'services', 'orders'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
