![Package Logo](https://banners.beyondco.de/Laravel%20Patches.png?theme=light&packageManager=composer+require&packageName=rappasoft%2Flaravel-patches&pattern=architect&style=style_1&description=Run+patches+migration+style+in+your+Laravel+applications.&md=1&showWatermark=0&fontSize=100px&images=puzzle)

[![Latest Version on Packagist](https://img.shields.io/packagist/v/rappasoft/laravel-patches.svg?style=flat-square)](https://packagist.org/packages/rappasoft/laravel-patches)
[![Styling](https://github.com/rappasoft/laravel-patches/actions/workflows/php-cs-fixer.yml/badge.svg)](https://github.com/rappasoft/laravel-patches/actions/workflows/php-cs-fixer.yml)
[![Tests](https://github.com/rappasoft/laravel-patches/actions/workflows/run-tests.yml/badge.svg)](https://github.com/rappasoft/laravel-patches/actions/workflows/run-tests.yml)
[![Total Downloads](https://img.shields.io/packagist/dt/rappasoft/laravel-patches.svg?style=flat-square)](https://packagist.org/packages/rappasoft/laravel-patches)

### Enjoying this package? [Buy me a beer 🍺](https://www.buymeacoffee.com/rappasoft)

This package generates patch files in the same fashion Laravel generates migrations. Each file is timestamped with an up and a down method and is associated with a batch. You may run or rollback patches with the commands below.

The package runs each patch's up and down methods in order, tracks execution metadata, and dispatches lifecycle events. Errors are logged, and database transactions can be enabled globally or per patch. Test patches and keep a backup plan when running them in production.

## Requirements

- PHP 8.2+
- Laravel 11.x - 13.x (Laravel 13 requires PHP 8.3+)

Use the latest patched release of [a supported Laravel version](https://laravel.com/docs/releases#support-policy) and [a supported PHP version](https://www.php.net/supported-versions.php) in production. The Composer range still accepts Laravel 11 and PHP 8.2 for existing applications. Both have reached end of life. CI tests Laravel 12 on PHP 8.2 through 8.5 and Laravel 13 on PHP 8.3 through 8.6 with Composer advisory checks enabled.

## Recovering a failed patch

Run `php artisan patch:list --status=failed` and inspect all failed attempts for partial changes. Correct the data or code and check that each patch can safely run again. Preview `php artisan patch --retry-failed --dry-run`, then run `php artisan patch --retry-failed`. Once all retries succeed, run `php artisan patch` for new work. Failed attempts remain in the database.

## Installation

You can install the package via composer:

```bash
composer require rappasoft/laravel-patches
```

Publish and run the migrations:

```bash
php artisan vendor:publish --provider="Rappasoft\LaravelPatches\LaravelPatchesServiceProvider" --tag="laravel-patches-migrations"
php artisan migrate
```

## Documentation and Usage Instructions

See the [documentation](https://rappasoft.com/docs/laravel-patches) for detailed installation and usage instructions.

## Testing

```bash
composer test
```

## Changelog

Please see [CHANGELOG](CHANGELOG.md) for more information on what has changed recently.

## Contributing

Please see [CONTRIBUTING](.github/CONTRIBUTING.md) for details.

## Security Vulnerabilities

Please review [our security policy](../../security/policy) on how to report security vulnerabilities.

## Credits

- [Anthony Rappa](https://github.com/rappasoft)
- [All Contributors](../../contributors)

## License

The MIT License (MIT). Please see [License File](LICENSE.md) for more information.
