<?php
declare(strict_types=1);

namespace TestApp\Support;

use Crustum\InertiaCakephp\DevTool\EntriesRepository;
use RuntimeException;

/**
 * Failing entries repository stub.
 */
class FailingEntriesRepository extends EntriesRepository
{
    /**
     * Save call count.
     *
     * @var int
     */
    public int $calls = 0;

    /**
     * Create a new stub instance.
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
        $this->calls++;

        throw new RuntimeException('disk full');
    }
}
