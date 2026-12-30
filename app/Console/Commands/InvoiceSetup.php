<?php

namespace App\Console\Commands;

use App\Rules\Gstin;
use App\Services\Brand\BrandService;
use App\Support\Audit;
use Illuminate\Console\Command;

/** Saves the seller details printed on invoices (same as Settings > Brand). They stay in the database, never in git. "|" starts a new line. */
class InvoiceSetup extends Command
{
    protected $signature = 'invoice:setup {--gst-name= : Company name on GST invoices} {--gst-address= : Address on GST invoices}
        {--gstin= : Our GSTIN} {--address= : Address on normal invoices}';

    protected $description = 'Save the company details printed on GST and normal invoices';

    public function handle(BrandService $brand): int
    {
        $lines = fn (?string $v) => implode("\n", array_filter(array_map('trim', explode('|', (string) $v))));
        $values = array_filter([
            'legal_name' => trim((string) $this->option('gst-name')),
            'address' => $lines($this->option('gst-address')),
            'gstin' => strtoupper(trim((string) $this->option('gstin'))),
            'invoice_address' => $lines($this->option('address')),
        ]);
        $check = validator($values, ['gstin' => ['nullable', new Gstin]]);
        if ($values === [] || $check->fails()) {
            $this->error($values === [] ? 'Nothing given. See: php artisan help invoice:setup' : $check->errors()->first());

            return self::FAILURE;
        }
        $brand->set($values);
        Audit::log('settings.invoice_seller', null, ['fields' => array_keys($values)]);
        foreach ($values as $key => $value) {
            $this->line(BrandService::FIELDS[$key][1].': '.str_replace("\n", ', ', $value));
        }
        $this->info('Saved. Invoices use these details from now on.');

        return self::SUCCESS;
    }
}
