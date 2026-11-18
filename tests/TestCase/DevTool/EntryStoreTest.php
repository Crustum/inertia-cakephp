<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\Test\TestCase\DevTool;

use Cake\Core\Configure;
use Cake\Log\Log;
use Crustum\InertiaCakephp\DevTool\Data\IncomingEntry;
use Crustum\InertiaCakephp\DevTool\EntryStore;
use TestApp\Support\FailingEntriesRepository;
use TestApp\Support\SpyEntriesRepository;

/**
 * Entry store test.
 */
class EntryStoreTest extends DevToolTestCase
{
    /**
     * Flush persists the pending entry payload.
     *
     * @return void
     */
    public function testFlushPersistsThePendingEntryPayload(): void
    {
        $recorder = new EntryStore();
        $entry = new IncomingEntry();
        $entry->tabUuid = 'tab-a';
        $entry->component = 'Users/Index';

        $repo = new SpyEntriesRepository();

        $recorder->record($entry);
        $recorder->flush($repo);

        $this->assertCount(1, $repo->saved);
        $this->assertSame($entry->id, array_key_first($repo->saved));
        $this->assertSame('Users/Index', $repo->saved[$entry->id]['__meta']['component']);
    }

    /**
     * Flush without a pending entry leaves the repository unchanged.
     *
     * @return void
     */
    public function testFlushWithoutPendingEntryLeavesRepositoryUnchanged(): void
    {
        $recorder = new EntryStore();
        $repo = new SpyEntriesRepository();

        $recorder->flush($repo);

        $this->assertSame([], $repo->saved);
        $this->assertSame([], $repo->tabLimitCalls);
    }

    /**
     * Flush enforces the configured tab limit for tabbed entries.
     *
     * @return void
     */
    public function testFlushEnforcesTheConfiguredTabLimit(): void
    {
        Configure::write('InertiaCakephp.devtools.storage.limit', 12);

        $recorder = new EntryStore();
        $entry = new IncomingEntry();
        $entry->tabUuid = 'tab-a';

        $repo = new SpyEntriesRepository();

        $recorder->record($entry);
        $recorder->flush($repo);

        $this->assertSame([['tabUuid' => 'tab-a', 'limit' => 12]], $repo->tabLimitCalls);
    }

    /**
     * Flush skips tab limit enforcement for entries without tab id.
     *
     * @return void
     */
    public function testFlushSkipsTabLimitForEntriesWithoutTabId(): void
    {
        Configure::write('InertiaCakephp.devtools.storage.limit', 12);

        $recorder = new EntryStore();
        $repo = new SpyEntriesRepository();

        $recorder->record(new IncomingEntry());
        $recorder->flush($repo);

        $this->assertSame([], $repo->tabLimitCalls);
    }

    /**
     * Circuit breaker suppresses after a repository error.
     *
     * @return void
     */
    public function testCircuitBreakerSuppressesAfterRepositoryError(): void
    {
        Log::setConfig('devtools-test', ['className' => 'Array', 'levels' => ['warning']]);

        try {
            $recorder = new EntryStore();
            $failing = new FailingEntriesRepository();

            $recorder->record(new IncomingEntry());
            $recorder->flush($failing);

            $recorder->record(new IncomingEntry());
            $recorder->flush($failing);

            $this->assertSame(1, $failing->calls);
            $this->assertCount(1, Log::engine('devtools-test')->read());
        } finally {
            Log::drop('devtools-test');
        }
    }
}
