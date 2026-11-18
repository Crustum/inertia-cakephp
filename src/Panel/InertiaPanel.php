<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\Panel;

use Cake\Controller\Controller;
use Cake\Core\Configure;
use Cake\Event\EventInterface;
use Cake\Event\EventListenerInterface;
use Cake\Http\Response;
use Cake\Http\ServerRequest;
use Crustum\InertiaCakephp\DevTool\DevTool;
use Crustum\InertiaCakephp\DevTool\DevToolHeader;
use Crustum\InertiaCakephp\DevTool\RedactsSensitiveDataTrait;
use Crustum\InertiaCakephp\DevTool\RequestRecorder;
use Crustum\InertiaCakephp\Support\Header;
use Throwable;

/**
 * Read-only inspector for Inertia visits.
 *
 * The panel never touches the DevTools entry store: it reads the in-process
 * {@see \Crustum\InertiaCakephp\DevTool\RequestRecorder} payload for the
 * current request (component, prop metadata, route, render source) and falls
 * back to parsing the JSON response body. Tokens and raw prop values never
 * reach storage, only redacted shapes and sizes.
 *
 * Dependency-free by design: it implements the DebugBar panel contract
 * (`title`, `elementName`, `data`, `summary`, `initialize`) without extending
 * `Crustum\DebugBar\DebugPanel`, so the host DebugBar wraps it in its
 * legacy adapter. Enable with:
 *
 * ```
 * Configure::write('DebugBar.panels', ['Crustum/InertiaCakephp.Inertia' => true] + ...);
 * ```
 */
class InertiaPanel implements EventListenerInterface
{
    use RedactsSensitiveDataTrait;

    /**
     * Plugin owning the panel element.
     *
     * @var string
     */
    public string $plugin = 'Crustum/InertiaCakephp';

    /**
     * Collected data for the current request.
     *
     * @var array<string, mixed>
     */
    protected array $_data = [];

    /**
     * Request start timestamp captured on `Controller.initialize`.
     *
     * @var float
     */
    protected float $startedAt = 0.0;

    /**
     * Label shown in the toolbar and inspector navigation.
     *
     * @return string
     */
    public function title(): string
    {
        return 'Inertia';
    }

    /**
     * Element name resolving to `templates/element/inertia_panel.php`.
     *
     * @return string
     */
    public function elementName(): string
    {
        return $this->plugin . '.inertia_panel';
    }

    /**
     * Runtime contexts this panel supports.
     *
     * @return array<int, string>
     */
    public function contexts(): array
    {
        return ['web'];
    }

    /**
     * Collected panel data.
     *
     * @return array<string, mixed>
     */
    public function data(): array
    {
        return $this->_data;
    }

    /**
     * Summarize the visit for the toolbar.
     *
     * @return string
     */
    public function summary(): string
    {
        $component = (string)($this->_data['page']['component'] ?? '' ?: '');
        if ($component === '') {
            return '';
        }

        $kind = (string)($this->_data['request']['kind'] ?? '' ?: 'visit');
        $propCount = (int)($this->_data['counts']['props'] ?? 0 ?: 0);

        $summary = $component . ' · ' . $kind;
        if ($propCount > 0) {
            $summary .= ' · ' . $propCount . ($propCount === 1 ? ' prop' : ' props');
        }

        return $summary;
    }

    /**
     * Reset per-request state so long-lived workers never leak a previous request.
     *
     * @return void
     */
    public function initialize(): void
    {
        $this->_data = $this->emptyPayload();
        $this->startedAt = 0.0;
    }

    /**
     * Observe the controller lifecycle; collection happens in `shutdown()`.
     *
     * @return array<string, mixed>
     */
    public function implementedEvents(): array
    {
        return [
            'Controller.initialize' => 'startup',
            'Controller.shutdown' => 'shutdown',
        ];
    }

    /**
     * Remember when the controller started for duration measurement.
     *
     * @param \Cake\Event\EventInterface<object> $event The event.
     * @return void
     */
    public function startup(EventInterface $event): void
    {
        $this->startedAt = microtime(true);
    }

    /**
     * Collect the Inertia visit at the end of the request.
     *
     * @param \Cake\Event\EventInterface<object> $event The event.
     * @return void
     */
    public function shutdown(EventInterface $event): void
    {
        $subject = $event->getSubject();
        if (!$subject instanceof Controller) {
            $this->_data = $this->emptyPayload();
            $this->_data['request']['duration_ms'] = $this->durationMs();

            return;
        }

        $this->_data = $this->collect($subject->getRequest(), $subject->getResponse());
    }

    /**
     * Build one timeline row for the request waterfall.
     *
     * @param array<string, mixed> $data Collected panel data for one request.
     * @param float $requestStart Request start as microtime(true).
     * @return list<array{at: float, duration_ms: float, type: string, label: string, panel: string, source: array{file: string, line: int}|null, ref: mixed}>
     */
    public function timelineEvents(array $data, float $requestStart): array
    {
        $component = (string)($data['page']['component'] ?? '' ?: '');
        if ($component === '') {
            return [];
        }

        $kind = (string)($data['request']['kind'] ?? 'visit' ?: 'visit');
        $pageFacts = $data['page'] ?? [];
        $source = $this->sourceFacts(is_array($pageFacts) ? $pageFacts : [], 'renderSource');

        return [
            [
                'at' => 0.0,
                'duration_ms' => (float)($data['request']['duration_ms'] ?? 0.0 ?: 0.0),
                'type' => 'inertia',
                'label' => $component . ' (' . $kind . ')',
                'panel' => 'inertia',
                'source' => $source,
                'ref' => 'inertia-0',
            ],
        ];
    }

    /**
     * Empty payload shape shared by reset and non-controller contexts.
     *
     * @return array<string, mixed>
     */
    protected function emptyPayload(): array
    {
        return [
            'request' => [
                'kind' => 'other',
                'method' => '',
                'path' => '',
                'status' => 0,
                'duration_ms' => 0.0,
                'component' => null,
                'url' => null,
                'version' => null,
                'version_match' => null,
                'partial' => null,
                'reset' => [],
                'error_bag' => null,
                'redirect' => null,
                'devtools_id' => null,
            ],
            'page' => [
                'component' => null,
                'url' => null,
                'version' => null,
                'route' => ['name' => null, 'uri' => '', 'action' => null],
                'renderSource' => null,
                'componentPath' => null,
            ],
            'props' => [],
            'propValues' => [],
            'counts' => [
                'props' => 0,
                'shared' => 0,
                'deferred' => 0,
                'truncated' => false,
                'omitted' => 0,
            ],
            'summary' => ['count' => 0],
        ];
    }

    /**
     * Collect one request/response pair.
     *
     * @param \Cake\Http\ServerRequest $request The request.
     * @param \Psr\Http\Message\ResponseInterface $response The response.
     * @return array<string, mixed>
     */
    protected function collect(ServerRequest $request, mixed $response): array
    {
        $payload = $this->emptyPayload();
        $payload['request']['duration_ms'] = $this->durationMs();
        $payload['request']['method'] = $request->getMethod();
        $payload['request']['path'] = mb_substr($request->getUri()->getPath(), 0, $this->stringLimit());
        $payload['request']['status'] = $response instanceof Response ? $response->getStatusCode() : 0;
        $payload['request']['devtools_id'] = $this->devtoolsId($response);
        $payload['request']['error_bag'] = $this->headerOrNull($request, Header::ERROR_BAG);
        $payload['request']['reset'] = $this->parseListHeader($request, Header::RESET);

        $recorderPayload = $this->recorderPayload($request);
        $page = $recorderPayload['responseBody'] ?? null;
        if (!is_array($page)) {
            $page = $this->pageFromJsonResponse($request, $response);
        }

        if (is_array($page)) {
            $this->applyPage($payload, $page, $recorderPayload);
        }

        $this->applyRequestKind($payload, $request, $response, $recorderPayload);
        $this->applyProps($payload, $recorderPayload, $page);

        $payload['summary'] = ['count' => count($payload['props'])];

        return $payload;
    }

    /**
     * Read the in-process recorder payload for the current request.
     *
     * Returns null when DevTools are disabled or nothing was rendered, so the
     * panel degrades to parsing the JSON response body.
     *
     * @param \Cake\Http\ServerRequest $request Current request.
     * @return array<string, mixed>|null
     */
    protected function recorderPayload(ServerRequest $request): ?array
    {
        try {
            $recorder = DevTool::recorder($request);
        } catch (Throwable) {
            return null;
        }

        if (!$recorder instanceof RequestRecorder) {
            return null;
        }

        try {
            $payload = $recorder->payload();
        } catch (Throwable) {
            return null;
        }

        return is_array($payload) ? $payload : null;
    }

    /**
     * Parse the JSON response body for Inertia pages.
     *
     * @param \Cake\Http\ServerRequest $request Current request.
     * @param mixed $response The response.
     * @return array<string, mixed>|null
     */
    protected function pageFromJsonResponse(ServerRequest $request, mixed $response): ?array
    {
        if (!$response instanceof Response) {
            return null;
        }

        if ($request->getHeaderLine(Header::INERTIA) === '') {
            return null;
        }

        if (!str_contains(strtolower($response->getHeaderLine('Content-Type')), 'json')) {
            return null;
        }

        $body = $this->responseBody($response);
        if ($body === null) {
            return null;
        }

        $decoded = json_decode($body, true);
        if (!is_array($decoded) || !isset($decoded['component']) || !is_string($decoded['component'])) {
            return null;
        }

        return $decoded;
    }

    /**
     * Copy page facts from the recorder or fallback page array.
     *
     * @param array<string, mixed> $payload Collected panel data.
     * @param array<string, mixed> $page Page array.
     * @param array<string, mixed>|null $recorderPayload Recorder payload.
     * @return void
     */
    protected function applyPage(array &$payload, array $page, ?array $recorderPayload): void
    {
        $component = isset($page['component']) && is_string($page['component']) ? $page['component'] : null;
        $url = isset($page['url']) && is_string($page['url']) ? $page['url'] : null;
        $version = isset($page['version']) && is_string($page['version']) ? $page['version'] : null;

        $payload['page']['component'] = $component;
        $payload['page']['url'] = $this->bounded($url ?? '');
        $payload['page']['version'] = $version;
        $payload['request']['component'] = $component;
        $payload['request']['url'] = $payload['page']['url'];
        $payload['request']['version'] = $version;

        if (is_array($recorderPayload)) {
            $payload['page']['route'] = $this->routeFacts($recorderPayload);
            $payload['page']['renderSource'] = $this->sourceFacts($recorderPayload, 'renderSource');
            $routeActionSource = $this->routeActionSource($recorderPayload);
            if ($routeActionSource !== null) {
                $payload['page']['route']['actionSource'] = $routeActionSource;
            }

            if (isset($recorderPayload['componentPath']) && is_string($recorderPayload['componentPath'])) {
                $payload['page']['componentPath'] = $recorderPayload['componentPath'];
            }
        }
    }

    /**
     * Resolve the request kind from protocol headers and the response.
     *
     * @param array<string, mixed> $payload Collected panel data.
     * @param \Cake\Http\ServerRequest $request Current request.
     * @param mixed $response The response.
     * @param array<string, mixed>|null $recorderPayload Recorder payload.
     * @return void
     */
    protected function applyRequestKind(
        array &$payload,
        ServerRequest $request,
        mixed $response,
        ?array $recorderPayload,
    ): void {
        $component = $payload['page']['component'];
        $isInertia = $request->getHeaderLine(Header::INERTIA) !== '';
        $status = $response instanceof Response ? $response->getStatusCode() : 0;

        $redirect = $this->redirectFacts($request, $response);
        $payload['request']['redirect'] = $redirect;

        if ($request->getHeaderLine(Header::PRECOGNITION) !== '') {
            $payload['request']['kind'] = 'precognition';
        } elseif (!$isInertia) {
            $payload['request']['kind'] = is_string($component) && $component !== '' ? 'initial' : 'other';
        } elseif ($request->getHeaderLine(DevToolHeader::DEVTOOLS_DEFERRED) !== '') {
            $payload['request']['kind'] = 'deferred';
        } elseif ($request->getHeaderLine(DevToolHeader::DEVTOOLS_POLL) !== '') {
            $payload['request']['kind'] = 'poll';
        } elseif ($request->getHeaderLine(Header::PARTIAL_COMPONENT) !== '') {
            $payload['request']['kind'] = 'partial';
            $payload['request']['partial'] = $this->partialFacts($request);
        } elseif (strtolower($request->getHeaderLine('Purpose')) === 'prefetch') {
            $payload['request']['kind'] = 'prefetch';
        } else {
            $payload['request']['kind'] = 'visit';
        }

        if ($redirect !== null && str_contains($redirect, '409')) {
            $payload['request']['kind'] = 'version';
        } elseif ($status === 409 && $isInertia) {
            $payload['request']['kind'] = 'version';
            $payload['request']['redirect'] ??= '409 Conflict';
        }

        $requestVersion = $this->headerOrNull($request, Header::VERSION);
        if ($requestVersion !== null && is_string($payload['request']['version'])) {
            $payload['request']['version_match'] = $requestVersion === $payload['request']['version'];
        }

        if ($recorderPayload === null && $payload['request']['partial'] === null) {
            $partialComponent = $this->headerOrNull($request, Header::PARTIAL_COMPONENT);
            if ($partialComponent !== null && $payload['request']['kind'] === 'visit') {
                $payload['request']['kind'] = 'partial';
                $payload['request']['partial'] = $this->partialFacts($request);
            }
        }
    }

    /**
     * Copy prop metadata and redacted values into the payload.
     *
     * @param array<string, mixed> $payload Collected panel data.
     * @param array<string, mixed>|null $recorderPayload Recorder payload.
     * @param array<string, mixed>|null $page Page array.
     * @return void
     */
    protected function applyProps(array &$payload, ?array $recorderPayload, ?array $page): void
    {
        $meta = [];
        if (is_array($recorderPayload) && isset($recorderPayload['props']) && is_array($recorderPayload['props'])) {
            $meta = $recorderPayload['props'];
        }

        $values = [];
        if (
            is_array($recorderPayload) &&
            isset($recorderPayload['propValues']) &&
            is_array($recorderPayload['propValues'])
        ) {
            $values = $recorderPayload['propValues'];
        } elseif (is_array($page) && isset($page['props']) && is_array($page['props'])) {
            $values = $page['props'];
        }

        if ($meta === [] && $values !== []) {
            foreach (array_keys($values) as $path) {
                $meta[(string)$path] = ['shared' => false, 'inertiaType' => null];
            }
        }

        $limit = $this->maxItems();
        $props = [];
        foreach ($meta as $path => $info) {
            if (count($props) >= $limit) {
                $payload['counts']['truncated'] = true;
                $payload['counts']['omitted'] += count($meta) - count($props);
                break;
            }

            $path = (string)$path;
            $info = is_array($info) ? $info : [];
            $props[] = [
                'path' => $this->bounded($path, 200),
                'shared' => (bool)($info['shared'] ?? false),
                'inertiaType' => isset($info['inertiaType']) && is_string($info['inertiaType'])
                    ? $info['inertiaType']
                    : null,
                'deferGroup' => isset($info['deferGroup']) && is_string($info['deferGroup'])
                    ? $info['deferGroup']
                    : null,
                'reset' => (bool)($info['reset'] ?? false),
                'once' => (bool)($info['once'] ?? false),
                'live' => (bool)($info['live'] ?? false),
                'mergeDirection' => isset($info['mergeDirection']) && is_string($info['mergeDirection'])
                    ? $info['mergeDirection']
                    : null,
                'deepMerge' => (bool)($info['deepMerge'] ?? false),
                'rescued' => (bool)($info['rescued'] ?? false),
                'shareSource' => $this->sourceFacts(['shareSource' => $info['shareSource'] ?? null], 'shareSource'),
                'filter_group' => $this->filterGroup($info),
            ];
            if ((bool)($info['shared'] ?? false)) {
                $payload['counts']['shared']++;
            }

            if (isset($info['deferGroup'])) {
                $payload['counts']['deferred']++;
            }
        }

        $payload['props'] = $props;
        $keys = (array)Configure::read('InertiaCakephp.devtools.redact.keys', []);
        $payload['propValues'] = $this->boundValue($this->sanitizeForJsonEncoding($this->redact($values, $keys)));
        $payload['counts']['props'] = count($props);
    }

    /**
     * Build the space-separated filter tokens for one prop row.
     *
     * Tokens match the select facets in the element; one row can sit behind
     * several facets (e.g. a shared always-prop is both `shared` and
     * `always`).
     *
     * @param array<string, mixed> $info Prop metadata.
     * @return string
     */
    protected function filterGroup(array $info): string
    {
        $facets = [];
        if ((bool)($info['shared'] ?? false)) {
            $facets[] = 'shared';
        }

        if (isset($info['deferGroup'])) {
            $facets[] = 'deferred';
        }

        $type = $info['inertiaType'] ?? null;
        if (in_array($type, ['always', 'once', 'merge', 'optional', 'scroll'], true)) {
            $facets[] = $type;
        }

        if ((bool)($info['live'] ?? false)) {
            $facets[] = 'live';
        }

        if (isset($info['mergeDirection']) || (bool)($info['deepMerge'] ?? false)) {
            $facets[] = 'merge';
        }

        $facets = array_values(array_unique($facets));

        return $facets === [] ? 'plain' : implode(' ', $facets);
    }

    /**
     * Describe the redirect for this response, if any.
     *
     * @param \Cake\Http\ServerRequest $request Current request.
     * @param mixed $response The response.
     * @return string|null
     */
    protected function redirectFacts(ServerRequest $request, mixed $response): ?string
    {
        if (!$response instanceof Response) {
            return null;
        }

        $inertiaLocation = $response->getHeaderLine(Header::LOCATION);
        if ($inertiaLocation !== '') {
            return $this->bounded('409 ' . $inertiaLocation);
        }

        $inertiaRedirect = $response->getHeaderLine(Header::REDIRECT);
        if ($inertiaRedirect !== '') {
            return $this->bounded('409 ' . $inertiaRedirect);
        }

        $status = $response->getStatusCode();
        if ($status >= 300 && $status < 400 && $response->hasHeader('Location')) {
            return $this->bounded($status . ' ' . $response->getHeaderLine('Location'));
        }

        if ($status === 409) {
            $version = $response->getHeaderLine(Header::VERSION);

            return $this->bounded('409 Conflict' . ($version !== '' ? ' v=' . $version : ''));
        }

        return null;
    }

    /**
     * Describe a partial reload from its protocol headers.
     *
     * @param \Cake\Http\ServerRequest $request Current request.
     * @return array<string, mixed>
     */
    protected function partialFacts(ServerRequest $request): array
    {
        return [
            'component' => $this->bounded(
                $this->headerOrNull($request, Header::PARTIAL_COMPONENT) ?? '',
                200,
            ),
            'only' => array_map(
                fn(string $key): string => $this->bounded($key, 200),
                $this->parseListHeader($request, Header::PARTIAL_ONLY),
            ),
            'except' => array_map(
                fn(string $key): string => $this->bounded($key, 200),
                $this->parseListHeader($request, Header::PARTIAL_EXCEPT),
            ),
        ];
    }

    /**
     * Normalize route facts from the recorder payload.
     *
     * @param array<string, mixed> $recorderPayload Recorder payload.
     * @return array{name: string|null, uri: string, action: string|null}
     */
    protected function routeFacts(array $recorderPayload): array
    {
        $route = $recorderPayload['route'] ?? null;
        if (!is_array($route)) {
            return ['name' => null, 'uri' => '', 'action' => null];
        }

        return [
            'name' => isset($route['name']) && is_string($route['name']) ? $route['name'] : null,
            'uri' => isset($route['uri']) ? $this->bounded((string)$route['uri']) : '',
            'action' => isset($route['action']) && is_string($route['action']) ? $route['action'] : null,
        ];
    }

    /**
     * Normalize a file/line source from the recorder payload.
     *
     * @param array<string, mixed> $recorderPayload Recorder payload.
     * @param string $key Payload key.
     * @return array{file: string, line: int}|null
     */
    protected function sourceFacts(array $recorderPayload, string $key): ?array
    {
        $source = $recorderPayload[$key] ?? null;
        if (!is_array($source) || !isset($source['file']) || !is_string($source['file'])) {
            return null;
        }

        return ['file' => $source['file'], 'line' => (int)($source['line'] ?? 0)];
    }

    /**
     * Normalize the route action source from the recorder payload.
     *
     * @param array<string, mixed> $recorderPayload Recorder payload.
     * @return array{file: string, line: int}|null
     */
    protected function routeActionSource(array $recorderPayload): ?array
    {
        $route = $recorderPayload['route'] ?? null;
        if (!is_array($route)) {
            return null;
        }

        return $this->sourceFacts($route, 'actionSource');
    }

    /**
     * Read the DevTools entry id stamped by the recorder, if any.
     *
     * @param mixed $response The response.
     * @return string|null
     */
    protected function devtoolsId(mixed $response): ?string
    {
        if (!$response instanceof Response) {
            return null;
        }

        $id = $response->getHeaderLine(DevToolHeader::DEVTOOLS_ID);

        return $id !== '' ? mb_substr($id, 0, 64) : null;
    }

    /**
     * Read a request header, returning null when absent.
     *
     * @param \Cake\Http\ServerRequest $request Current request.
     * @param string $header Header name.
     * @return string|null
     */
    protected function headerOrNull(ServerRequest $request, string $header): ?string
    {
        $value = $request->getHeaderLine($header);

        return $value !== '' ? $this->bounded($value) : null;
    }

    /**
     * Parse a comma-separated request header into bounded keys.
     *
     * @param \Cake\Http\ServerRequest $request Current request.
     * @param string $header Header name.
     * @return list<string>
     */
    protected function parseListHeader(ServerRequest $request, string $header): array
    {
        $value = $request->getHeaderLine($header);
        if ($value === '') {
            return [];
        }

        $keys = [];
        foreach (explode(',', $value) as $key) {
            $key = trim($key);
            if ($key !== '') {
                $keys[] = $this->bounded($key, 200);
            }
        }

        return $keys;
    }

    /**
     * Elapsed milliseconds since `startup()`, zero when it never ran.
     *
     * @return float
     */
    protected function durationMs(): float
    {
        if ($this->startedAt <= 0.0) {
            return 0.0;
        }

        return round((microtime(true) - $this->startedAt) * 1000, 2);
    }

    /**
     * Read a response body when it is small enough to inspect.
     *
     * @param mixed $response The response.
     * @param int $maxBytes Maximum body size to read.
     * @return string|null Body or null when unreadable or too large.
     */
    protected function responseBody(mixed $response, int $maxBytes = 1048576): ?string
    {
        if (!$response instanceof Response) {
            return null;
        }

        $body = $response->getBody();
        if (!$body->isReadable()) {
            return null;
        }

        if ($body->getSize() !== null && $body->getSize() > $maxBytes) {
            return null;
        }

        $contents = (string)$body;
        if (strlen($contents) > $maxBytes) {
            return null;
        }

        return $contents;
    }

    /**
     * Recursively bound nested values to the collection limits.
     *
     * Bounding stays in the panel: it is a DebugBar storage concern (the
     * row is serialized into the panels table), while redaction and JSON
     * sanitation come from {@see \Crustum\InertiaCakephp\DevTool\RedactsSensitiveDataTrait}.
     *
     * @param mixed $value The value.
     * @param int $depth Current nesting depth.
     * @return mixed
     */
    protected function boundValue(mixed $value, int $depth = 0): mixed
    {
        if (is_array($value)) {
            if ($depth >= $this->maxDepth()) {
                return '[…]';
            }

            $out = [];
            $count = 0;
            foreach ($value as $key => $item) {
                if ($count++ >= $this->maxItemsPerArray()) {
                    $out['…'] = 'truncated';
                    break;
                }

                $out[$key] = $this->boundValue($item, $depth + 1);
            }

            return $out;
        }

        if (is_string($value)) {
            return $this->bounded($value);
        }

        if (is_scalar($value) || $value === null) {
            return $value;
        }

        return '[' . get_debug_type($value) . ']';
    }

    /**
     * Collection cap for nested value depth.
     *
     * Panel-owned default (10): the DebugBar-wide `collection.max_depth` (5)
     * would cut Inertia prop trees too early, so this panel does not inherit
     * it — set `InertiaCakephp.debugbar.max_depth` to tune.
     *
     * @return int
     */
    protected function maxDepth(): int
    {
        return (int)Configure::read('InertiaCakephp.debugbar.max_depth', 10);
    }

    /**
     * Collection cap for nested array items.
     *
     * @return int
     */
    protected function maxItemsPerArray(): int
    {
        return (int)(
            Configure::read('InertiaCakephp.debugbar.max_items_per_array')
            ?? Configure::read('DebugBar.collection.max_items_per_array', 100)
        );
    }

    /**
     * Collection cap for stored prop entries.
     *
     * @return int
     */
    protected function maxItems(): int
    {
        return (int)(
            Configure::read('InertiaCakephp.debugbar.max_items')
            ?? Configure::read('DebugBar.collection.max_items', 500)
        );
    }

    /**
     * Collection cap for stored strings.
     *
     * @return int
     */
    protected function stringLimit(): int
    {
        return (int)Configure::read('DebugBar.collection.max_string_length', 2000);
    }

    /**
     * Truncate a string to the collection string limit.
     *
     * @param string $value The value.
     * @param int|null $length Explicit cap or the collection default.
     * @return string
     */
    protected function bounded(string $value, ?int $length = null): string
    {
        $length ??= $this->stringLimit();
        if (mb_strlen($value) <= $length) {
            return $value;
        }

        return mb_substr($value, 0, $length) . '…';
    }
}
