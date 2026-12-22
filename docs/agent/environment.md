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

GW-CMS sets `max_file_uploads` to at least 64 for its own `php artisan serve` process. Restart the development server after pulling this change. For Apache or PHP-FPM, set `max_file_uploads = 64` or higher in the site's PHP configuration. A Project Plan with two bidders, three SOAs, all five construction plans and the certificate can require 21 uploads in a single save. The total request still needs to fit within `post_max_size`.

Run Laravel's scheduler in environments that deliver compliance notifications. Lease reminders are dispatched by the daily scheduler. DND document requests update when qualifying evidence changes, and the scheduler reconciles account or storage changes every five minutes. To run either reconciliation manually in a local environment, use `php artisan compliance:dispatch-lease-reminders` or `php artisan compliance:reconcile-dnd-file-requests`.

Desktop notifications require the browser push migration and a secure site origin (HTTPS in production or a browser-trusted loopback origin in development). Generate a stable VAPID key pair with `Minishlink\WebPush\VAPID::createVapidKeys()` and store it in `CMS_PUSH_PUBLIC_KEY` and `CMS_PUSH_PRIVATE_KEY`. Set `CMS_PUSH_SUBJECT` to the deployment's operational contact, such as a `mailto:` address. Keep the private key in server configuration. With Laravel's scheduler running, `notifications:dispatch-desktop` checks for new unread notifications every minute.
