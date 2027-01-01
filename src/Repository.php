<?php

namespace Rappasoft\LaravelPatches;

use Illuminate\Database\Eloquent\Builder;
use Rappasoft\LaravelPatches\Models\Patch;

/**
 * Class Repository
 *
 * @package Rappasoft\LaravelPatches
 */
class Repository
{
    /**
     * Each retry appends a new attempt. Select the latest before filtering
     * by status so a previous failure cannot shadow a successful retry.
     */
    private function latestAttempts(?int $batch = null): Builder
    {
        $ids = Patch::selectRaw('MAX(id)')->groupBy('patch');

        if ($batch !== null) {
            $ids->where('batch', $batch);
        }

        return Patch::whereIn('id', $ids);
    }

    public function getPatches(int $steps): array
    {
        return $this->latestAttempts()->where('status', 'success')
            ->orderByDesc('batch')->orderByDesc('patch')
            ->take($steps)->get()->all();
    }

    public function getRan(): array
    {
        return $this->latestAttempts()->where('status', 'success')
            ->orderBy('batch')->orderBy('patch')->pluck('patch')->all();
    }

    public function getFailed(): array
    {
        return $this->latestAttempts()->where('status', 'failed')
            ->orderBy('patch')->pluck('patch')->all();
    }

    /**
     * An unresolved, failed-only batch must not implicitly roll back older work.
     */
    public function getLast(): array
    {
        $batch = $this->latestAttempts()->whereIn('status', ['success', 'failed'])->max('batch');

        return $this->successfulInBatch($batch);
    }

    public function getLastSuccessful(): array
    {
        $batch = $this->latestAttempts()->where('status', 'success')->max('batch');

        return $this->successfulInBatch($batch);
    }

    private function successfulInBatch(?int $batch): array
    {
        if ($batch === null) {
            return [];
        }

        return $this->latestAttempts()->where('batch', $batch)->where('status', 'success')
            ->orderByDesc('patch')->get()->all();
    }

    /**
     * Share a single view of execution metadata across both reporting commands.
     * A batch filter shows the recorded attempt even after a later retry.
     */
    public function statuses(array $files, ?int $batch = null): array
    {
        $records = $this->latestAttempts($batch)
            ->get(['patch', 'status', 'batch', 'ran_on', 'execution_time_ms'])->keyBy('patch');
        $names = $records->keys();

        if ($batch === null) {
            $names = $names->merge(array_keys($files))->unique();
        }

        $rows = [];
        foreach ($names->sort() as $name) {
            $record = $records->get($name);
            if ($batch === null && $record?->status === 'rolled_back') {
                if (! isset($files[$name])) {
                    continue;
                }

                $record = null;
            }

            $rows[] = [
                'name' => $name,
                'status' => $record?->status ?? 'pending',
                'batch' => $record?->batch,
                'ran_on' => $record?->ran_on?->toDateTimeString(),
                'execution_time_ms' => $record?->execution_time_ms,
            ];
        }

        return $rows;
    }

    /**
     * Log that a patch was run.
     *
     * @param  string  $file
     * @param  int  $batch
     * @param  array  $log
     * @param  int|null  $executionTime
     * @param  float|null  $memoryUsed
     * @param  string|null  $executedBy
     * @param  string|null  $environment
     * @param  string  $status
     * @param  string|null  $errorMessage
     * @param  string|null  $errorTrace
     *
     * @return void
     */
    public function log(
        string $file,
        int $batch,
        array $log = [],
        ?int $executionTime = null,
        ?float $memoryUsed = null,
        ?string $executedBy = null,
        ?string $environment = null,
        string $status = 'success',
        ?string $errorMessage = null,
        ?string $errorTrace = null
    ): void {
        $data = [
            'patch' => $file,
            'batch' => $batch,
            'log' => $log,
            'ran_on' => now(),
            'status' => $status,
        ];

        if (config('laravel-patches.track_metadata', true)) {
            $data['execution_time_ms'] = $executionTime;
            $data['environment'] = $environment ?? app()->environment();
        }

        if (config('laravel-patches.track_memory', true)) {
            $data['memory_used_mb'] = $memoryUsed;
        }

        if (config('laravel-patches.track_user', true)) {
            $data['executed_by'] = $executedBy ?? $this->getCurrentUser();
        }

        if (config('laravel-patches.log_errors', true) && $status === 'failed') {
            $data['error_message'] = $errorMessage;
            $data['error_trace'] = $errorTrace;
        }

        Patch::create($data);
    }

    /**
     * Get the current user executing the patch.
     *
     * @return string
     */
    protected function getCurrentUser(): string
    {
        if (app()->runningInConsole()) {
            return get_current_user() . '@' . gethostname();
        }

        return auth()->check() ? auth()->user()->email ?? auth()->id() : 'guest';
    }

    /**
     * Delete a patch from the database
     *
     * @param  object  $patch
     */
    public function delete(object $patch): void
    {
        $record = Patch::where('patch', $patch->patch)->where('status', 'success');
        if (isset($patch->id)) {
            $record->whereKey($patch->id);
        }

        // Keep a marker after rolling back a retry. Deleting it would make a
        // previous failure look unresolved. Never erase its log or exception.
        if (Patch::where('patch', $patch->patch)->where('status', 'failed')->exists()) {
            $record->update(['status' => 'rolled_back']);

            return;
        }

        $record->delete();
    }

    /**
     * Get the next patch batch number to use
     *
     * @return int
     */
    public function getNextBatchNumber(): int
    {
        return $this->getLastBatchNumber() + 1;
    }

    /**
     * Get the last patch batch number.
     *
     * @return int
     */
    public function getLastBatchNumber(): ?int
    {
        return Patch::max('batch');
    }
}
