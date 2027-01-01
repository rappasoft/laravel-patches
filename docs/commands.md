---
title: Commands
weight: 3
---

Laravel Patches provides several commands to manage your patches.

## Creating Patches

### make:patch

Create a new patch file:

```bash
php artisan make:patch patch_name
```

This creates a timestamped patch file in `database/patches`.

---

## Running Patches

### patch

Run pending patches after resolving any previous failures. The command exits with a nonzero code if any patch fails, including when `stop_on_error` is disabled.

```bash
php artisan patch
```

**Options:**

- `--force` - Force the operation to run in production
- `--step` - Run each patch in its own batch (allows individual rollback)
- `--dry-run` previews the selection without loading patch files
- `--retry-failed` retries only unresolved failures in filename order. Review all partial changes first. Use `--dry-run` to check the selection and `--step` to give each retry a separate batch. Use a separate `patch` command to apply new work.

**Examples:**

```bash
# Run in production
php artisan patch --force

# Run each patch in separate batches
php artisan patch --step

# Preview what would run
php artisan patch --dry-run
```

**Dry Run Mode:**

The `--dry-run` flag lets you safely preview which patches would execute without making any database changes:

```bash
php artisan patch --dry-run
```

Output example:
```
Dry run mode - No patches will be executed

Would run: 2024_01_01_000000_fix_user_data
Would run: 2024_01_02_000000_update_settings

Total patches: 2
```

---

## Rolling Back Patches

### patch:rollback

Roll back successful patches from the latest active batch in reverse order. Failed `up()` attempts never run `down()`. If the latest batch contains only unresolved failures, the command stops without touching earlier batches. Restore any missing files before retrying a rollback.

```bash
php artisan patch:rollback
```

**Options:**

- `--step=X` rolls back up to X successful patches across batches. Failures do not count toward this limit. X must be a positive integer.
- `--last-successful` selects the most recent batch with successfully applied patches, even across a failed-only batch. Choose this flag or `--step` for explicit rollback selection.

**Examples:**

```bash
# Rollback last batch
php artisan patch:rollback

# Rollback last 3 patches
php artisan patch:rollback --step=3

# Intentionally reach the most recent successful batch
php artisan patch:rollback --last-successful
```

---

## Viewing Patch Status

### patch:status

Each patch appears once with its latest status. The totals count distinct patch names matching the filters. `--batch=N` shows recorded attempts from that batch, including earlier failures after a successful retry.

```bash
php artisan patch:status
```

**Options:**

- `--pending` - Show only pending patches
- `--ran` - Show only successfully applied patches
- `--batch=N` - Filter by batch number

**Output Example:**

```
┌────────┬──────────────────────────────┬───────┬─────────────────────┬───────────┬─────────┐
│        │ Patch                        │ Batch │ Ran On              │ Time (ms) │ Status  │
├────────┼──────────────────────────────┼───────┼─────────────────────┼───────────┼─────────┤
│ ✓      │ 2024_01_01_fix_users         │ 1     │ 2024-01-15 10:30:00 │ 145       │ Success │
│ ✓      │ 2024_01_02_update_settings   │ 1     │ 2024-01-15 10:30:01 │ 89        │ Success │
│ ⋯      │ 2024_01_03_cleanup_data      │ Pending│ -                  │ -         │ Pending │
└────────┴──────────────────────────────┴───────┴─────────────────────┴───────────┴─────────┘

Ran: 2
Pending: 1
Failed: 0
Total: 3
```

**Examples:**

```bash
# Show only pending patches
php artisan patch:status --pending

# Show only successfully applied patches
php artisan patch:status --ran

# Show patches from batch 2
php artisan patch:status --batch=2
```

---

## Listing Patches

### patch:list

List all available patches with optional filtering:

```bash
php artisan patch:list
```

**Options:**

- `--status=STATUS` - Filter by status (`pending`, `success` or its alias `ran`, `failed`, or `rolled_back` with `--batch`)
- `--batch=N` - Filter by batch number
- `--json` - Output as JSON

**Examples:**

```bash
# List all patches
php artisan patch:list

# List only pending patches
php artisan patch:list --status=pending

# List patches from batch 1
php artisan patch:list --batch=1

# Output as JSON
php artisan patch:list --json
```

**JSON Output Example:**

```json
[
  {
    "name": "2024_01_01_fix_users",
    "status": "success",
    "batch": 1,
    "ran_on": "2024-01-15 10:30:00",
    "execution_time_ms": 145
  },
  {
    "name": "2024_01_02_update_settings",
    "status": "pending",
    "batch": null,
    "ran_on": null,
    "execution_time_ms": null
  }
]
```

---

## Command Summary

| Command | Description |
|---------|-------------|
| `make:patch` | Create a new patch file |
| `patch` | Run pending patches |
| `patch:rollback` | Rollback patches |
| `patch:status` | View patch status |
| `patch:list` | List all patches |

## Best Practices

1. **Always use `--dry-run` first** in production to preview changes
2. **Use `--step` mode** when testing new patches for easier rollback
3. **Check status regularly** with `patch:status` to monitor your patches
4. **Use descriptive names** when creating patches
5. **Test patches** in staging before running in production
