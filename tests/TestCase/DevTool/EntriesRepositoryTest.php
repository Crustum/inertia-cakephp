<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\Test\TestCase\DevTool;

use Crustum\InertiaCakephp\DevTool\EntriesRepository;
use Crustum\InertiaCakephp\DevTool\Ulid;
use InvalidArgumentException;

/**
 * Entries repository test.
 */
class EntriesRepositoryTest extends DevToolTestCase
{
    /**
     * Create a repository.
     *
     * @return \Crustum\InertiaCakephp\DevTool\EntriesRepository
     */
    protected function makeRepository(): EntriesRepository
    {
        return new EntriesRepository(
            path: $this->storagePath,
            autoPruneHours: 24,
        );
    }

    /**
     * Build an envelope.
     *
     * @param array<string, mixed> $metaOverrides Meta overrides
     * @return array<string, mixed>
     */
    protected function envelope(array $metaOverrides = []): array
    {
        $id = $metaOverrides['id'] ?? Ulid::generate();

        return [
            '__meta' => array_merge([
                'id' => $id,
                'tabUuid' => 'tab-a',
                'batchId' => null,
                'timestamp' => '2026-05-12T10:00:00.000Z',
                'utime' => microtime(true),
                'method' => 'GET',
                'url' => 'http://app.test/users',
                'component' => 'Users/Index',
                'requestType' => 'navigate',
                'status' => 200,
                'serverTimingMs' => 1.5,
            ], $metaOverrides),
            'http' => ['requestHeaders' => [], 'responseHeaders' => [], 'requestBody' => null, 'responseBody' => null],
            'props' => [],
            'propValues' => [],
            'route' => ['name' => null, 'uri' => '', 'action' => null],
        ];
    }

    /**
     * Save and get round trip.
     *
     * @return void
     */
    public function testSaveAndGetRoundTrip(): void
    {
        $repo = $this->makeRepository();
        $payload = $this->envelope();
        $id = $payload['__meta']['id'];

        $repo->save($id, $payload);

        $this->assertSame($payload, $repo->get($id));
    }

    /**
     * Get returns null for a missing entry.
     *
     * @return void
     */
    public function testGetReturnsNullForMissingEntry(): void
    {
        $this->assertNull($this->makeRepository()->get(Ulid::generate()));
    }

    /**
     * Save rejects invalid entry ids.
     *
     * @return void
     */
    public function testSaveRejectsInvalidEntryIds(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->makeRepository()->save('../secret', $this->envelope(['id' => '../secret']));
    }

    /**
     * Gitignore is written on first save.
     *
     * @return void
     */
    public function testGitignoreIsWrittenOnFirstSave(): void
    {
        $repo = $this->makeRepository();
        $payload = $this->envelope();

        $repo->save($payload['__meta']['id'], $payload);

        $gitignore = $this->storagePath . DIRECTORY_SEPARATOR . '.gitignore';

        $this->assertFileExists($gitignore);
        $this->assertSame("*\n", (string)file_get_contents($gitignore));
    }

    /**
     * Save updates the meta index.
     *
     * @return void
     */
    public function testSaveUpdatesMetaIndex(): void
    {
        $repo = $this->makeRepository();
        $payload = $this->envelope();

        $repo->save($payload['__meta']['id'], $payload);

        $metaPath = $this->storagePath . DIRECTORY_SEPARATOR . '_meta.json';

        $this->assertFileExists($metaPath);
        $index = json_decode((string)file_get_contents($metaPath), true);

        $this->assertIsArray($index);
        $this->assertSame($payload['__meta']['id'], $index[$payload['__meta']['id']]['id']);
        $this->assertSame($payload['__meta']['tabUuid'], $index[$payload['__meta']['id']]['tabUuid']);
    }

    /**
     * All rebuilds the index when corrupt.
     *
     * @return void
     */
    public function testAllRebuildsTheIndexWhenCorrupt(): void
    {
        $repo = $this->makeRepository();
        $payload = $this->envelope();
        $repo->save($payload['__meta']['id'], $payload);

        file_put_contents($this->storagePath . DIRECTORY_SEPARATOR . '_meta.json', '{ not valid json');

        $found = $repo->all();

        $this->assertCount(1, $found);
        $this->assertSame($payload['__meta']['id'], $found[0]['id']);
    }

    /**
     * A corrupt index does not drop prior entries on save.
     *
     * @return void
     */
    public function testCorruptIndexDoesNotDropPriorEntriesOnSave(): void
    {
        $repo = $this->makeRepository();
        $first = $this->envelope();
        $repo->save($first['__meta']['id'], $first);

        file_put_contents($this->storagePath . DIRECTORY_SEPARATOR . '_meta.json', 'garbage');

        $second = $this->envelope();
        $repo->save($second['__meta']['id'], $second);

        $ids = array_column($repo->all(), 'id');

        $this->assertContains($first['__meta']['id'], $ids);
        $this->assertContains($second['__meta']['id'], $ids);
    }

    /**
     * All returns entries sorted descending by id.
     *
     * @return void
     */
    public function testAllReturnsEntriesSortedDescendingById(): void
    {
        $repo = $this->makeRepository();

        $ids = [Ulid::generate(), Ulid::generate(), Ulid::generate()];
        sort($ids);

        foreach ($ids as $id) {
            $repo->save($id, $this->envelope(['id' => $id]));
        }

        $found = $repo->all();

        $this->assertSame(array_reverse($ids), array_column($found, 'id'));
    }

    /**
     * Enforce tab limit drops oldest entries.
     *
     * @return void
     */
    public function testEnforceTabLimitDropsOldestEntries(): void
    {
        $repo = $this->makeRepository();

        $ids = [];

        for ($i = 0; $i < 5; $i++) {
            $id = Ulid::generate();
            $ids[] = $id;
            $repo->save($id, $this->envelope(['id' => $id, 'tabUuid' => 'tab-a']));
        }

        sort($ids);

        $repo->enforceTabLimit('tab-a', 2);

        $remaining = array_column($repo->all(), 'id');
        sort($remaining);

        $this->assertSame(array_slice($ids, -2), $remaining);
    }

    /**
     * Prune drops entries older than the cutoff.
     *
     * @return void
     */
    public function testPruneDropsOldEntries(): void
    {
        $repo = $this->makeRepository();
        $old = $this->envelope(['utime' => microtime(true) - (48 * 3600)]);
        $fresh = $this->envelope();

        $repo->save($old['__meta']['id'], $old);
        $repo->save($fresh['__meta']['id'], $fresh);

        $repo->prune(24);

        $this->assertNull($repo->get($old['__meta']['id']));
        $this->assertNotNull($repo->get($fresh['__meta']['id']));
    }

    /**
     * Prune if due skips until the interval elapses.
     *
     * @return void
     */
    public function testPruneIfDueSkipsUntilIntervalElapses(): void
    {
        $repo = $this->makeRepository();
        $old = $this->envelope(['utime' => microtime(true) - (48 * 3600)]);

        $repo->save($old['__meta']['id'], $old);
        $repo->pruneIfDue();

        $this->assertNull($repo->get($old['__meta']['id']));

        $fresh = $this->envelope();
        $repo->save($fresh['__meta']['id'], $fresh);
        file_put_contents($this->storagePath . DIRECTORY_SEPARATOR . '_last_prune', (string)time(), LOCK_EX);
        $repo->pruneIfDue();

        $this->assertNotNull($repo->get($fresh['__meta']['id']));
    }
}
