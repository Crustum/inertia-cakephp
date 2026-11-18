<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\DevTool;

use Cake\Core\Configure;
use Cake\Log\Log;
use Crustum\InertiaCakephp\DevTool\Data\IncomingEntry;
use Throwable;

/**
 * Entry store.
 */
class EntryStore
{
    use RedactsSensitiveDataTrait;

    /**
     * Suppression window in seconds.
     *
     * @var int
     */
    protected const SUPPRESS_SECONDS = 30;

    /**
     * Suppression window end.
     *
     * @var float|null
     */
    protected static ?float $suppressedUntil = null;

    /**
     * Pending entry.
     *
     * @var \Crustum\InertiaCakephp\DevTool\Data\IncomingEntry|null
     */
    protected ?IncomingEntry $pending = null;

    /**
     * Record an entry.
     *
     * @param \Crustum\InertiaCakephp\DevTool\Data\IncomingEntry $entry Entry
     * @return void
     */
    public function record(IncomingEntry $entry): void
    {
        $this->pending = $entry;
    }

    /**
     * Get the pending entry.
     *
     * @return \Crustum\InertiaCakephp\DevTool\Data\IncomingEntry|null
     */
    public function current(): ?IncomingEntry
    {
        return $this->pending;
    }

    /**
     * Reset the pending entry.
     *
     * @return void
     */
    public function reset(): void
    {
        $this->pending = null;
    }

    /**
     * Flush the pending entry to the repository.
     *
     * @param \Crustum\InertiaCakephp\DevTool\EntriesRepository $repo Repository
     * @return void
     */
    public function flush(EntriesRepository $repo): void
    {
        $entry = $this->pending;

        if (!$entry instanceof IncomingEntry) {
            return;
        }

        $this->pending = null;

        if (static::$suppressedUntil !== null && microtime(true) < static::$suppressedUntil) {
            return;
        }

        try {
            $repo->save($entry->id, $this->redactSensitiveStoragePayload($entry->toArray()));

            $limit = (int)Configure::read('InertiaCakephp.devtools.storage.limit', 100);

            if ($entry->tabUuid !== null && $limit > 0) {
                $repo->enforceTabLimit($entry->tabUuid, $limit);
            }

            static::$suppressedUntil = null;
        } catch (Throwable $throwable) {
            if (static::$suppressedUntil === null) {
                Log::warning('Inertia DevTools: failed to persist entry: ' . $throwable->getMessage());
            }

            static::$suppressedUntil = microtime(true) + self::SUPPRESS_SECONDS;
        }
    }

    /**
     * Reset the circuit breaker.
     *
     * @return void
     */
    public static function resetCircuitBreaker(): void
    {
        static::$suppressedUntil = null;
    }
}
