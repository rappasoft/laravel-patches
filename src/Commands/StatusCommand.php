<?php

namespace Rappasoft\LaravelPatches\Commands;

use Illuminate\Console\Command;
use Rappasoft\LaravelPatches\Patcher;
use Rappasoft\LaravelPatches\Repository;

class StatusCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'patch:status
                {--pending : Show only pending patches}
                {--ran : Show only successfully applied patches}
                {--batch= : Filter by batch number}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Show the status of all patches';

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
     * Create a new command instance.
     */
    public function __construct(Patcher $patcher, Repository $repository)
    {
        parent::__construct();

        $this->patcher = $patcher;
        $this->repository = $repository;
    }

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        if ($problem = $this->patcher->patchesTableProblem()) {
            $this->error(__($problem));

            return 1;
        }

        $batch = $this->option('batch');
        if ($this->input->hasParameterOption('--batch') && ! filter_var($batch, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])) {
            $this->error('Provide a positive batch number.');

            return self::INVALID;
        }

        $files = $this->patcher->getPatchFiles($this->patcher->getPatchPaths());
        $headers = ['', 'Patch', 'Batch', 'Ran On', 'Time (ms)', 'Status'];
        $rows = [];
        $totals = ['success' => 0, 'failed' => 0, 'pending' => 0, 'rolled_back' => 0];

        foreach ($this->repository->statuses($files, $batch) as $patch) {
            $status = $patch['status'];
            if (($this->option('pending') && $status !== 'pending') || ($this->option('ran') && $status !== 'success')) {
                continue;
            }

            $totals[$status]++;
            [$icon, $label] = match ($status) {
                'success' => ['<fg=green>✓</>', '<fg=green>Success</>'],
                'failed' => ['<fg=red>✗</>', '<fg=red>Failed</>'],
                'rolled_back' => ['<fg=gray>↶</>', '<fg=gray>Rolled back</>'],
                default => ['<fg=yellow>⋯</>', '<fg=yellow>Pending</>'],
            };
            $rows[] = [
                $icon,
                $patch['name'],
                $patch['batch'] ?? '<fg=gray>Pending</>',
                $patch['ran_on'] ?? '-',
                $patch['execution_time_ms'] ?? '-',
                $label,
            ];
        }

        if (empty($rows)) {
            $this->info('No patches found matching the criteria.');

            return 0;
        }

        $this->table($headers, $rows);

        $this->newLine();
        $this->line("<info>Ran:</info> {$totals['success']}");
        $this->line("<comment>Pending:</comment> {$totals['pending']}");
        $this->line("<fg=red>Failed:</> {$totals['failed']}");
        if ($totals['rolled_back']) {
            $this->line("Rolled back: {$totals['rolled_back']}");
        }
        $this->line("Total: " . count($rows));

        return 0;
    }
}
