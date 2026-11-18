<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\DevTool;

use Cake\Core\Configure;
use Cake\Http\Response;
use Cake\Http\ServerRequest;
use Closure;
use Crustum\InertiaCakephp\DevTool\Data\IncomingEntry;
use Crustum\InertiaCakephp\DevTool\Data\RequestType;
use Crustum\InertiaCakephp\Support\Header;
use Psr\Http\Message\UploadedFileInterface;

/**
 * Incoming entry builder.
 */
class IncomingEntryBuilder
{
    use RedactsSensitiveDataTrait;

    /**
     * Raw body limit.
     *
     * @var int
     */
    protected const RAW_BODY_LIMIT = 256_000;

    /**
     * Create a new builder instance.
     *
     * @param \Crustum\InertiaCakephp\DevTool\SourceLocator $sourceLocator Source locator
     */
    public function __construct(protected SourceLocator $sourceLocator)
    {
    }

    /**
     * Build an entry from the request/response pair.
     *
     * @param \Cake\Http\ServerRequest $request Current request
     * @param \Cake\Http\Response $response Response
     * @param string $id Entry id
     * @param string|null $batchId Batch id
     * @param bool $isPrefetch Prefetch
     * @param array<string, mixed>|null $payload Collector payload
     * @param int|null $startTime Start time
     * @return \Crustum\InertiaCakephp\DevTool\Data\IncomingEntry
     */
    public function build(
        ServerRequest $request,
        Response $response,
        string $id,
        ?string $batchId,
        bool $isPrefetch,
        ?array $payload = null,
        ?int $startTime = null,
    ): IncomingEntry {
        $entry = new IncomingEntry($id);
        $entry->tabUuid = DevToolHeader::read($request, DevToolHeader::DEVTOOLS_TAB);
        $entry->batchId = $batchId;
        $entry->visitId = DevToolHeader::read($request, DevToolHeader::DEVTOOLS_VISIT);
        $entry->method = $request->getMethod();
        $entry->url = $this->fullUrl($request);
        $entry->status = $response->getStatusCode();
        $entry->requestType = $this->resolveRequestType($request, $response, $isPrefetch, $payload);
        $entry->redirectLocation = $this->resolveRedirectLocation($response);
        $entry->serverTimingMs = $this->elapsedMs($startTime);

        $entry->http = [
            'requestHeaders' => $this->redactHeaders($this->flattenHeaders($request->getHeaders())),
            'responseHeaders' => $this->redactHeaders($this->flattenHeaders($response->getHeaders())),
            'requestBody' => $this->captureRequestBody($request),
            'responseBody' => $this->captureResponseBody($request, $response, $payload),
        ];

        $this->mergeCollectorPayload($entry, $payload);

        if ($this->routeIsEmpty($entry->route)) {
            $entry->route = $this->routeFromRequest($request) ?? $entry->route;
        }

        $entry->renderSource ??= $this->renderSourceFromRoute($request);

        return $entry;
    }

    /**
     * Build the full URL.
     *
     * @param \Cake\Http\ServerRequest $request Current request
     * @return string
     */
    protected function fullUrl(ServerRequest $request): string
    {
        $uri = $request->getUri();

        if ($uri->getHost() === '') {
            return $request->getRequestTarget();
        }

        $scheme = $uri->getScheme() !== '' ? $uri->getScheme() : 'http';
        $url = $scheme . '://' . $uri->getHost();

        if ($uri->getPort() !== null) {
            $url .= ':' . $uri->getPort();
        }

        $url .= $uri->getPath() !== '' ? $uri->getPath() : '/';

        if ($uri->getQuery() !== '') {
            $url .= '?' . $uri->getQuery();
        }

        return $url;
    }

    /**
     * Flatten PSR-7 headers to name/value pairs.
     *
     * @param array<string, array<int, string>> $headers Headers
     * @return array<string, mixed>
     */
    protected function flattenHeaders(array $headers): array
    {
        $flattened = [];

        foreach ($headers as $name => $values) {
            $flattened[strtolower($name)] = $values;
        }

        return $flattened;
    }

    /**
     * Merge the collector payload into the entry.
     *
     * @param \Crustum\InertiaCakephp\DevTool\Data\IncomingEntry $entry Entry
     * @param array<string, mixed>|null $payload Payload
     * @return void
     */
    protected function mergeCollectorPayload(IncomingEntry $entry, ?array $payload): void
    {
        if (!is_array($payload)) {
            return;
        }

        $entry->component = $this->stringValue($payload, 'component') ?? $entry->component;
        $entry->props = $this->arrayValue($payload, 'props') ?? $entry->props;
        $entry->componentPath = $this->stringValue($payload, 'componentPath') ?? $entry->componentPath;

        $propValues = $this->arrayValue($payload, 'propValues');

        if ($propValues !== null) {
            $entry->propValues = $this->sanitizeForJson($this->redact($propValues, $this->redactKeys()));
        }

        $entry->route = $this->routePayload($payload) ?? $entry->route;
        $entry->renderSource = $this->renderSourcePayload($payload) ?? $entry->renderSource;
    }

    /**
     * Get a string payload value.
     *
     * @param array<string, mixed> $payload Payload
     * @param string $key Key
     * @return string|null
     */
    protected function stringValue(array $payload, string $key): ?string
    {
        $value = $payload[$key] ?? null;

        return is_string($value) ? $value : null;
    }

    /**
     * Get an array payload value.
     *
     * @param array<string, mixed> $payload Payload
     * @param string $key Key
     * @return array<string, mixed>|null
     */
    protected function arrayValue(array $payload, string $key): ?array
    {
        $value = $payload[$key] ?? null;

        return is_array($value) ? $value : null;
    }

    /**
     * Normalize a route payload.
     *
     * @param array<string, mixed> $payload Payload
     * @return array{name: ?string, uri: string, action: ?string, actionSource?: array{file: string, line: int}}|null
     */
    protected function routePayload(array $payload): ?array
    {
        $route = $this->arrayValue($payload, 'route');

        if ($route === null) {
            return null;
        }

        $normalized = [
            'name' => $route['name'] ?? null,
            'uri' => (string)($route['uri'] ?? ''),
            'action' => $route['action'] ?? null,
        ];

        $actionSource = $this->arrayValue($route, 'actionSource');

        if ($actionSource !== null) {
            $normalized['actionSource'] = [
                'file' => (string)($actionSource['file'] ?? ''),
                'line' => (int)($actionSource['line'] ?? 0),
            ];
        }

        return $normalized;
    }

    /**
     * Normalize a render source payload.
     *
     * @param array<string, mixed> $payload Payload
     * @return array{file: string, line: int}|null
     */
    protected function renderSourcePayload(array $payload): ?array
    {
        $renderSource = $this->arrayValue($payload, 'renderSource');

        if ($renderSource === null) {
            return null;
        }

        return [
            'file' => (string)($renderSource['file'] ?? ''),
            'line' => (int)($renderSource['line'] ?? 0),
        ];
    }

    /**
     * Resolve the request type.
     *
     * @param \Cake\Http\ServerRequest $request Current request
     * @param \Cake\Http\Response $response Response
     * @param bool|null $isPrefetch Prefetch
     * @param array<string, mixed>|null $payload Collector payload
     * @return \Crustum\InertiaCakephp\DevTool\Data\RequestType
     */
    protected function resolveRequestType(ServerRequest $request, Response $response, ?bool $isPrefetch = null, ?array $payload = null): RequestType
    {
        $isPrefetch ??= $this->isPrefetch($request);

        if ($request->getHeaderLine(Header::PRECOGNITION) !== '') {
            return RequestType::Precognition;
        }

        if ($request->getHeaderLine(Header::INERTIA) === '') {
            return $this->renderedInertiaPage($payload) ? RequestType::Initial : RequestType::Http;
        }

        if ($request->getHeaderLine(DevToolHeader::DEVTOOLS_DEFERRED) !== '') {
            return RequestType::Deferred;
        }

        if ($request->getHeaderLine(DevToolHeader::DEVTOOLS_POLL) !== '') {
            return RequestType::Poll;
        }

        if ($request->getHeaderLine(Header::PARTIAL_COMPONENT) !== '') {
            return RequestType::Partial;
        }

        if ($isPrefetch) {
            return RequestType::Prefetch;
        }

        return RequestType::Navigate;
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
     * Whether the payload rendered an Inertia page.
     *
     * @param array<string, mixed>|null $payload Payload
     * @return bool
     */
    protected function renderedInertiaPage(?array $payload): bool
    {
        return is_array($payload)
            && isset($payload['component'])
            && is_string($payload['component'])
            && $payload['component'] !== '';
    }

    /**
     * Resolve the redirect location.
     *
     * @param \Cake\Http\Response $response Response
     * @return string|null
     */
    protected function resolveRedirectLocation(Response $response): ?string
    {
        $inertiaLocation = $response->getHeaderLine(Header::LOCATION);

        if ($inertiaLocation !== '') {
            return $inertiaLocation;
        }

        $status = $response->getStatusCode();

        if ($status < 300 || $status >= 400) {
            return null;
        }

        $location = $response->getHeaderLine('Location');

        return $location !== '' ? $location : null;
    }

    /**
     * Capture the request body.
     *
     * @param \Cake\Http\ServerRequest $request Current request
     * @return array{status: string, value?: mixed, reason?: string}
     */
    protected function captureRequestBody(ServerRequest $request): array
    {
        $writeMethod = in_array($request->getMethod(), ['POST', 'PUT', 'PATCH', 'DELETE'], true);

        if ($writeMethod && $request->getHeaderLine(Header::INERTIA) === '') {
            return ['status' => 'omitted', 'reason' => 'non-inertia-request'];
        }

        $redactKeys = $this->redactKeys();

        if ($this->isJsonRequest($request)) {
            $body = json_decode((string)$request->getBody(), true);

            if (!is_array($body)) {
                return $this->captureBodyString((string)$request->getBody() ?: null);
            }

            return $body === [] ? ['status' => 'empty'] : $this->captureBodyValue($this->redact($body, $redactKeys));
        }

        $input = array_merge(
            (array)$request->getQuery(),
            (array)$request->getData(),
            $request->getUploadedFiles(),
        );

        if ($request->getMethod() !== 'GET' && $input !== []) {
            return $this->captureBodyValue($this->redact($this->summarizeUploads($input), $redactKeys));
        }

        return $this->captureBodyString((string)$request->getBody() ?: null);
    }

    /**
     * Determine if the request carries a JSON body.
     *
     * @param \Cake\Http\ServerRequest $request Current request
     * @return bool
     */
    protected function isJsonRequest(ServerRequest $request): bool
    {
        return str_contains(strtolower($request->getHeaderLine('Content-Type')), 'json');
    }

    /**
     * Capture the response body.
     *
     * @param \Cake\Http\ServerRequest $request Current request
     * @param \Cake\Http\Response $response Response
     * @param array<string, mixed>|null $payload Collector payload
     * @return array{status: string, value?: mixed, reason?: string}
     */
    protected function captureResponseBody(ServerRequest $request, Response $response, ?array $payload): array
    {
        if (is_array($payload) && array_key_exists('responseBody', $payload)) {
            return $this->captureInertiaResponseBody($payload['responseBody']);
        }

        return $this->captureRawResponseBody($response);
    }

    /**
     * Capture an Inertia response body from the payload.
     *
     * @param mixed $responseBody Response body
     * @return array{status: string, value?: mixed, reason?: string}
     */
    protected function captureInertiaResponseBody(mixed $responseBody): array
    {
        if (is_string($responseBody)) {
            return $this->captureBodyString($responseBody);
        }

        if (is_array($responseBody)) {
            return $this->captureBodyValue($this->redact($this->normalizeResponseBody($responseBody), $this->redactKeys()));
        }

        if ($responseBody === null) {
            return ['status' => 'empty'];
        }

        return $this->captureBodyValue($responseBody);
    }

    /**
     * Cast the page object to the JSON the client received.
     *
     * @param array<array-key, mixed> $responseBody Response body
     * @return array<array-key, mixed>
     */
    protected function normalizeResponseBody(array $responseBody): array
    {
        $encoded = json_encode($responseBody);

        if (!is_string($encoded)) {
            return $responseBody;
        }

        $decoded = json_decode($encoded, true);

        return is_array($decoded) ? $decoded : $responseBody;
    }

    /**
     * Capture a non-Inertia response body.
     *
     * @param \Cake\Http\Response $response Response
     * @return array{status: string, value?: mixed, reason?: string}
     */
    protected function captureRawResponseBody(Response $response): array
    {
        $contentType = strtolower($response->getHeaderLine('Content-Type'));

        if (!$this->isTextualContentType($contentType)) {
            return ['status' => 'omitted', 'reason' => 'non-textual'];
        }

        $content = (string)$response->getBody();

        if ($content === '') {
            return ['status' => 'empty'];
        }

        if (strlen($content) > static::RAW_BODY_LIMIT) {
            return ['status' => 'omitted', 'reason' => 'too-large'];
        }

        if (str_contains($contentType, 'json')) {
            $decoded = json_decode($content, true);

            if (is_array($decoded)) {
                return $this->captureBodyValue($this->redact($decoded, $this->redactKeys()));
            }
        }

        return $this->captureBodyString($content);
    }

    /**
     * Determine if a content type is textual.
     *
     * @param string $contentType Content type
     * @return bool
     */
    protected function isTextualContentType(string $contentType): bool
    {
        foreach (['json', 'text/', 'xml', 'javascript'] as $needle) {
            if (str_contains($contentType, $needle)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Capture a body value.
     *
     * @param mixed $value Value
     * @return array{status: string, value?: mixed, reason?: string}
     */
    protected function captureBodyValue(mixed $value): array
    {
        if (!$this->isEncodable($value)) {
            return ['status' => 'omitted', 'reason' => 'unserializable'];
        }

        return ['status' => 'present', 'value' => $value];
    }

    /**
     * Confirm a value survives JSON encoding.
     *
     * @param mixed $value Value
     * @return bool
     */
    protected function isEncodable(mixed $value): bool
    {
        return json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !== false;
    }

    /**
     * Replace non-encodable leaves with a marker.
     *
     * @param array<array-key, mixed> $data Data
     * @return array<array-key, mixed>
     */
    protected function sanitizeForJson(array $data): array
    {
        /** @var \Cake\Collection\CollectionInterface<array-key, mixed> $collection */
        $collection = collection($data);

        return $collection->map(function (mixed $value): mixed {
            if (is_array($value)) {
                return $this->sanitizeForJson($value);
            }

            return $this->isEncodable($value) ? $value : '[UNSERIALIZABLE]';
        })->toArray();
    }

    /**
     * Capture a body string.
     *
     * @param string|null $body Body
     * @return array{status: string, value?: string, reason?: string}
     */
    protected function captureBodyString(?string $body): array
    {
        if ($body === null || $body === '') {
            return ['status' => 'empty'];
        }

        if (!mb_check_encoding($body, 'UTF-8')) {
            return ['status' => 'omitted', 'reason' => 'binary'];
        }

        return ['status' => 'present', 'value' => $body];
    }

    /**
     * Replace uploaded files with a lightweight summary.
     *
     * @param array<array-key, mixed> $input Input
     * @return array<array-key, mixed>
     */
    protected function summarizeUploads(array $input): array
    {
        /** @var \Cake\Collection\CollectionInterface<array-key, mixed> $collection */
        $collection = collection($input);

        return $collection->map(function (mixed $value): mixed {
            if ($value instanceof UploadedFileInterface) {
                return $this->summarizeUpload($value);
            }

            return is_array($value) ? $this->summarizeUploads($value) : $value;
        })->toArray();
    }

    /**
     * Summarize an uploaded file.
     *
     * @param \Psr\Http\Message\UploadedFileInterface $file File
     * @return array{name: ?string, size: ?int, mimeType: ?string}
     */
    protected function summarizeUpload(UploadedFileInterface $file): array
    {
        return [
            'name' => $file->getClientFilename(),
            'size' => $file->getError() === UPLOAD_ERR_OK ? $file->getSize() : null,
            'mimeType' => $file->getClientMediaType(),
        ];
    }

    /**
     * Resolve the render source for route-defined renders.
     *
     * @param \Cake\Http\ServerRequest $request Current request
     * @return array{file: string, line: int}|null
     */
    protected function renderSourceFromRoute(ServerRequest $request): ?array
    {
        $source = $request->getParam(DevTool::RENDER_SOURCE_KEY);

        if (!is_array($source) || !isset($source['file'], $source['line'])) {
            return null;
        }

        return ['file' => (string)$source['file'], 'line' => (int)$source['line']];
    }

    /**
     * Determine if a route payload is empty.
     *
     * @param array{name: ?string, uri: string, action: ?string, actionSource?: array{file: string, line: int}} $route Route
     * @return bool
     */
    protected function routeIsEmpty(array $route): bool
    {
        return ($route['name'] ?? null) === null
            && $route['uri'] === ''
            && ($route['action'] ?? null) === null
            && !array_key_exists('actionSource', $route);
    }

    /**
     * Build a route payload from the request.
     *
     * @param \Cake\Http\ServerRequest $request Current request
     * @return array{name: ?string, uri: string, action: ?string, actionSource?: array{file: string, line: int}}|null
     */
    protected function routeFromRequest(ServerRequest $request): ?array
    {
        $name = $request->getParam('_name');

        if (!is_string($name) && $name !== null) {
            return null;
        }

        $uses = $request->getParam('uses');

        if ($uses instanceof Closure) {
            $action = 'Closure';
        } else {
            $action = $request->getParam('action');

            if (!is_string($action) && is_object($uses)) {
                $action = $uses::class;
            }
        }

        if (!is_string($action) && $action !== null) {
            return null;
        }

        if ($name === null && $action === null) {
            $path = $request->getPath();

            if ($path === '' || $path === '/') {
                return null;
            }
        }

        $normalized = [
            'name' => $name,
            'uri' => $request->getPath(),
            'action' => $action,
        ];

        $actionSource = $this->sourceLocator->resolveActionSource($action, $uses);

        if ($actionSource !== null) {
            $normalized['actionSource'] = $actionSource;
        }

        return $normalized;
    }

    /**
     * Compute the elapsed milliseconds.
     *
     * @param int|null $startTime Start time
     * @return float
     */
    protected function elapsedMs(?int $startTime): float
    {
        if (!is_int($startTime)) {
            return 0.0;
        }

        return (hrtime(true) - $startTime) / 1_000_000;
    }

    /**
     * Get the redact keys.
     *
     * @return array<int|string, mixed>
     */
    protected function redactKeys(): array
    {
        return (array)Configure::read('InertiaCakephp.devtools.redact.keys', []);
    }
}
