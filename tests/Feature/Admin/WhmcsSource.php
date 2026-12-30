<?php

namespace Tests\Feature\Admin;

use App\Services\Whmcs\WhmcsCrypt;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** A small WHMCS database on an in-memory SQLite "whmcs" connection. */
trait WhmcsSource
{
    protected function bootWhmcs(): void
    {
        config([
            'database.connections.whmcs' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => false],
            'whmcs.connection' => 'whmcs',
            'whmcs.products' => [1 => 'shared-plus'],
        ]);
        DB::purge('whmcs');
        $this->buildWhmcs();
    }

    protected function buildWhmcs(): void
    {
        $schema = Schema::connection('whmcs');
        $db = DB::connection('whmcs');

        $schema->create('tblcurrencies', function (Blueprint $t) { $t->id(); $t->string('code'); });
        $schema->create('tblclients', function (Blueprint $t) {
            $t->id();
            foreach (['firstname', 'lastname', 'companyname', 'email', 'address1', 'address2', 'city', 'state', 'postcode', 'country', 'phonenumber', 'tax_id', 'password', 'status'] as $c) {
                $t->string($c)->default('');
            }
            $t->integer('currency')->default(1);
            $t->decimal('credit', 10, 2)->default(0);
            $t->string('datecreated')->default('0000-00-00');
        });
        $schema->create('tblservers', function (Blueprint $t) {
            $t->id();
            foreach (['name', 'hostname', 'ipaddress', 'username', 'type'] as $c) {
                $t->string($c)->default('');
            }
            $t->integer('maxaccounts')->default(0);
        });
        $schema->create('tblproducts', function (Blueprint $t) { $t->id(); $t->string('name'); });
        $schema->create('tblhosting', function (Blueprint $t) {
            $t->id();
            $t->integer('userid'); $t->integer('packageid'); $t->integer('server')->default(0);
            foreach (['domain', 'billingcycle', 'domainstatus', 'username', 'password', 'suspendreason', 'regdate', 'nextduedate', 'dedicatedip'] as $c) {
                $t->string($c)->default('');
            }
            $t->decimal('firstpaymentamount', 10, 2)->default(0);
            $t->decimal('amount', 10, 2)->default(0);
            $t->integer('orderid')->default(0);
        });
        $schema->create('tbldomains', function (Blueprint $t) {
            $t->id();
            $t->integer('userid'); $t->integer('registrationperiod')->default(1); $t->integer('donotrenew')->default(0);
            foreach (['domain', 'registrar', 'status', 'registrationdate', 'expirydate', 'nextduedate'] as $c) {
                $t->string($c)->default('');
            }
            $t->decimal('firstpaymentamount', 10, 2)->default(0);
            $t->decimal('recurringamount', 10, 2)->default(0);
            $t->integer('orderid')->default(0);
        });
        $schema->create('tblorders', function (Blueprint $t) {
            $t->id(); $t->string('ordernum'); $t->integer('userid'); $t->string('date'); $t->decimal('amount', 10, 2)->default(0);
            $t->integer('invoiceid')->default(0); $t->string('status'); $t->string('ipaddress')->default('');
        });
        $schema->create('tblcredit', function (Blueprint $t) {
            $t->id(); $t->integer('clientid'); $t->string('date'); $t->string('description'); $t->decimal('amount', 10, 2);
        });
        $schema->create('tblinvoices', function (Blueprint $t) {
            $t->id();
            $t->integer('userid');
            foreach (['invoicenum', 'status', 'date', 'duedate', 'datepaid'] as $c) {
                $t->string($c)->default('');
            }
            foreach (['subtotal', 'tax', 'tax2', 'total', 'taxrate', 'taxrate2'] as $c) {
                $t->decimal($c, 10, 2)->default(0);
            }
        });
        $schema->create('tblinvoiceitems', function (Blueprint $t) {
            $t->id(); $t->integer('invoiceid'); $t->integer('userid'); $t->string('type'); $t->integer('relid'); $t->text('description'); $t->decimal('amount', 10, 2);
        });
        $schema->create('tblaccounts', function (Blueprint $t) {
            $t->id(); $t->integer('userid'); $t->integer('invoiceid'); $t->string('gateway'); $t->string('transid'); $t->string('date');
            $t->decimal('amountin', 10, 2)->default(0); $t->decimal('amountout', 10, 2)->default(0);
        });
        $schema->create('tblticketdepartments', function (Blueprint $t) { $t->id(); $t->string('name'); });
        $schema->create('tbltickets', function (Blueprint $t) {
            $t->id(); $t->string('tid'); $t->integer('did'); $t->integer('userid'); $t->string('title'); $t->text('message');
            $t->string('status'); $t->string('urgency'); $t->string('service')->default(''); $t->string('date'); $t->string('lastreply');
            $t->integer('merged_ticket_id')->default(0); $t->string('name')->default(''); $t->string('email')->default('');
        });
        $schema->create('tblticketreplies', function (Blueprint $t) {
            $t->id(); $t->integer('tid'); $t->integer('userid'); $t->string('name'); $t->string('admin'); $t->text('message'); $t->string('date');
        });

        $db->table('tblcurrencies')->insert([['id' => 1, 'code' => 'INR'], ['id' => 2, 'code' => 'USD']]);
        $db->table('tblclients')->insert([
            ['id' => 1, 'firstname' => 'Priya', 'lastname' => 'Shah', 'email' => 'Priya@Example.in', 'state' => 'Maharashtra', 'country' => 'IN',
                'tax_id' => '27AAPFU0939F1ZV', 'password' => md5('old-whmcs-pass'), 'status' => 'Active', 'currency' => 1, 'credit' => 250.50, 'datecreated' => '2021-04-02'],
            ['id' => 2, 'firstname' => 'John', 'lastname' => 'Doe', 'email' => 'john@example.com', 'state' => 'CA', 'country' => 'US',
                'tax_id' => 'NOT-A-GSTIN', 'password' => '', 'status' => 'Active', 'currency' => 2, 'credit' => 0, 'datecreated' => '0000-00-00'],
        ]);
        $db->table('tblservers')->insert([
            ['id' => 5, 'name' => 'IN-1', 'hostname' => 'in1.example.net', 'ipaddress' => '203.0.113.10', 'username' => 'root', 'type' => 'cpanel'],
            ['id' => 6, 'name' => 'Old Plesk', 'hostname' => 'p.example.net', 'ipaddress' => '', 'username' => 'admin', 'type' => 'plesk'],
        ]);
        $db->table('tblproducts')->insert([['id' => 1, 'name' => 'Business'], ['id' => 2, 'name' => 'Legacy Gold']]);
        $db->table('tblhosting')->insert([
            ['id' => 10, 'userid' => 1, 'packageid' => 1, 'server' => 5, 'domain' => 'priya.in', 'billingcycle' => 'Annually', 'domainstatus' => 'Active',
                'username' => 'priya123', 'password' => (new WhmcsCrypt('test-cc-encryption-hash-0123456789'))->encrypt('S3cret!pass-for-cPanel'), 'regdate' => '2023-03-01', 'nextduedate' => '2025-03-01',
                'firstpaymentamount' => 1200, 'amount' => 1000],
            ['id' => 11, 'userid' => 2, 'packageid' => 2, 'server' => 5, 'domain' => 'john.com', 'billingcycle' => 'Monthly', 'domainstatus' => 'Active',
                'username' => 'john', 'password' => '', 'regdate' => '2023-03-01', 'nextduedate' => '2025-03-01', 'firstpaymentamount' => 9, 'amount' => 9],
            ['id' => 12, 'userid' => 1, 'packageid' => 1, 'server' => 0, 'domain' => 'shop.priya.in', 'billingcycle' => 'One Time', 'domainstatus' => 'Active',
                'username' => '', 'password' => '', 'regdate' => '2024-01-10', 'nextduedate' => '2024-01-10', 'firstpaymentamount' => 499, 'amount' => 499],
        ]);
        $db->table('tbldomains')->insert([
            ['id' => 20, 'userid' => 1, 'domain' => 'priya.in', 'registrar' => 'namecheap', 'status' => 'Active', 'donotrenew' => 1,
                'registrationdate' => '2023-03-01', 'expirydate' => '2027-03-01', 'nextduedate' => '2027-03-01', 'firstpaymentamount' => 799, 'recurringamount' => 1398, 'registrationperiod' => 2],
        ]);
        $db->table('tblinvoices')->insert([
            ['id' => 30, 'userid' => 1, 'invoicenum' => 'AH/24-25/0007', 'status' => 'Paid', 'date' => '2024-03-01', 'duedate' => '2024-03-01',
                'datepaid' => '2024-03-02 11:00:00', 'subtotal' => 1000, 'tax' => 90, 'tax2' => 90, 'total' => 1180, 'taxrate' => 9, 'taxrate2' => 9],
            ['id' => 31, 'userid' => 2, 'invoicenum' => '', 'status' => 'Unpaid', 'date' => '2024-05-01', 'duedate' => '2024-05-08',
                'datepaid' => '0000-00-00 00:00:00', 'subtotal' => 9, 'tax' => 0, 'tax2' => 0, 'total' => 9, 'taxrate' => 0, 'taxrate2' => 0],
            ['id' => 32, 'userid' => 1, 'invoicenum' => '', 'status' => 'Draft', 'date' => '2024-07-01', 'duedate' => '2024-07-08',
                'datepaid' => '0000-00-00 00:00:00', 'subtotal' => 5, 'tax' => 0, 'tax2' => 0, 'total' => 5, 'taxrate' => 0, 'taxrate2' => 0],
        ]);
        $db->table('tblinvoiceitems')->insert([
            ['id' => 300, 'invoiceid' => 30, 'userid' => 1, 'type' => 'Hosting', 'relid' => 10, 'description' => 'Business - priya.in', 'amount' => 700],
            ['id' => 301, 'invoiceid' => 30, 'userid' => 1, 'type' => 'Domain', 'relid' => 20, 'description' => 'Domain renewal &amp; DNS', 'amount' => 300],
            ['id' => 310, 'invoiceid' => 31, 'userid' => 2, 'type' => 'Hosting', 'relid' => 11, 'description' => 'Legacy Gold', 'amount' => 9],
        ]);
        $db->table('tblaccounts')->insert([
            ['id' => 70, 'userid' => 1, 'invoiceid' => 30, 'gateway' => 'razorpay', 'transid' => 'pay_X', 'date' => '2024-03-02 11:00:00', 'amountin' => 1180],
            ['id' => 71, 'userid' => 1, 'invoiceid' => 0, 'gateway' => 'banktransfer', 'transid' => 'credit', 'date' => '2024-03-02', 'amountin' => 50],
        ]);
        $db->table('tblticketdepartments')->insert([['id' => 1, 'name' => 'Technical Support'], ['id' => 2, 'name' => 'Billing & Accounts']]);
        $db->table('tbltickets')->insert([
            ['id' => 40, 'tid' => 'ABC-123456', 'did' => 2, 'userid' => 1, 'title' => 'Invoice question', 'message' => '<p>Hello</p><p>Please check</p>',
                'status' => 'Answered', 'urgency' => 'High', 'service' => 'S10', 'date' => '2024-06-01 09:00:00', 'lastreply' => '2024-06-02 09:00:00', 'name' => '', 'email' => ''],
            ['id' => 41, 'tid' => 'GST-000001', 'did' => 1, 'userid' => 0, 'title' => 'Pre-sales', 'message' => 'Hi', 'status' => 'Closed', 'urgency' => 'Low',
                'service' => '', 'date' => '2024-06-01', 'lastreply' => '2024-06-01', 'name' => 'Ravi Guest', 'email' => 'Ravi@Guest.in'],
            ['id' => 43, 'tid' => 'GST-000002', 'did' => 1, 'userid' => 0, 'title' => 'Wrote from my account email', 'message' => 'Hi again', 'status' => 'Closed', 'urgency' => 'Low',
                'service' => '', 'date' => '2024-06-03', 'lastreply' => '2024-06-03', 'name' => 'P', 'email' => 'PRIYA@example.in'],
        ]);
        $db->table('tblticketreplies')->insert([
            ['id' => 51, 'tid' => 40, 'userid' => 0, 'name' => '', 'admin' => 'Asha (Billing)', 'message' => 'Fixed it.', 'date' => '2024-06-02 09:00:00'],
        ]);
    }
}
