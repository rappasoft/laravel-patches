<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;
use Rappasoft\LaravelPatches\Models\Patch;
use Rappasoft\LaravelPatches\Repository;

abstract class RecoveryFixture extends \Rappasoft\LaravelPatches\Patch
{
    public function up(): void
    {
        config(['recovery.ups' => [...config('recovery.ups', []), static::class]]);
        $this->log('Running ' . static::class);

        if (in_array(static::class, config('recovery.fail', []), true)) {
            throw new RuntimeException('Failed ' . static::class);
        }
    }

    public function down(): void
    {
        config(['recovery.downs' => [...config('recovery.downs', []), static::class]]);
    }
}

function writeRecoveryPatch(string $suffix): string
{
    $class = Str::studly($suffix);
    $name = '2027_01_01_000000_' . $suffix;
    file_put_contents(database_path("patches/{$name}.php"), "<?php class {$class} extends RecoveryFixture {}");

    return $name;
}

it('blocks silent retries and records a successful retry without erasing failed attempts', function () {
    $name = writeRecoveryPatch('first_retry');
    config(['recovery.fail' => ['FirstRetry']]);
    expect(fn () => Artisan::call('patch'))->toThrow('Failed FirstRetry');
    $first = Patch::first();
    $pending = writeRecoveryPatch('later_work');

    $this->artisan('patch --force')->expectsOutputToContain('--retry-failed')->assertFailed();
    $this->artisan('patch --retry-failed --dry-run')->expectsOutputToContain($name)
        ->doesntExpectOutputToContain($pending)->assertSuccessful();
    expect(config('recovery.ups'))->toBe(['FirstRetry'])
        ->and(Patch::count())->toBe(1);

    expect(fn () => Artisan::call('patch', ['--retry-failed' => true]))->toThrow('Failed FirstRetry');
    config(['recovery.fail' => []]);
    $this->artisan('patch --retry-failed')->assertSuccessful();
    $this->artisan('patch --retry-failed')->expectsOutputToContain('No patches to run')->assertSuccessful();

    expect(config('recovery.ups'))->toBe(['FirstRetry', 'FirstRetry', 'FirstRetry'])
        ->and(Patch::orderBy('id')->pluck('status')->all())->toBe(['failed', 'failed', 'success'])
        ->and(Patch::orderBy('id')->pluck('batch')->all())->toBe([1, 2, 3])
        ->and($first->fresh()->getAttributes())->toBe($first->getAttributes())
        ->and($first->log)->toBe(['Running FirstRetry'])
        ->and($first->error_message)->toBe('Failed FirstRetry')
        ->and($first->error_trace)->not->toBeEmpty();

    $this->artisan('patch:status')->expectsOutputToContain('Ran: 1')
        ->expectsOutputToContain('Failed: 0')->expectsOutputToContain('Pending: 1')->assertSuccessful();
    $this->artisan('patch:status --batch=1')->expectsOutputToContain('Failed: 1')
        ->doesntExpectOutputToContain($pending)->assertSuccessful();
    Artisan::call('patch:list', ['--status' => 'ran', '--json' => true]);
    $rows = json_decode(Artisan::output(), true);
    expect($rows)->toHaveCount(1)
        ->and($rows[0]['status'])->toBe('success')
        ->and($rows[0]['batch'])->toBe(3);
    Artisan::call('patch:list', ['--status' => 'failed', '--batch' => 2, '--json' => true]);
    $rows = json_decode(Artisan::output(), true);
    expect($rows)->toHaveCount(1)
        ->and($rows[0]['name'])->toBe($name)
        ->and($rows[0]['batch'])->toBe(2);

    $this->artisan('patch:rollback')->assertSuccessful();
    expect(config('recovery.downs'))->toBe(['FirstRetry'])
        ->and(Patch::orderBy('id')->pluck('status')->all())->toBe(['failed', 'failed', 'rolled_back'])
        ->and($first->fresh()->getAttributes())->toBe($first->getAttributes());
    $this->artisan('patch:rollback')->expectsOutputToContain('Nothing to rollback')->assertSuccessful();
    $this->artisan('patch:list --batch=3')->expectsOutputToContain('Rolled back')->assertSuccessful();
    $this->artisan('patch:status --pending')->expectsOutputToContain('Pending: 2')->assertSuccessful();
    $this->artisan('patch')->assertSuccessful();
    expect((new Repository())->getRan())->toBe([$name, $pending])
        ->and(Patch::where('status', 'failed')->count())->toBe(2);
});

it('rolls back only successful patches in a mixed batch, in reverse order', function () {
    writeRecoveryPatch('mixed_a');
    $failure = writeRecoveryPatch('mixed_b');
    writeRecoveryPatch('mixed_c');
    config(['laravel-patches.stop_on_error' => false, 'recovery.fail' => ['MixedB']]);

    $this->artisan('patch')->assertFailed();
    $this->artisan('patch:status --ran')->expectsOutputToContain('Ran: 2')
        ->doesntExpectOutputToContain($failure)->assertSuccessful();
    $this->artisan('patch:rollback')->assertSuccessful();
    expect(config('recovery.downs'))->toBe(['MixedC', 'MixedA'])
        ->and(Patch::sole()->patch)->toBe($failure)
        ->and(Patch::sole()->status)->toBe('failed');
    $this->artisan('patch:rollback')->assertFailed();
    expect(config('recovery.downs'))->toBe(['MixedC', 'MixedA']);
});

it('requires explicit selection to cross a failed-only batch', function () {
    writeRecoveryPatch('older_a');
    writeRecoveryPatch('older_b');
    $this->artisan('patch')->assertSuccessful();
    writeRecoveryPatch('recent_failure');
    config(['recovery.fail' => ['RecentFailure']]);
    expect(fn () => Artisan::call('patch'))->toThrow('Failed RecentFailure');

    $this->artisan('patch:rollback')->expectsOutputToContain('--last-successful')->assertFailed();
    expect(config('recovery.downs'))->toBeNull()
        ->and(Patch::count())->toBe(3);
    $this->artisan('patch:rollback --last-successful')->assertSuccessful();
    expect(config('recovery.downs'))->toBe(['OlderB', 'OlderA'])
        ->and(Patch::sole()->status)->toBe('failed');
});

it('counts only successful patches toward rollback steps and numbers each retry', function () {
    writeRecoveryPatch('stepped_a');
    writeRecoveryPatch('stepped_b');
    writeRecoveryPatch('stepped_c');
    writeRecoveryPatch('stepped_d');
    config(['laravel-patches.stop_on_error' => false, 'recovery.fail' => ['SteppedB', 'SteppedD']]);
    $this->artisan('patch --step')->assertFailed();
    $this->artisan('patch:rollback --step=2')->assertSuccessful();
    expect(config('recovery.downs'))->toBe(['SteppedC', 'SteppedA'])
        ->and(Patch::orderBy('id')->pluck('batch')->all())->toBe([2, 4]);

    config(['recovery.fail' => []]);
    $this->artisan('patch --retry-failed --step')->assertSuccessful();
    expect(Patch::orderBy('id')->pluck('batch')->all())->toBe([2, 4, 5, 6]);
    $this->artisan('patch:rollback')->assertSuccessful();
    $this->artisan('patch:rollback')->assertSuccessful();
    expect(config('recovery.downs'))->toBe(['SteppedC', 'SteppedA', 'SteppedD', 'SteppedB'])
        ->and((new Repository())->getFailed())->toBe([]);
});

it('validates every selected file before retry or rollback', function () {
    $repository = new Repository();
    $repository->log('2027_01_01_000000_absent', 1);
    $repository->log(writeRecoveryPatch('still_present'), 1);
    $this->artisan('patch:rollback')->expectsOutputToContain('Patch not found')->assertFailed();
    expect(config('recovery.downs'))->toBeNull()
        ->and(Patch::count())->toBe(2);

    $repository->log(writeRecoveryPatch('can_retry'), 2, status: 'failed');
    $repository->log('2027_01_01_000000_missing_retry', 2, status: 'failed');
    $this->artisan('patch --retry-failed')->expectsOutputToContain('missing_retry')->assertFailed();
    $this->artisan('patch:list --status=failed')->expectsOutputToContain('missing_retry')->assertSuccessful();
    expect(config('recovery.ups'))->toBeNull()
        ->and(Patch::count())->toBe(4);
});

it('rejects ambiguous rollback options without applying a default rollback', function () {
    writeRecoveryPatch('invalid_step');
    $this->artisan('patch')->assertSuccessful();
    foreach (['--step', '--step=0', '--step=-1', '--step=x', '--step=1 --last-successful'] as $options) {
        $this->artisan("patch:rollback {$options}")->assertExitCode(2);
    }
    expect(config('recovery.downs'))->toBeNull()
        ->and(Patch::sole()->status)->toBe('success');
});

it('does not load patch files when previewing a retry', function () {
    $name = '2027_01_01_000000_preview_only';
    (new Repository())->log($name, 1, status: 'failed');
    file_put_contents(database_path("patches/{$name}.php"), '<?php throw new Exception("unexpected file load");');

    $this->artisan('patch --retry-failed --dry-run')->expectsOutputToContain($name)->assertSuccessful();
    expect(Patch::sole()->status)->toBe('failed');
});

it('requires valid batch numbers for both metadata reports', function () {
    foreach (['patch:status', 'patch:list'] as $command) {
        $this->artisan($command . ' --batch=invalid')->assertExitCode(2);
        $this->artisan($command . ' --batch')->assertExitCode(2);
    }
});

it('checks that the metadata migration has run before using patch history', function () {
    (new AddMetadataToPatchesTable())->down();
    writeRecoveryPatch('incomplete_table');

    foreach (['patch', 'patch:rollback', 'patch:status', 'patch:list'] as $command) {
        $this->artisan($command)->expectsOutputToContain('metadata migration')->assertFailed();
    }
    expect(config('recovery.ups'))->toBeNull()
        ->and(Patch::count())->toBe(0);
});
