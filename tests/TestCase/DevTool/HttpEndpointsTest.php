<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\Test\TestCase\DevTool;

use Cake\Core\Configure;
use Cake\Http\Exception\NotFoundException;
use Cake\Http\ServerRequest;
use Crustum\InertiaCakephp\DevTool\EntriesReader;
use Crustum\InertiaCakephp\DevTool\Ulid;

/**
 * HTTP endpoints test.
 */
class HttpEndpointsTest extends DevToolTestCase
{
    /**
     * Set up config.
     *
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();

        Configure::write('InertiaCakephp.devtools.enabled', true);
        Configure::write('debug', true);
    }

    /**
     * Build an envelope.
     *
     * @param string $tab Tab
     * @param string|null $id Id
     * @param string|null $batch Batch
     * @return array<string, mixed>
     */
    protected function envelope(string $tab = 'tab-a', ?string $id = null, ?string $batch = null): array
    {
        $id ??= Ulid::generate();

        return [
            '__meta' => [
                'id' => $id,
                'tabUuid' => $tab,
                'batchId' => $batch,
                'timestamp' => '2026-05-12T10:00:00.000Z',
                'utime' => microtime(true),
                'method' => 'GET',
                'url' => 'http://app.test/',
                'component' => null,
                'requestType' => 'navigate',
                'status' => 200,
                'serverTimingMs' => 0.0,
            ],
            'http' => ['requestHeaders' => [], 'responseHeaders' => [], 'requestBody' => null, 'responseBody' => null],
            'props' => [],
            'propValues' => [],
            'route' => ['name' => null, 'uri' => '', 'action' => null],
        ];
    }

    /**
     * Create a request.
     *
     * @param string $url URL
     * @param array<string, string> $query Query
     * @return \Cake\Http\ServerRequest
     */
    protected function endpointRequest(string $url, array $query = []): ServerRequest
    {
        return new ServerRequest([
            'url' => $url,
            'environment' => ['REQUEST_METHOD' => 'GET'],
            'query' => $query,
        ]);
    }

    /**
     * Show returns the full entry or 404.
     *
     * @return void
     */
    public function testShowReturnsFullEntryOr404(): void
    {
        $entry = $this->envelope();
        $id = $entry['__meta']['id'];
        $this->repo->save($id, $entry);

        $reader = new EntriesReader($this->repo);

        $this->assertSame($id, $reader->show($id)['__meta']['id']);

        $this->expectException(NotFoundException::class);
        $reader->show(Ulid::generate());
    }

    /**
     * Show rejects non-entry ids before lookup.
     *
     * @return void
     */
    public function testShowRejectsNonEntryIdsBeforeLookup(): void
    {
        $reader = new EntriesReader($this->repo);

        $this->expectException(NotFoundException::class);
        $reader->show('../secret');
    }

    /**
     * Index filters by component, type, exclude, offset, and limit.
     *
     * @return void
     */
    public function testIndexFilters(): void
    {
        $ids = [];

        foreach (
            [
            ['component' => 'Users/Index', 'requestType' => 'navigate'],
            ['component' => 'Users/Index', 'requestType' => 'partial'],
            ['component' => 'Users/Index', 'requestType' => 'poll'],
            ['component' => 'Posts/Index', 'requestType' => 'navigate'],
            ] as $overrides
        ) {
            $id = Ulid::generate();
            $ids[] = $id;
            $meta = array_merge(['id' => $id], $overrides);
            $entry = $this->envelope();
            $entry['__meta'] = array_merge($entry['__meta'], $meta);
            $this->repo->save($id, $entry);
        }

        $reader = new EntriesReader($this->repo);

        $filtered = $reader->index($this->endpointRequest('/entries', ['component' => 'Users/Index']));
        $this->assertCount(3, $filtered);
        $this->assertContains('Users/Index', array_column($filtered, 'component'));
        $this->assertNotContains('Posts/Index', array_column($filtered, 'component'));

        $filtered = $reader->index($this->endpointRequest('/entries', ['type' => 'navigate,partial']));
        $this->assertCount(3, $filtered);
        $this->assertNotContains('poll', array_column($filtered, 'requestType'));

        $filtered = $reader->index($this->endpointRequest('/entries', ['exclude' => 'poll']));
        $this->assertCount(3, $filtered);
        $this->assertNotContains('poll', array_column($filtered, 'requestType'));

        $this->assertCount(2, $reader->index($this->endpointRequest('/entries', ['limit' => '2'])));
        $this->assertCount(2, $reader->index($this->endpointRequest('/entries', ['offset' => '1', 'limit' => '2'])));
    }
}
