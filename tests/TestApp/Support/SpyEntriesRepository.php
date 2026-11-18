<?php
declare(strict_types=1);

namespace TestApp\Support;

use Crustum\InertiaCakephp\DevTool\EntriesRepository;

/**
 * In-memory spy over the entries repository.
 */
class SpyEntriesRepository extends EntriesRepository
{
    /**
     * Saved entries.
     *
     * @var array<string, array<string, mixed>>
     */
    public array $saved = [];

    /**
     * Tab limit calls.
     *
     * @var array<int, array{tabUuid: string, limit: int}>
     */
    public array $tabLimitCalls = [];

    /**
     * Create a new spy instance.
     */
    public function __construct()
    {
    }

    /**
     * Save an entry.
     *
     * @param string $id Entry id
     * @param array<string, mixed> $data Data
     * @return void
     */
    public function save(string $id, array $data): void
    {
        $this->saved[$id] = $data;
    }

    /**
     * Enforce the tab limit.
     *
     * @param string $tabUuid Tab UUID
     * @param int $limit Limit
     * @return void
     */
    public function enforceTabLimit(string $tabUuid, int $limit): void
    {
        $this->tabLimitCalls[] = ['tabUuid' => $tabUuid, 'limit' => $limit];
    }
}
