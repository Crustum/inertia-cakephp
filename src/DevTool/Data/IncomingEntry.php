<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\DevTool\Data;

use Crustum\InertiaCakephp\DevTool\Ulid;

/**
 * Incoming entry.
 */
class IncomingEntry
{
    /**
     * Entry id.
     *
     * @var string
     */
    public string $id;

    /**
     * Tab UUID.
     *
     * @var string|null
     */
    public ?string $tabUuid = null;

    /**
     * Batch id.
     *
     * @var string|null
     */
    public ?string $batchId = null;

    /**
     * Visit id.
     *
     * @var string|null
     */
    public ?string $visitId = null;

    /**
     * Timestamp.
     *
     * @var string
     */
    public string $timestamp;

    /**
     * Unix timestamp with microseconds.
     *
     * @var float
     */
    public float $utime;

    /**
     * HTTP method.
     *
     * @var string
     */
    public string $method = 'GET';

    /**
     * Full URL.
     *
     * @var string
     */
    public string $url = '';

    /**
     * Inertia component.
     *
     * @var string|null
     */
    public ?string $component = null;

    /**
     * Request type.
     *
     * @var \Crustum\InertiaCakephp\DevTool\Data\RequestType
     */
    public RequestType $requestType = RequestType::Navigate;

    /**
     * Response status.
     *
     * @var int
     */
    public int $status = 0;

    /**
     * Redirect location.
     *
     * @var string|null
     */
    public ?string $redirectLocation = null;

    /**
     * Server timing in milliseconds.
     *
     * @var float
     */
    public float $serverTimingMs = 0.0;

    /**
     * HTTP data.
     *
     * @var array<string, mixed>
     */
    public array $http = ['requestHeaders' => [], 'responseHeaders' => [], 'requestBody' => null, 'responseBody' => null];

    /**
     * Prop metadata.
     *
     * @var array<string, mixed>
     */
    public array $props = [];

    /**
     * Prop values.
     *
     * @var array<string, mixed>
     */
    public array $propValues = [];

    /**
     * Route data.
     *
     * @var array{name: ?string, uri: string, action: ?string, actionSource?: array{file: string, line: int}}
     */
    public array $route = ['name' => null, 'uri' => '', 'action' => null];

    /**
     * Render source.
     *
     * @var array{file: string, line: int}|null
     */
    public ?array $renderSource = null;

    /**
     * Component path.
     *
     * @var string|null
     */
    public ?string $componentPath = null;

    /**
     * Create a new incoming entry instance.
     *
     * @param string|null $id Entry id
     */
    public function __construct(?string $id = null)
    {
        $this->id = $id ?? Ulid::generate();
        $this->utime = microtime(true);
        $millis = (int)($this->utime * 1000);
        $this->timestamp = gmdate('Y-m-d\TH:i:s', (int)($millis / 1000)) . sprintf('.%03dZ', $millis % 1000);
    }

    /**
     * Convert the entry to an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            '__meta' => [
                'id' => $this->id,
                'tabUuid' => $this->tabUuid,
                'batchId' => $this->batchId,
                'timestamp' => $this->timestamp,
                'utime' => $this->utime,
                'method' => $this->method,
                'url' => $this->url,
                'component' => $this->component,
                'requestType' => $this->requestType->value,
                'status' => $this->status,
                'redirectLocation' => $this->redirectLocation,
                'serverTimingMs' => $this->serverTimingMs,
                'visitId' => $this->visitId,
            ],
            'http' => $this->http,
            'props' => $this->props,
            'propValues' => $this->propValues,
            'route' => $this->route,
            'renderSource' => $this->renderSource,
            'componentPath' => $this->componentPath,
        ];
    }
}
