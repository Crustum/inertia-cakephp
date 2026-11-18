<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\Test\TestCase\DevTool;

use Cake\Core\Configure;
use Cake\Http\Response;
use Cake\Http\ServerRequest;
use Crustum\InertiaCakephp\DevTool\DevTool;
use Crustum\InertiaCakephp\DevTool\EntriesRepository;
use Crustum\InertiaCakephp\DevTool\EntryStore;
use Crustum\InertiaCakephp\DevTool\IncomingEntryBuilder;
use Crustum\InertiaCakephp\DevTool\PropClassifier;
use Crustum\InertiaCakephp\DevTool\RequestRecorder;
use Crustum\InertiaCakephp\DevTool\SourceLocator;
use Crustum\InertiaCakephp\Middleware\InertiaMiddleware;
use Crustum\InertiaCakephp\Test\TestCase\InertiaTestCase;
use FilesystemIterator;
use TestApp\Support\CallableHandler;

/**
 * Base test case for DevTool tests.
 */
abstract class DevToolTestCase extends InertiaTestCase
{
    /**
     * Entries repository.
     *
     * @var \Crustum\InertiaCakephp\DevTool\EntriesRepository
     */
    protected EntriesRepository $repo;

    /**
     * Storage path.
     *
     * @var string
     */
    protected string $storagePath;

    /**
     * Entry store.
     *
     * @var \Crustum\InertiaCakephp\DevTool\EntryStore
     */
    protected EntryStore $store;

    /**
     * Request recorder.
     *
     * @var \Crustum\InertiaCakephp\DevTool\RequestRecorder
     */
    protected RequestRecorder $recorder;

    /**
     * Set up the repository.
     *
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->storagePath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'inertia-devtools-' . bin2hex(random_bytes(8));
        $this->repo = new EntriesRepository(path: $this->storagePath, autoPruneHours: 24);

        EntryStore::resetCircuitBreaker();

        $this->store = new EntryStore();
        $this->recorder = new RequestRecorder(
            new SourceLocator(),
            new PropClassifier(),
            new IncomingEntryBuilder(new SourceLocator()),
            $this->store,
        );
        DevTool::setRecorder($this->recorder);
        $this->recorder->setRepository($this->repo);

        Configure::write('InertiaCakephp.devtools.redact.keys', [
            'password',
            'password_confirmation',
            'current_password',
            'token',
            '_token',
            'access_token',
            'refresh_token',
            'secret',
            'client_secret',
            'api_key',
        ]);
        Configure::write('InertiaCakephp.devtools.redact.headers', [
            'cookie',
            'set-cookie',
            'authorization',
            'proxy-authorization',
            'x-xsrf-token',
            'x-csrf-token',
        ]);
    }

    /**
     * Reset devtools state.
     *
     * @return void
     */
    protected function tearDown(): void
    {
        $this->removeDirectory($this->storagePath);
        DevTool::setRecorder(null);
        Configure::delete('InertiaCakephp.devtools');
        EntryStore::resetCircuitBreaker();

        parent::tearDown();
    }

    /**
     * Recorded entry metadata, newest first.
     *
     * @return array<int, array<string, mixed>>
     */
    protected function recordedEntries(): array
    {
        return $this->repo->all();
    }

    /**
     * The full payload of the most recently recorded entry.
     *
     * @return array<string, mixed>|null
     */
    protected function latestRecordedEntry(): ?array
    {
        $metas = $this->recordedEntries();

        return $metas === [] ? null : $this->repo->get($metas[0]['id']);
    }

    /**
     * Run the middleware.
     *
     * @param \Crustum\InertiaCakephp\Middleware\InertiaMiddleware $middleware Middleware
     * @param \Cake\Http\ServerRequest $request Request
     * @param callable $handler Handler
     * @return \Cake\Http\Response
     */
    protected function runMiddleware(InertiaMiddleware $middleware, ServerRequest $request, callable $handler): Response
    {
        $response = $middleware->process($request, new CallableHandler($handler));
        assert($response instanceof Response);

        return $response;
    }

    /**
     * Flush the entry store.
     *
     * @return void
     */
    protected function flushStore(): void
    {
        $this->store->flush($this->repo);
    }

    /**
     * Flush and return the latest recorded entry.
     *
     * @return array<string, mixed>|null
     */
    protected function lastSavedEntry(): ?array
    {
        $this->flushStore();

        return $this->latestRecordedEntry();
    }

    /**
     * Remove a directory recursively.
     *
     * @param string $path Path
     * @return void
     */
    protected function removeDirectory(string $path): void
    {
        if (!is_dir($path)) {
            return;
        }

        foreach (new FilesystemIterator($path, FilesystemIterator::SKIP_DOTS) as $item) {
            if ($item->isDir()) {
                $this->removeDirectory($item->getPathname());
            } elseif (is_file($item->getPathname())) {
                unlink($item->getPathname());
            }
        }

        if (is_dir($path)) {
            rmdir($path);
        }
    }
}
