<?php

namespace Rappasoft\LaravelPatches\Commands;

use Illuminate\Console\Command;
use Rappasoft\LaravelPatches\Patcher;
use Rappasoft\LaravelPatches\Repository;

class ListCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'patch:list
                {--status= : Filter by status (pending|success|ran|failed|rolled_back)}
                {--batch= : Filter by batch number}
                {--json : Output as JSON}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'List all available patches';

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
        $filter = $this->option('status');
        $filter = $filter === 'ran' ? 'success' : $filter;

        $patches = [];
        foreach ($this->repository->statuses($files, $batch) as $patch) {
            if ($filter === null || $patch['status'] === $filter) {
                $patches[] = $patch;
            }
        }

        if (empty($patches)) {
            if ($this->option('json')) {
                $this->line(json_encode([], JSON_PRETTY_PRINT));
            } else {
                $this->info('No patches found matching the criteria.');
            }

            return 0;
        }

        // Output as JSON
        if ($this->option('json')) {
            $this->line(json_encode($patches, JSON_PRETTY_PRINT));

            return 0;
        }

        // Output as table
        $headers = ['Patch', 'Status', 'Batch', 'Ran On', 'Time (ms)'];
        $rows = [];

        foreach ($patches as $patch) {
            $status = match ($patch['status']) {
                'success' => '<fg=green>Success</>',
                'failed' => '<fg=red>Failed</>',
                'rolled_back' => '<fg=gray>Rolled back</>',
                default => '<fg=yellow>Pending</>',
            };

            $rows[] = [
                $patch['name'],
                $status,
                $patch['batch'] ?? '<fg=gray>-</>',
                $patch['ran_on'] ?? '-',
                $patch['execution_time_ms'] ?? '-',
            ];
        }

        $this->table($headers, $rows);

        $this->newLine();
        $this->info('Total patches: ' . count($patches));

        return 0;
    }
}
