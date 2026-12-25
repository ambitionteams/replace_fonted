<?php

namespace App\Console\Commands;

use App\Models\SiteSetting;
use App\Services\Brand\BrandService;
use App\Services\Usdt\UsdtAddress;
use App\Services\Usdt\UsdtChain;
use App\Support\Audit;
use Illuminate\Console\Command;

/** The same as Payment gateways > USDT, from the shell: the addresses go into the database, never into the code or git. */
class UsdtSetup extends Command
{
    protected $signature = 'usdt:setup {addresses* : Your receiving addresses: TRC20 (T…) and / or BEP20 (0x…)}';

    protected $description = 'Save the USDT receiving addresses, switch USDT on and test the connection';

    public function handle(BrandService $brand): int
    {
        $save = [];
        foreach ($this->argument('addresses') as $address) {
            $network = str_starts_with($address, 'T') ? 'trc20' : 'bep20';
            if (! UsdtAddress::valid($network, $address)) {
                $this->error("{$address} is not a valid ".config("usdt.networks.{$network}.name").' address. Nothing was saved.');

                return self::FAILURE;
            }
            $save[$network] = $address;
        }

        foreach ($save as $network => $address) {
            $before = (string) ($brand->saved()["pg_usdt_{$network}"] ?? '');
            SiteSetting::updateOrCreate(['key' => "pg_usdt_{$network}"], ['value' => $address]);
            if ($before !== $address) {
                Audit::log('settings.usdt_address_changed', null, ['network' => $network, 'from' => $before, 'to' => $address]);
            }
            $this->line(config("usdt.networks.{$network}.name").": {$address}");
        }
        SiteSetting::updateOrCreate(['key' => 'pg_usdt_enabled'], ['value' => '1']);
        $brand->flush();
        $this->info('Saved. USDT is on.');

        $test = app(UsdtChain::class)->test();
        $test['ok'] ? $this->info($test['message']) : $this->warn($test['message']);

        return self::SUCCESS;
    }
}
