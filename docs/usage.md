---
title: Usage
weight: 7
---

## Making Patches

```bash
php artisan make:patch patch_1_0_0
```

This created a timestamped patch file under database/patches.

## Running Patches

To run all available patches:

```bash
php artisan patch
```

To run each available patch in its own batch:

```bash
php artisan patch --step
```

To force the patches to run in production (deploy scripts, etc.):

```bash
php artisan patch --force
```

## Recovering a failure

A failed `up()` blocks subsequent `patch` runs. Check `php artisan patch:list --status=failed`, repair any partial changes and verify that every failed patch is safe to repeat.

```bash
php artisan patch --retry-failed --dry-run
php artisan patch --retry-failed
php artisan patch
```

The last command applies any remaining new patches. Earlier failures stay in the execution history.

## Rolling Back Patches

To roll back successful patches in the last active batch, run the following command. A failed-only batch stops rollback. To deliberately reach the latest batch with successful patches, use `php artisan patch:rollback --last-successful`.

```bash
php artisan patch:rollback
```

To roll back up to X successful patches across batches, supply a positive integer.

```bash
php artisan patch:rollback --step=X
```

## Patch File Helpers

You may use the following helper commands from your patch files:

Log a line to the patches log column (up method only):

```php
$this->log('10 users modified');
```

Call an Artisan command with options:

```php
$this->call($command, $parameters);
```

Call a seeder by class name:

```php
$this->seed($class);
```

Truncate a table by name:

```php
$this->truncate($table);
```
*Note: Does not disable foreign key checks.*
