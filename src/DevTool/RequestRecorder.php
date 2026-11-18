<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\DevTool;

use Cake\Core\Configure;
use Cake\Http\Response;
use Cake\Http\ServerRequest;
use Cake\Routing\Router;
use Closure;
use Crustum\InertiaCakephp\Page\Page;
use Crustum\InertiaCakephp\Support\Header;
use ReflectionMethod;
use Throwable;

/**
 * Request recorder.
 *
 * Records the Inertia request lifecycle for the devtools extension.
 */
class RequestRecorder
{
    /**
     * Share sources by prop key.
     *
     * @var array<string, array{file: string, line: int}>
     */
    protected array $shareSources = [];

    /**
     * Active collector.
     *
     * @var \Crustum\InertiaCakephp\DevTool\Collector|null
     */
    protected ?Collector $collector = null;

    /**
     * Start timestamp.
     *
     * @var int|null
     */
    protected ?int $startTime = null;

    /**
     * Collector payload.
     *
     * @var array<string, mixed>|null
     */
    protected ?array $payload = null;

    /**
     * Entries repository for auto-flush.
     *
     * @var \Crustum\InertiaCakephp\DevTool\EntriesRepository|null
     */
    protected ?EntriesRepository $repository = null;

    /**
     * Create a new recorder instance.
     *
     * @param \Crustum\InertiaCakephp\DevTool\SourceLocator|null $sourceLocator Source locator
     * @param \Crustum\InertiaCakephp\DevTool\PropClassifier|null $classifier Prop classifier
     * @param \Crustum\InertiaCakephp\DevTool\IncomingEntryBuilder|null $builder Entry builder
     * @param \Crustum\InertiaCakephp\DevTool\EntryStore|null $store Entry store
     */
    public function __construct(
        protected ?SourceLocator $sourceLocator = null,
        protected ?PropClassifier $classifier = null,
        protected ?IncomingEntryBuilder $builder = null,
        protected ?EntryStore $store = null,
    ) {
    }

    /**
     * Get the source locator.
     *
     * @return \Crustum\InertiaCakephp\DevTool\SourceLocator
     */
    protected function locator(): SourceLocator
    {
        return $this->sourceLocator ??= new SourceLocator();
    }

    /**
     * Get the prop classifier.
     *
     * @return \Crustum\InertiaCakephp\DevTool\PropClassifier
     */
    protected function classifier(): PropClassifier
    {
        return $this->classifier ??= new PropClassifier();
    }

    /**
     * Get the entry builder.
     *
     * @return \Crustum\InertiaCakephp\DevTool\IncomingEntryBuilder
     */
    protected function builder(): IncomingEntryBuilder
    {
        return $this->builder ??= new IncomingEntryBuilder($this->locator());
    }

    /**
     * Get the entry store.
     *
     * @return \Crustum\InertiaCakephp\DevTool\EntryStore|null
     */
    protected function store(): ?EntryStore
    {
        return $this->store;
    }

    /**
     * Set the entries repository for auto-flush.
     *
     * @param \Crustum\InertiaCakephp\DevTool\EntriesRepository|null $repository Repository
     * @return void
     */
    public function setRepository(?EntriesRepository $repository): void
    {
        $this->repository = $repository;
    }

    /**
     * Get the entries repository.
     *
     * @return \Crustum\InertiaCakephp\DevTool\EntriesRepository|null
     */
    protected function repository(): ?EntriesRepository
    {
        return $this->repository;
    }

    /**
     * Mark the request start.
    {
        return $this->repository;
    }

    /**
     * Mark the request start.
     *
     * @param \Cake\Http\ServerRequest $request Current request
     * @return void
     */
    public function requestStarted(ServerRequest $request): void
    {
        if (!DevTool::enabled()) {
            return;
        }

        $this->startTime = hrtime(true);
    }

    /**
     * Get the start time.
     *
     * @return int|null
     */
    public function startTime(): ?int
    {
        return $this->startTime;
    }

    /**
     * Scan the share method source to resolve per-key line numbers.
     *
     * @param object $middleware Middleware
     * @param array<string, mixed> $shared Shared props
     * @return void
     */
    public function sharedPropsResolved(object $middleware, array $shared): void
    {
        if (!DevTool::enabled()) {
            return;
        }

        if (!method_exists($middleware, 'share')) {
            return;
        }

        $reflection = new ReflectionMethod($middleware, 'share');
        $locator = $this->locator();
        $fallback = $locator->shareSourceFallback($reflection);

        if ($fallback === null) {
            return;
        }

        foreach (array_keys($shared) as $key) {
            $key = (string)$key;

            $this->setShareSource([$key], $locator->resolveShareSource($reflection, $key) ?? $fallback);
        }
    }

    /**
     * Capture the call site of a share call.
     *
     * @param array<int, array-key> $keys Keys
     * @return void
     */
    public function propsShared(array $keys): void
    {
        if (!DevTool::enabled()) {
            return;
        }

        $locator = $this->locator();
        $source = $locator->captureCallerSource();

        if ($source === null) {
            return;
        }

        foreach ($keys as $key) {
            $key = (string)$key;

            $this->shareSources[$key] = [
                'file' => $source['file'],
                'line' => $locator->findPropKeyLine($source['file'], $source['line'], $key) ?? $source['line'],
            ];
        }
    }

    /**
     * Start collecting for a page render.
     *
     * @param string $component Component name
     * @param \Crustum\InertiaCakephp\Page\Page $page Page
     * @param array<array-key, mixed> $sharedProps Shared props
     * @return void
     */
    public function pageRendering(string $component, Page $page, array $sharedProps): void
    {
        if (!DevTool::enabled()) {
            return;
        }

        $locator = $this->locator();
        $renderSource = $locator->captureCallerSource();
        $collector = new Collector($component, $locator);

        if ($renderSource !== null) {
            $collector->setRenderSource($renderSource['file'], $renderSource['line']);
        }

        $collector->setShareSources($this->shareSources);
        $collector->setSharedKeys($this->topLevelSharedKeys($sharedProps));

        $this->collector = $collector;
    }

    /**
     * Record a resolved prop.
     *
     * @param string $path Prop path
     * @param mixed $prop Prop
     * @return void
     */
    public function propResolved(string $path, mixed $prop): void
    {
        $this->recordProp($path, $prop);
    }

    /**
     * Record a rescued deferred prop.
     *
     * @param string $path Prop path
     * @param mixed $prop Prop
     * @return void
     */
    public function propRescued(string $path, mixed $prop): void
    {
        $this->recordProp($path, $prop, rescued: true);
    }

    /**
     * Record a prop.
     *
     * @param string $path Prop path
     * @param mixed $prop Prop
     * @param bool $rescued Rescued
     * @return void
     */
    protected function recordProp(string $path, mixed $prop, bool $rescued = false): void
    {
        if (!$this->collector instanceof Collector) {
            return;
        }

        $meta = $this->classifier()->classifyResolved($path, $prop, $this->currentRequest());

        $this->collector->addProp(
            $path,
            $meta['inertiaType'],
            $meta['deferGroup'],
            $meta['reset'],
            $meta['once'],
            $meta['live'],
            $meta['mergeDirection'],
            $meta['deepMerge'],
            rescued: $rescued,
        );
    }

    /**
     * Get the current request for classification.
     *
     * @return \Cake\Http\ServerRequest
     */
    protected function currentRequest(): ServerRequest
    {
        return Router::getRequest() ?? new ServerRequest();
    }

    /**
     * Finish collecting for a rendered page.
     *
     * @param \Cake\Http\ServerRequest $request Current request
     * @param array<string, mixed> $page Page data
     * @param array<string, mixed> $resolvedProps Resolved props
     * @return void
     */
    public function pageRendered(ServerRequest $request, array $page, array $resolvedProps): void
    {
        if (!$this->collector instanceof Collector) {
            return;
        }

        $collector = $this->collector;

        $name = $request->getParam('_name');
        $collector->setRoute(
            is_string($name) ? $name : null,
            $request->getPath(),
            $request->getMethod(),
        );

        $uses = $request->getParam('uses');

        if ($uses instanceof Closure) {
            $action = 'Closure';
        } else {
            $action = $request->getParam('action');

            if (!is_string($action) && is_object($uses)) {
                $action = $uses::class;
            }
        }

        if (is_string($action)) {
            $collector->setRouteAction($action, $uses);
        }

        $collector->setComponentPath($this->findComponentPath((string)($page['component'] ?? '')));
        $collector->setResolvedProps($resolvedProps);

        $payload = $collector->build();
        $payload['responseBody'] = $page;

        $this->payload = $payload;
    }

    /**
     * Get the collector payload.
     *
     * @return array<string, mixed>|null
     */
    public function payload(): ?array
    {
        return $this->payload;
    }

    /**
     * Record the response and stamp devtools headers.
     *
     * @param \Cake\Http\ServerRequest $request Current request
     * @param \Cake\Http\Response $response Response
     * @return \Cake\Http\Response
     */
    public function respondedWith(ServerRequest $request, Response $response): Response
    {
        if (!DevTool::enabledForRequest($request)) {
            return $response;
        }

        try {
            return $this->recordResponse($request, $response);
        } catch (Throwable) {
            return $response;
        }
    }

    /**
     * Record the response.
     *
     * @param \Cake\Http\ServerRequest $request Current request
     * @param \Cake\Http\Response $response Response
     * @return \Cake\Http\Response
     */
    protected function recordResponse(ServerRequest $request, Response $response): Response
    {
        $id = Ulid::generate();
        $isPrefetch = $this->isPrefetch($request);
        [$batchId, $parentOut] = $this->resolveLineage($request, $id);

        $basePath = (string)$request->getAttribute('base', '');

        $response = $response
            ->withHeader(DevToolHeader::DEVTOOLS_ID, $id)
            ->withHeader(DevToolHeader::DEVTOOLS_OUTGOING_PARENT, $parentOut);

        if ($basePath !== '') {
            $response = $response->withHeader(DevToolHeader::DEVTOOLS_BASE_PATH, $basePath);
        }

        if ($this->isInitialHtmlResponse($request, $response)) {
            $response = $this->injectDevToolsIdTag($response, $id, $basePath);
        }

        $entry = $this->builder()->build($request, $response, $id, $batchId, $isPrefetch, $this->payload, $this->startTime);

        $this->store()?->record($entry);

        $store = $this->store();
        $repository = $this->repository();

        if ($store instanceof EntryStore && $repository instanceof EntriesRepository) {
            $store->flush($repository);
            $repository->pruneIfDue();
        }

        return $response;
    }

    /**
     * Whether the request is a prefetch.
     *
     * @param \Cake\Http\ServerRequest $request Current request
     * @return bool
     */
    protected function isPrefetch(ServerRequest $request): bool
    {
        return strtolower($request->getHeaderLine('Purpose')) === 'prefetch';
    }

    /**
     * Set the source location for the given shared prop keys.
     *
     * @param array<int, array-key> $keys Keys
     * @param array{file: string, line: int} $source Source
     * @return void
     */
    protected function setShareSource(array $keys, array $source): void
    {
        foreach ($keys as $key) {
            $this->shareSources[(string)$key] = $source;
        }
    }

    /**
     * Compute the top-level keys of the shared props.
     *
     * @param array<array-key, mixed> $sharedProps Shared props
     * @return array<int, string>
     */
    protected function topLevelSharedKeys(array $sharedProps): array
    {
        /** @var \Cake\Collection\CollectionInterface<array-key, mixed> $collection */
        $collection = collection(array_keys($sharedProps));

        return $collection
            ->map(function (mixed $key): string {
                $key = (string)$key;

                return str_contains($key, '.') ? (string)strstr($key, '.', true) : $key;
            })
            ->unique()
            ->values()
            ->toList();
    }

    /**
     * Whether the response is the initial HTML load of an Inertia page.
     *
     * @param \Cake\Http\ServerRequest $request Current request
     * @param \Cake\Http\Response $response Response
     * @return bool
     */
    protected function isInitialHtmlResponse(ServerRequest $request, Response $response): bool
    {
        if ($request->getHeaderLine(Header::INERTIA) !== '') {
            return false;
        }

        if ($response->getStatusCode() !== 200) {
            return false;
        }

        if (!is_array($this->payload) || ($this->payload['component'] ?? null) === null) {
            return false;
        }

        return str_contains(strtolower($response->getHeaderLine('Content-Type')), 'text/html');
    }

    /**
     * Inject the devtools id tag into the HTML response.
     *
     * @param \Cake\Http\Response $response Response
     * @param string $id Entry id
     * @param string $basePath Base path
     * @return \Cake\Http\Response
     */
    protected function injectDevToolsIdTag(Response $response, string $id, string $basePath): Response
    {
        $content = (string)$response->getBody();

        if ($content === '' || !str_contains($content, '</body>')) {
            return $response;
        }

        $basePathAttribute = $basePath === ''
            ? ''
            : ' data-inertia-devtools-base-path="' . h($basePath) . '"';

        $tag = '<script data-inertia-devtools-id' . $basePathAttribute . ' type="application/json">' . json_encode($id) . '</script>';

        $position = strrpos($content, '</body>');
        assert(is_int($position));

        return $response->withStringBody(substr($content, 0, $position) . $tag . substr($content, $position));
    }

    /**
     * Resolve the outgoing parent id.
     *
     * @param bool $isPrefetch Prefetch
     * @param string $id Entry id
     * @param string|null $batchId Batch id
     * @return string
     */
    protected function resolveOutgoingParentId(bool $isPrefetch, string $id, ?string $batchId): string
    {
        if ($isPrefetch) {
            return $id;
        }

        return $batchId ?? $id;
    }

    /**
     * Resolve the lineage.
     *
     * @param \Cake\Http\ServerRequest $request Current request
     * @param string $id Entry id
     * @return array{0: string|null, 1: string}
     */
    protected function resolveLineage(ServerRequest $request, string $id): array
    {
        $isPrefetch = $this->isPrefetch($request);
        $batchId = $request->getHeaderLine(Header::INERTIA) !== ''
            ? DevToolHeader::read($request, DevToolHeader::DEVTOOLS_INCOMING_PARENT)
            : null;

        return [$batchId, $this->resolveOutgoingParentId($isPrefetch, $id, $batchId)];
    }

    /**
     * Find the component file under the configured pages paths.
     *
     * @param string $component Component name
     * @return string|null
     */
    protected function findComponentPath(string $component): ?string
    {
        if ($component === '') {
            return null;
        }

        $paths = (array)Configure::read('InertiaCakephp.pages.paths', []);
        $extensions = (array)Configure::read('InertiaCakephp.pages.extensions', ['js', 'vue']);

        foreach ($paths as $path) {
            foreach ($extensions as $extension) {
                $file = rtrim((string)$path, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $component . '.' . $extension;

                if (is_file($file)) {
                    return $file;
                }
            }
        }

        return null;
    }
}
