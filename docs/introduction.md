---
title: Introduction
weight: 1
---

<section class="article_badges">
    <a href="https://packagist.org/packages/rappasoft/laravel-patches"><img src="https://img.shields.io/packagist/v/rappasoft/laravel-patches.svg?style=flat-square" alt="Latest Version on Packagist"></a>
    <a href="https://github.com/rappasoft/laravel-patches/actions/workflows/php-cs-fixer.yml"><img src="https://github.com/rappasoft/laravel-patches/actions/workflows/php-cs-fixer.yml/badge.svg" alt="Styling"></a>
    <a href="https://github.com/rappasoft/laravel-patches/actions/workflows/run-tests.yml"><img src="https://github.com/rappasoft/laravel-patches/actions/workflows/run-tests.yml/badge.svg" alt="Tests"></a>
    <a href="https://packagist.org/packages/rappasoft/laravel-patches"><img src="https://img.shields.io/packagist/dt/rappasoft/laravel-patches.svg?style=flat-square" alt="Total Downloads"></a>
</section>

This package generates patch files in the same fashion Laravel generates migrations. Each file is timestamped with an up and a down method and is associated with a batch. You may run or rollback patches with the commands below.

## Features

- **Migration-style patches** with `up()` and `down()` methods
- **Batch tracking** for organized rollbacks
- **Comprehensive metadata** tracking (execution time, memory, user, environment)
- **Event system** for monitoring and custom workflows
- **Transaction support** for atomic operations
- **Error handling** with detailed logging and recovery options
- **Multiple commands** for managing patches (`status`, `list`, `dry-run`)
- **Laravel 11, 12 & 13 compatible**

## Requirements

- PHP 8.2+
- Laravel 11.x - 13.x (Laravel 13 requires PHP 8.3+)

Use the latest patched release of [a supported Laravel version](https://laravel.com/docs/releases#support-policy) and [a supported PHP version](https://www.php.net/supported-versions.php) in production. The Composer range still accepts Laravel 11 and PHP 8.2 for existing applications. Both have reached end of life. CI tests Laravel 12 on PHP 8.2 through 8.5 and Laravel 13 on PHP 8.3 through 8.6 with Composer advisory checks enabled.

## Recovering a failed patch

Run `php artisan patch:list --status=failed` and inspect all failed attempts for partial changes. Correct the data or code and check that each patch can safely run again. Preview `php artisan patch --retry-failed --dry-run`, then run `php artisan patch --retry-failed`. Once all retries succeed, run `php artisan patch` for new work. Failed attempts remain in the database.
