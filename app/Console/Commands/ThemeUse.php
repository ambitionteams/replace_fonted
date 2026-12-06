<?php

namespace App\Console\Commands;

use App\Services\Brand\BrandService;
use App\Services\Brand\ThemeManager;
use App\Support\Audit;
use Illuminate\Console\Command;

/** Lists themes or activates one from the shell (recovery if a theme breaks the site): php artisan theme:use default */
class ThemeUse extends Command
{
    protected $signature = 'theme:use {slug? : Theme to activate; omit to list installed themes}';

    protected $description = 'List frontend themes or activate one';

    public function handle(ThemeManager $themes, BrandService $brand): int
    {
        $slug = $this->argument('slug');
        if (! $slug) {
            $this->table(['Slug', 'Name', 'Version', 'Source', 'Active'], array_map(fn ($t) => [
                $t['slug'], $t['name'], $t['version'], $t['source'], $t['slug'] === $themes->active() ? 'yes' : '',
            ], $themes->all()));

            return self::SUCCESS;
        }

        if (! $themes->exists($slug)) {
            $this->error("No theme called \"{$slug}\". Run php artisan theme:use to list them.");

            return self::FAILURE;
        }
        $brand->set(['theme' => $themes->find($slug)['slug']]);
        Audit::log('theme.activated', null, ['theme' => $slug, 'via' => 'cli']);
        $this->info("Activated {$slug}.");

        return self::SUCCESS;
    }
}
