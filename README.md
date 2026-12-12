[![Packagist Version](https://img.shields.io/packagist/v/faustoff/laravel-pm2-admin?style=for-the-badge)](https://packagist.org/packages/faustoff/laravel-pm2-admin)
[![Packagist Downloads](https://img.shields.io/packagist/dt/faustoff/laravel-pm2-admin?style=for-the-badge)](https://packagist.org/packages/faustoff/laravel-pm2-admin)
[![Packagist License](https://img.shields.io/packagist/l/faustoff/laravel-pm2-admin?style=for-the-badge)](https://github.com/faustoff/laravel-pm2-admin/blob/master/LICENSE)
[![GitHub Repo stars](https://img.shields.io/github/stars/faustoff/laravel-pm2-admin?style=for-the-badge)](https://github.com/faustoff/laravel-pm2-admin)

# laravel-pm2-admin

> Provides dashboard to manage PM2 applications such as start/restart/stop/list.

`composer require faustoff/laravel-pm2-admin`

Publish `assets`:

`php artisan vendor:publish --tag=pm2-admin-assets`

To auto update `assets` on package update add to `composer.json`:

```json
{
    "scripts": {
        "post-update-cmd": [
            "@php artisan vendor:publish --tag=pm2-admin-assets --ansi --force"
        ]
    }
}
```

Publish `config`:

`php artisan vendor:publish --tag=pm2-admin-config`

## Authorization

The PM2 Admin dashboard may be accessed via the `/pm2` route. By default, you will only be able to access this dashboard in the local environment. To access dashboard in the non-local environment you should define `viewPm2Admin` authorization gate in you application service provider, for example:

```php
use Faustoff\LaravelPm2Admin\Http\Middleware\Authorize;

public function boot()
{
    Gate::define(Authorize::ABILITY, function (?User $user) {
        return (bool) $user?->isAdmin;
    });
}
```

## API Server

You should run API server which will process API requests from PM2 Admin dashboard and forward directly to backend pm2 daemon. Example of `ecosystem.config.js`:

```js
module.exports = {
  apps: [
    // your another applications
    {
      name: 'pm2-admin',
      script: 'vendor/faustoff/laravel-pm2-admin/dist/index.js',
      instances: 1,
      exec_mode: 'fork',
    }
  ]
}
```

By default, your application will assume that the API server is accessible by the address `pm2:8000`. This setup corresponds to a situation where your application, API server, and the pm2 daemon are running inside a Docker environment. In this configuration, the pm2 daemon is running inside a Docker container named `pm2`.

You can override API server address which is used by your application to access API server by using `PM2_ADMIN_API_SERVER_ADDRESS` environment variable.

## Compatibility and tests

Supports Laravel 9–13. PHP 8.1 remains the package minimum; each Laravel release has its own PHP requirements.
The compatibility suite runs on PHP 8.3 with Laravel 12.77.0 and 13.46.0 using Orchestra Testbench and PHPUnit 12.5.8.

Run each supported CI target in a PHP 8.3 development environment:

```bash
composer update --with laravel/framework:12.77.0 --with phpunit/phpunit:12.5.8 --prefer-dist
composer test
composer update --with laravel/framework:13.46.0 --with phpunit/phpunit:12.5.8 --prefer-dist
composer test
```

Tests cover dashboard rendering, authorization, command validation and the HTTP proxy. All API responses are faked,
and unexpected outgoing HTTP requests are blocked. No PM2 daemon or external API server is needed.
