# Local Environment & Commands

- **Workspace:** `C:\xampp\htdocs\GW-CMS`
- **PHP:** XAMPP PHP (`C:\xampp\php\php.exe`, PHP 8.5)
- **Database:** Local XAMPP MySQL (`gateway_cms`) — isolated from `gateway_item_request` and `gateway_dealer_concern`.
- **Port:** `127.0.0.1:8007` (session cookie `gw_cms_session`, cache prefix `gw_cms_cache_`).

## Common Commands

```powershell
# Migrate & seed local MySQL database
php artisan migrate --seed

# Run PHPUnit suite (uses in-memory SQLite; MySQL is untouched)
php artisan test

# Check formatting with Laravel Pint
vendor\bin\pint --test

# Build frontend assets
npm run build

# Precompile Blade views & run local server
php artisan view:cache
php artisan serve --host=127.0.0.1 --port=8007
```

Run Laravel's scheduler in environments that deliver compliance notifications. Lease reminders are dispatched by the daily scheduler. DND document requests update when qualifying evidence changes, and the scheduler reconciles account or storage changes every five minutes. To run either reconciliation manually in a local environment, use `php artisan compliance:dispatch-lease-reminders` or `php artisan compliance:reconcile-dnd-file-requests`.
