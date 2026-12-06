# AmbitionHost.in

Native Laravel website, cart and (soon) billing portal for AmbitionHost. WHMCS is being retired.

- Project rules: [`CLAUDE.md`](CLAUDE.md)
- Progress & next step: [`PROGRESS.md`](PROGRESS.md)

## Setup

```bash
composer install && npm install
cp .env.example .env && php artisan key:generate
touch database/database.sqlite && php artisan migrate --seed
npm run build && php artisan serve
```

Run tests with `php artisan test`.
