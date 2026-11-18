<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\Ssr;

use Cake\Core\Configure;
use Cake\Http\Client as HttpClient;
use Cake\Http\ServerRequest;
use Cake\Routing\Router;
use Closure;
use Crustum\InertiaCakephp\Prop\ResolvesCallablesTrait;
use Crustum\InertiaCakephp\Support\Header;
use Exception;

/**
 * HTTP SSR gateway.
 *
 * Renders pages through the SSR server over HTTP using the Cake HTTP client.
 */
class HttpGateway implements ConfiguresSsrRequests, DisablesSsr, ExcludesSsrPaths, Gateway, HasHealthCheck
{
    use ResolvesCallablesTrait;

    /**
     * The paths that should be excluded from server-side rendering.
     *
     * @var array<int, string>
     */
    protected array $except = [];

    /**
     * The condition that determines if SSR is disabled.
     *
     * @var \Closure|bool|null
     */
    protected Closure|bool|null $disabled = null;

    /**
     * The SSR request options configurator callback.
     *
     * @var \Closure|null
     */
    protected ?Closure $requestConfigurator = null;

    /**
     * The HTTP client.
     *
     * @var \Cake\Http\Client|null
     */
    protected ?HttpClient $client = null;

    /**
     * Set the HTTP client.
     *
     * @param \Cake\Http\Client $client HTTP client
     * @return void
     */
    public function setClient(HttpClient $client): void
    {
        $this->client = $client;
    }

    /**
     * Dispatch the Inertia page to the SSR server over HTTP.
     *
     * @param array<string, mixed> $page Page data
     * @param \Cake\Http\ServerRequest|null $request Current request
     * @return \Crustum\InertiaCakephp\Ssr\Response|null
     */
    public function dispatch(array $page, ?ServerRequest $request = null): ?Response
    {
        if (!$this->ssrIsEnabled($request ?? Router::getRequest())) {
            return null;
        }

        $isHot = $this->isRunningHot();

        if (!$isHot && $this->shouldEnsureBundleExists() && (new BundleDetector())->detect() === null) {
            return null;
        }

        $url = $isHot ? $this->getHotUrl('/__inertia_ssr') : $this->getProductionUrl('/render');

        try {
            $response = $this->client()->post($url, (string)json_encode($page), $this->requestOptions());

            if (!$response->isOk()) {
                $this->handleSsrFailure($page, is_array($response->getJson()) ? $response->getJson() : null);

                return null;
            }

            $data = $response->getJson();

            if (!$data) {
                return null;
            }

            return new Response(
                implode("\n", (array)($data['head'] ?? [])),
                (string)($data['body'] ?? ''),
            );
        } catch (Exception $exception) {
            if ($exception instanceof SsrException) {
                throw $exception;
            }

            $this->handleSsrFailure($page, [
                'error' => $exception->getMessage(),
                'type' => 'connection',
            ]);

            return null;
        }
    }

    /**
     * Set the condition that determines if SSR should be disabled.
     *
     * @param \Closure|bool $condition Condition
     * @return void
     */
    public function disable(Closure|bool $condition): void
    {
        $this->disabled = $condition;
    }

    /**
     * Exclude the given paths from server-side rendering.
     *
     * @param array<int, string>|string $paths Paths to exclude
     * @return void
     */
    public function except(array|string $paths): void
    {
        $this->except = array_merge($this->except, (array)$paths);
    }

    /**
     * Get the excluded paths.
     *
     * @return array<int, string>
     */
    public function getExcludedPaths(): array
    {
        return $this->except;
    }

    /**
     * Configure the HTTP request that is sent to the SSR server.
     *
     * @param \Closure|null $callback Configurator receiving the request options
     * @return void
     */
    public function configureRequestUsing(?Closure $callback = null): void
    {
        $this->requestConfigurator = $callback;
    }

    /**
     * Get the HTTP client.
     *
     * @return \Cake\Http\Client
     */
    protected function client(): HttpClient
    {
        if ($this->client instanceof HttpClient) {
            return $this->client;
        }

        return new HttpClient();
    }

    /**
     * Build the request options for the SSR server.
     *
     * @return array<string, mixed>
     */
    protected function requestOptions(): array
    {
        $options = [
            'headers' => [
                'Content-Type' => 'application/json',
                'Accept' => 'application/json',
                Header::INERTIA => 'true',
            ],
        ];

        $timeout = Configure::read('InertiaCakephp.ssr.timeout');

        if ($timeout !== null) {
            $options['timeout'] = $timeout;
        }

        if ($this->requestConfigurator instanceof Closure) {
            $options = ($this->requestConfigurator)($options) ?? $options;
        }

        return $options;
    }

    /**
     * Handle an SSR rendering failure.
     *
     * @param array<string, mixed> $page Page data
     * @param array<string, mixed>|null $error Error payload
     * @return void
     * @throws \Crustum\InertiaCakephp\Ssr\SsrException
     */
    protected function handleSsrFailure(array $page, ?array $error): void
    {
        $event = new SsrRenderFailed(
            page: $page,
            error: (string)($error['error'] ?? 'Unknown SSR error'),
            type: SsrErrorType::fromString($error['type'] ?? null),
            hint: $error['hint'] ?? null,
            browserApi: $error['browserApi'] ?? null,
            stack: $error['stack'] ?? null,
            sourceLocation: $error['sourceLocation'] ?? null,
        );

        SsrRenderFailed::dispatch(
            $event->page,
            $event->error,
            $event->type,
            $event->hint,
            $event->browserApi,
            $event->stack,
            $event->sourceLocation,
        );

        if ((bool)Configure::read('InertiaCakephp.ssr.throw_on_error', false)) {
            throw SsrException::fromEvent($event);
        }
    }

    /**
     * Determine if the SSR feature is enabled.
     *
     * @param \Cake\Http\ServerRequest|null $request Current request
     * @return bool
     */
    protected function ssrIsEnabled(?ServerRequest $request): bool
    {
        if ($this->disabled !== null) {
            $enabled = !$this->resolveCallable($this->disabled);
        } else {
            $enabled = (bool)Configure::read('InertiaCakephp.ssr.enabled', true);
        }

        return $enabled && !$this->inExceptArray($request);
    }

    /**
     * Determine whether the request path is excluded from SSR.
     *
     * @param \Cake\Http\ServerRequest|null $request Current request
     * @return bool
     */
    protected function inExceptArray(?ServerRequest $request): bool
    {
        if ($this->except === []) {
            return false;
        }

        $path = $request instanceof ServerRequest ? trim($request->getPath(), '/') : '';
        $url = $request instanceof ServerRequest ? (string)$request->getUri() : '';

        foreach ($this->except as $pattern) {
            $pattern = trim($pattern, '/');

            if (fnmatch($pattern, $path) || ($url !== '' && fnmatch($pattern, $url))) {
                return true;
            }
        }

        return false;
    }

    /**
     * Determine if the SSR server is healthy.
     *
     * @return bool
     */
    public function isHealthy(): bool
    {
        try {
            return $this->client()->get($this->getProductionUrl('/health'), [], $this->requestOptions())->isOk();
        } catch (Exception) {
            return false;
        }
    }

    /**
     * Determine if the SSR server is running hot.
     *
     * @return bool
     */
    protected function isRunningHot(): bool
    {
        return $this->hotFile() !== null;
    }

    /**
     * Find the hot file.
     *
     * @return string|null
     */
    protected function hotFile(): ?string
    {
        foreach ($this->webrootCandidates('hot') as $path) {
            if (is_file($path)) {
                return $path;
            }
        }

        return null;
    }

    /**
     * Build webroot candidate paths.
     *
     * @param string $relative Relative path
     * @return array<int, string>
     */
    protected function webrootCandidates(string $relative): array
    {
        $candidates = [];
        $webroot = (string)Configure::read('App.webroot', '');

        if ($webroot !== '') {
            $candidates[] = rtrim($webroot, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $relative;
        }

        if (defined('WWW_ROOT')) {
            $candidates[] = WWW_ROOT . $relative;
        }

        return $candidates;
    }

    /**
     * Determine if the bundle existence should be ensured.
     *
     * @return bool
     */
    protected function shouldEnsureBundleExists(): bool
    {
        return (bool)Configure::read('InertiaCakephp.ssr.ensure_bundle_exists', true);
    }

    /**
     * Get the production SSR server URL.
     *
     * @param string $path Path
     * @return string
     */
    public function getProductionUrl(string $path = '/'): string
    {
        if (!str_starts_with($path, '/')) {
            $path = '/' . $path;
        }

        $baseUrl = rtrim((string)Configure::read('InertiaCakephp.ssr.url', 'http://127.0.0.1:13714'), '/');

        return $baseUrl . $path;
    }

    /**
     * Get the hot SSR server URL.
     *
     * @param string $path Path
     * @return string
     */
    protected function getHotUrl(string $path = '/'): string
    {
        if (!str_starts_with($path, '/')) {
            $path = '/' . $path;
        }

        $configured = (string)Configure::read('InertiaCakephp.ssr.hot_url', '');
        $hotFile = $this->hotFile();
        $baseUrl = rtrim(trim($configured !== '' ? $configured : (string)($hotFile !== null ? file_get_contents($hotFile) : '')), '/');

        return $baseUrl . $path;
    }
}
