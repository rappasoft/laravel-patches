<?php

namespace Rappasoft\LaravelPatches\Commands;

use Illuminate\Console\Command;
use Illuminate\Console\ConfirmableTrait;
use Illuminate\Contracts\Filesystem\FileNotFoundException;
use Rappasoft\LaravelPatches\Patcher;
use Rappasoft\LaravelPatches\Repository;

/**
 * Class RollbackCommand
 *
 * @package Rappasoft\LaravelPatches\Commands
 */
class RollbackCommand extends Command
{
    use ConfirmableTrait;

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'patch:rollback
                {--step= : Number of successful patches to revert across batches}
                {--last-successful : Roll back the latest batch with successful patches}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Roll back successfully applied patches from the last batch';

    /**
     * The patcher instance.
     *
     * @var Patcher
     */
    protected Patcher $patcher;

    /**
     * The repository instance.
     *
     * @var Repository
     */
    protected Repository $repository;

    /**
     * PatchCommand constructor.
     *
     * @param  Patcher  $patcher
     * @param  Repository  $repository
     */
    public function __construct(Patcher $patcher, Repository $repository)
    {
        parent::__construct();

        $this->patcher = $patcher;
        $this->repository = $repository;
    }

    /**
     * Execute the console command.
     *
     * @return int
     * @throws FileNotFoundException
     */
    public function handle(): int
    {
        if (! $this->confirmToProceed()) {
            return 1;
        }

        if ($problem = $this->patcher->patchesTableProblem()) {
            $this->error(__($problem));

            return self::FAILURE;
        }

        $step = $this->option('step');
        $lastSuccessful = $this->option('last-successful');
        $validStep = filter_var($step, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($this->input->hasParameterOption('--step') && ($lastSuccessful || ! $validStep)) {
            $this->error('Use a positive --step value or --last-successful, never both.');

            return self::INVALID;
        }

        $patches = match (true) {
            $step !== null => $this->repository->getPatches((int) $step),
            $lastSuccessful => $this->repository->getLastSuccessful(),
            default => $this->repository->getLast(),
        };

        if (! $patches) {
            if ($step === null && ! $lastSuccessful && $this->repository->getFailed()) {
                $this->warn('The latest batch has only failures. Use patch --retry-failed after review or patch:rollback --last-successful for earlier work.');

                return self::FAILURE;
            }

            $this->info('Nothing to rollback.');

            return self::SUCCESS;
        }

        $files = $this->patcher->getPatchFiles($this->patcher->getPatchPaths());
        $selected = [];
        foreach ($patches as $patch) {
            if (! isset($files[$patch->patch])) {
                $this->error("Patch not found: {$patch->patch}");

                return self::FAILURE;
            }

            $selected[$patch->patch] = $files[$patch->patch];
        }

        // Check the entire selection before making the first change.
        $this->patcher->requireFiles($selected);
        foreach ($patches as $patch) {
            $this->runDown($selected[$patch->patch], $patch);
        }

        return self::SUCCESS;
    }

    /**
     * Run the down method on the patch
     *
     * @param $file
     * @param  object  $patch
     */
    protected function runDown($file, object $patch): void
    {
        $instance = $this->patcher->resolve($name = $this->patcher->getPatchName($file));

        $this->line("<comment>Rolling back:</comment> {$name}");

        $result = $this->patcher->runPatch($instance, 'down', $name, $patch->batch);

        if ($result['exception']) {
            $this->error("Rollback failed: {$name} ({$result['exception']->getMessage()})");

            throw $result['exception'];
        }

        $runTime = number_format($result['executionTime'], 2);

        $this->repository->delete($patch);

        $this->line("<info>Rolled back:</info>  {$name} ({$runTime}ms)");
    }
}
