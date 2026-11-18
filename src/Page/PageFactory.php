<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\Page;

use BackedEnum;
use Cake\Core\Configure;
use Cake\Http\Response;
use Cake\Http\ServerRequest;
use Cake\Routing\Router;
use Closure;
use Crustum\Broadcasting\Channel\Channel;
use Crustum\InertiaCakephp\DevTool\DevTool;
use Crustum\InertiaCakephp\Exception\ComponentNotFoundException;
use Crustum\InertiaCakephp\Http\ExceptionResponse;
use Crustum\InertiaCakephp\Prop\AlwaysProp;
use Crustum\InertiaCakephp\Prop\ArrayableInterface;
use Crustum\InertiaCakephp\Prop\DeferProp;
use Crustum\InertiaCakephp\Prop\LiveProp;
use Crustum\InertiaCakephp\Prop\MergeProp;
use Crustum\InertiaCakephp\Prop\OnceProp;
use Crustum\InertiaCakephp\Prop\OptionalProp;
use Crustum\InertiaCakephp\Prop\PropsResolver;
use Crustum\InertiaCakephp\Prop\ProvidesInertiaProperties;
use Crustum\InertiaCakephp\Prop\ProvidesScrollMetadata;
use Crustum\InertiaCakephp\Prop\ResolvesCallablesTrait;
use Crustum\InertiaCakephp\Prop\ScrollProp;
use Crustum\InertiaCakephp\Ssr\ConfiguresSsrRequests;
use Crustum\InertiaCakephp\Ssr\DisablesSsr;
use Crustum\InertiaCakephp\Ssr\ExcludesSsrPaths;
use Crustum\InertiaCakephp\Ssr\Gateway;
use Crustum\InertiaCakephp\Support\ContainerRegistry;
use Crustum\InertiaCakephp\Support\Header;
use Crustum\InertiaCakephp\Support\SessionKey;
use InvalidArgumentException;
use LogicException;
use Throwable;
use UnitEnum;

/**
 * Page factory.
 *
 * Builds Inertia pages and their HTTP responses. Core protocol code reads
 * the Inertia header directly; the `inertia` request detector (P4) is sugar
 * for application code.
 */
class PageFactory
{
    use ResolvesCallablesTrait;

    /**
     * The name of the root view.
     *
     * @var string
     */
    protected string $rootView = 'app';

    /**
     * The shared properties.
     *
     * @var array<array-key, mixed>
     */
    protected array $sharedProps = [];

    /**
     * The asset version.
     *
     * @var \Closure|string|null
     */
    protected Closure|string|null $version = null;

    /**
     * Indicates if the browser history should be cleared.
     *
     * @var bool
     */
    protected bool $clearHistory = false;

    /**
     * Indicates if the browser history should be encrypted.
     *
     * @var bool|null
     */
    protected ?bool $encryptHistory = null;

    /**
     * Indicates if the URL fragment should be preserved across redirects.
     *
     * @var bool
     */
    protected bool $preserveFragment = false;

    /**
     * The URL resolver callback.
     *
     * @var \Closure|null
     */
    protected ?Closure $urlResolver = null;

    /**
     * Flash data staged without a request.
     *
     * @var array<string, mixed>
     */
    protected array $pendingFlash = [];

    /**
     * The component transformer callback.
     *
     * @var \Closure|null
     */
    protected ?Closure $componentTransformer = null;

    /**
     * Set the root view template for Inertia responses.
     *
     * @param string $name View name
     * @return void
     */
    public function setRootView(string $name): void
    {
        $this->rootView = $name;
    }

    /**
     * Get the root view template for Inertia responses.
     *
     * @return string
     */
    public function getRootView(): string
    {
        return $this->rootView;
    }

    /**
     * Share data across all Inertia responses.
     *
     * @param \Crustum\InertiaCakephp\Prop\ArrayableInterface|\Crustum\InertiaCakephp\Prop\ProvidesInertiaProperties|array<array-key, mixed>|string $key Key, map, or provider
     * @param mixed $value Value
     * @return void
     */
    public function share(string|array|ArrayableInterface|ProvidesInertiaProperties $key, mixed $value = null): void
    {
        if (is_array($key)) {
            $this->sharedProps = array_merge($this->sharedProps, $key);
        } elseif ($key instanceof ArrayableInterface) {
            $this->sharedProps = array_merge($this->sharedProps, $key->toArray());
        } elseif ($key instanceof ProvidesInertiaProperties) {
            $this->sharedProps = array_merge($this->sharedProps, [$key]);
        } else {
            $this->sharedProps[$key] = $value;
        }

        if (is_array($key)) {
            $keys = array_keys($key);
        } elseif (is_string($key)) {
            $keys = [$key];
        } else {
            $keys = [];
        }

        if ($keys !== []) {
            DevTool::recorder()?->propsShared($keys);
        }
    }

    /**
     * Get the shared data.
     *
     * @param string|null $key Key or null for all
     * @param mixed $default Default value
     * @return mixed
     */
    public function getShared(?string $key = null, mixed $default = null): mixed
    {
        if ($key !== null) {
            return $this->sharedProps[$key] ?? $default;
        }

        return $this->sharedProps;
    }

    /**
     * Flush all shared data.
     *
     * @return void
     */
    public function flushShared(): void
    {
        $this->sharedProps = [];
    }

    /**
     * Set the asset version.
     *
     * @param \Closure|string|null $version Version
     * @return void
     */
    public function version(Closure|string|null $version): void
    {
        $this->version = $version;
    }

    /**
     * Get the asset version.
     *
     * @return string
     */
    public function getVersion(): string
    {
        $version = $this->version instanceof Closure
            ? $this->resolveCallable($this->version)
            : $this->version;

        return (string)$version;
    }

    /**
     * Set the URL resolver.
     *
     * @param \Closure|null $urlResolver URL resolver
     * @return void
     */
    public function resolveUrlUsing(?Closure $urlResolver = null): void
    {
        $this->urlResolver = $urlResolver;
    }

    /**
     * Set the component transformer.
     *
     * @param \Closure|null $componentTransformer Component transformer
     * @return void
     */
    public function transformComponentUsing(?Closure $componentTransformer = null): void
    {
        $this->componentTransformer = $componentTransformer;
    }

    /**
     * Clear the browser history on the next visit.
     *
     * @return void
     */
    public function clearHistory(): void
    {
        $this->clearHistory = true;
    }

    /**
     * Preserve the URL fragment across the next redirect.
     *
     * @return void
     */
    public function preserveFragment(): void
    {
        $this->preserveFragment = true;
    }

    /**
     * Encrypt the browser history.
     *
     * @param bool $encrypt Flag value
     * @return void
     */
    public function encryptHistory(bool $encrypt = true): void
    {
        $this->encryptHistory = $encrypt;
    }

    /**
     * Disable server-side rendering, optionally based on a condition.
     *
     * @param \Closure|bool $condition Condition
     * @return void
     */
    public function disableSsr(Closure|bool $condition = true): void
    {
        $gateway = ContainerRegistry::getInstance()->get(Gateway::class);

        if (!$gateway instanceof DisablesSsr) {
            throw new LogicException('The configured SSR gateway does not support disabling server-side rendering conditionally.');
        }

        $gateway->disable($condition);
    }

    /**
     * Exclude the given paths from server-side rendering.
     *
     * @param array<int, string>|string $paths Paths
     * @return void
     */
    public function withoutSsr(array|string $paths): void
    {
        $gateway = ContainerRegistry::getInstance()->get(Gateway::class);

        if (!$gateway instanceof ExcludesSsrPaths) {
            throw new LogicException('The configured SSR gateway does not support excluding paths from server-side rendering.');
        }

        $gateway->except($paths);
    }

    /**
     * Configure the HTTP request that is sent to the SSR server.
     *
     * @param \Closure|null $callback Configurator
     * @return void
     */
    public function configureSsrRequestUsing(?Closure $callback = null): void
    {
        $gateway = ContainerRegistry::getInstance()->get(Gateway::class);

        if (!$gateway instanceof ConfiguresSsrRequests) {
            throw new LogicException('The configured SSR gateway does not support configuring server-side rendering requests.');
        }

        $gateway->configureRequestUsing($callback);
    }

    /**
     * Create an optional property.
     *
     * @param callable $callback Resolver callback
     * @return \Crustum\InertiaCakephp\Prop\OptionalProp
     */
    public function optional(callable $callback): OptionalProp
    {
        return new OptionalProp($callback);
    }

    /**
     * Create a deferred property.
     *
     * @param callable $callback Resolver callback
     * @param string $group Defer group
     * @param bool $rescue Rescue resolution errors
     * @return \Crustum\InertiaCakephp\Prop\DeferProp
     */
    public function defer(callable $callback, string $group = 'default', bool $rescue = false): DeferProp
    {
        return new DeferProp($callback, $group, $rescue);
    }

    /**
     * Create a merge property.
     *
     * @param mixed $value Property value
     * @return \Crustum\InertiaCakephp\Prop\MergeProp
     */
    public function merge(mixed $value): MergeProp
    {
        return new MergeProp($value);
    }

    /**
     * Create a deep merge property.
     *
     * @param mixed $value Property value
     * @return \Crustum\InertiaCakephp\Prop\MergeProp
     */
    public function deepMerge(mixed $value): MergeProp
    {
        return (new MergeProp($value))->deepMerge();
    }

    /**
     * Create an always property.
     *
     * @param mixed $value Property value
     * @return \Crustum\InertiaCakephp\Prop\AlwaysProp
     */
    public function always(mixed $value): AlwaysProp
    {
        return new AlwaysProp($value);
    }

    /**
     * Create a scroll property.
     *
     * @param mixed $value Property value
     * @param string $wrapper Wrapper key
     * @param \Crustum\InertiaCakephp\Prop\ProvidesScrollMetadata|callable|null $metadata Metadata provider
     * @return \Crustum\InertiaCakephp\Prop\ScrollProp<mixed>
     */
    public function scroll(
        mixed $value,
        string $wrapper = 'data',
        ProvidesScrollMetadata|callable|null $metadata = null,
    ): ScrollProp {
        return new ScrollProp($value, $wrapper, $metadata);
    }

    /**
     * Create a live property.
     *
     * @param mixed $value Property value
     * @param object|array<int, object|class-string|string>|class-string|string|null $on Events to listen for
     * @param \Crustum\Broadcasting\Channel\Channel|array<int, string|\Crustum\Broadcasting\Channel\Channel>|string|null $channel Channels to listen on
     * @param int|null $throttle Throttle in milliseconds
     * @return \Crustum\InertiaCakephp\Prop\LiveProp
     */
    public function live(mixed $value, mixed $on = null, string|Channel|array|null $channel = null, ?int $throttle = null): LiveProp
    {
        return new LiveProp($value, $on, $channel, $throttle);
    }

    /**
     * Create an once property.
     *
     * @param callable $value Resolver callback
     * @return \Crustum\InertiaCakephp\Prop\OnceProp
     */
    public function once(callable $value): OnceProp
    {
        return new OnceProp($value);
    }

    /**
     * Create and share an once property.
     *
     * @param string $key Shared key
     * @param callable $callback Resolver callback
     * @return \Crustum\InertiaCakephp\Prop\OnceProp
     */
    public function shareOnce(string $key, callable $callback): OnceProp
    {
        $prop = new OnceProp($callback);
        $this->share($key, $prop);

        return $prop;
    }

    /**
     * Find the component or fail.
     *
     * @param string $component Component name
     * @return void
     */
    protected function findComponentOrFail(string $component): void
    {
        if (!$this->findComponent($component)) {
            throw new ComponentNotFoundException("Inertia page component [{$component}] not found.");
        }
    }

    /**
     * Find the component file under the configured pages paths.
     *
     * @param string $component Component name
     * @return bool
     */
    protected function findComponent(string $component): bool
    {
        $paths = (array)Configure::read('InertiaCakephp.pages.paths', []);
        $extensions = (array)Configure::read('InertiaCakephp.pages.extensions', ['js', 'vue']);

        foreach ($paths as $path) {
            foreach ($extensions as $extension) {
                if (file_exists(rtrim((string)$path, DS) . DS . $component . '.' . $extension)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Transform the component name.
     *
     * @param mixed $component Component name
     * @return mixed
     */
    protected function transformComponent(mixed $component): mixed
    {
        if (!$this->componentTransformer instanceof Closure) {
            return $component;
        }

        $transformer = $this->componentTransformer;

        return $transformer($component) ?? $component;
    }

    /**
     * Create an Inertia page.
     *
     * @param \BackedEnum|\UnitEnum|string $component Component name
     * @param \Crustum\InertiaCakephp\Prop\ArrayableInterface|\Crustum\InertiaCakephp\Prop\ProvidesInertiaProperties|array<array-key, mixed> $props Props
     * @return \Crustum\InertiaCakephp\Page\Page
     */
    public function render(BackedEnum|UnitEnum|string $component, array|ArrayableInterface|ProvidesInertiaProperties $props = []): Page
    {
        $component = $this->transformComponent($component);

        $component = match (true) {
            $component instanceof BackedEnum => $component->value,
            $component instanceof UnitEnum => $component->name,
            default => $component,
        };

        if (!is_string($component)) {
            throw new InvalidArgumentException('Component argument must be of type string or a string BackedEnum');
        }

        if (Configure::read('InertiaCakephp.pages.ensure_pages_exist', false)) {
            $this->findComponentOrFail($component);
        }

        if ($props instanceof ArrayableInterface) {
            $props = $props->toArray();
        } elseif ($props instanceof ProvidesInertiaProperties) {
            $props = [$props];
        }

        $page = new Page(
            $component,
            $this->sharedProps,
            $props,
            $this->rootView,
            $this->getVersion(),
            $this->clearHistory,
            $this->encryptHistory ?? (bool)Configure::read('InertiaCakephp.history.encrypt', false),
            $this->preserveFragment,
            $this->urlResolver,
            (bool)Configure::read('InertiaCakephp.preserve_big_integers', false),
        );

        $page->setPendingFlash($this->pendingFlash);

        $this->pendingFlash = [];

        DevTool::recorder()?->pageRendering($component, $page, $this->sharedProps);

        return $page;
    }

    /**
     * Convert the page to its array form.
     *
     * @param \Crustum\InertiaCakephp\Page\Page $page Page
     * @param \Cake\Http\ServerRequest $request Current request
     * @return array<string, mixed>
     */
    public function toArray(Page $page, ServerRequest $request): array
    {
        return $page->toArray($request);
    }

    /**
     * Create an HTTP response for the page.
     *
     * Non-Inertia visits render through the View layer (P4).
     *
     * @param \Crustum\InertiaCakephp\Page\Page $page Page
     * @param \Cake\Http\ServerRequest $request Current request
     * @return \Cake\Http\Response
     */
    public function toCakeResponse(Page $page, ServerRequest $request): Response
    {
        if ($request->getHeaderLine(Header::INERTIA) === '') {
            throw new LogicException('Initial visits render through the View layer.');
        }

        $body = json_encode($page->toArray($request), JSON_THROW_ON_ERROR);

        return (new Response())
            ->withType('application/json')
            ->withStringBody($body)
            ->withHeader(Header::INERTIA, 'true');
    }

    /**
     * Resolve props for a broadcast payload.
     *
     * @param array<array-key, mixed> $props Props
     * @param \Cake\Http\ServerRequest|null $request Current request
     * @return array{__inertia: array{props: array<array-key, mixed>}}
     */
    public function broadcastProps(array $props, ?ServerRequest $request = null): array
    {
        $request ??= Router::getRequest() ?? new ServerRequest();
        $resolver = new PropsResolver($request, '');

        return [
            '__inertia' => [
                'props' => $resolver->resolveBroadcastProps($props),
            ],
        ];
    }

    /**
     * Create an Inertia location response.
     *
     * @param \Cake\Http\Response|string $url URL or redirect response
     * @param \Cake\Http\ServerRequest|null $request Current request
     * @return \Cake\Http\Response
     */
    public function location(string|Response $url, ?ServerRequest $request = null): Response
    {
        $target = $url instanceof Response ? $url->getHeaderLine('Location') : $url;
        if ($target === '') {
            $target = '/';
        }

        $request ??= Router::getRequest();

        if ($request instanceof ServerRequest && $request->getHeaderLine(Header::INERTIA) !== '') {
            return (new Response())
                ->withStatus(409)
                ->withHeader(Header::LOCATION, $target);
        }

        return (new Response())->withStatus(302)->withLocation($target);
    }

    /**
     * Flash data to be included with the next response.
     *
     * @param \BackedEnum|\UnitEnum|array<string, mixed>|string $key Key or map
     * @param mixed $value Value
     * @param \Cake\Http\ServerRequest|null $request Current request
     * @return static
     */
    public function flash(BackedEnum|UnitEnum|string|array $key, mixed $value = null, ?ServerRequest $request = null): static
    {
        if (is_array($key)) {
            $flash = $key;
        } else {
            $key = match (true) {
                $key instanceof BackedEnum => (string)$key->value,
                $key instanceof UnitEnum => $key->name,
                default => $key,
            };

            $flash = [$key => $value];
        }

        $request ??= Router::getRequest();

        if (!$request instanceof ServerRequest) {
            $this->pendingFlash = array_merge($this->pendingFlash, $flash);

            return $this;
        }

        $session = $request->getSession();
        $session->write(SessionKey::FLASH_DATA, [
            ...$this->getFlashed($request),
            ...$flash,
        ]);

        return $this;
    }

    /**
     * Create a new redirect response to the previous location.
     *
     * Resolution order (first hit wins):
     * 1. Same-origin referer (`ServerRequest::referer(true)` — strips the
     *    host, drops external URLs).
     * 2. Relative `Referer` header (`/path...`). Accepted because a relative
     *    target cannot leave the origin; keeps BC with callers that only set
     *    the header (tests, non-standard clients) where `referer(true)` reads
     *    `HTTP_REFERER` env and would miss it.
     * 3. `inertia.previous_url` from the session (written by the middleware
     *    on GET Inertia visits when `store_previous_url` is enabled).
     * 4. `$fallback` (`false` keeps the historic `'/'` default for BC).
     *
     * Step 2 intentionally does NOT accept absolute URLs: an absolute
     * external `Referer` must fall through to the session/fallback instead of
     * becoming an open-redirect `Location`.
     *
     * @param \Cake\Http\ServerRequest|null $request Current request
     * @param int $status Status code
     * @param string|false $fallback Fallback URL
     * @return \Cake\Http\Response
     */
    public function back(?ServerRequest $request = null, int $status = 302, string|false $fallback = false): Response
    {
        $request ??= Router::getRequest();
        $target = $request?->referer(true);
        if ($target === null || $target === '') {
            $header = $request?->getHeaderLine('Referer');
            if (is_string($header) && str_starts_with($header, '/')) {
                $target = $header;
            }
        }

        if ($target === null || $target === '') {
            $stored = $request?->getSession()->read('inertia.previous_url');
            if (is_string($stored) && $stored !== '') {
                $target = $stored;
            }
        }

        if ($target === null || $target === '') {
            $target = $fallback !== false ? $fallback : '/';
        }

        return (new Response())->withStatus($status)->withLocation($target);
    }

    /**
     * Retrieve the flashed data from the session.
     *
     * @param \Cake\Http\ServerRequest|null $request Current request
     * @return array<string, mixed>
     */
    public function getFlashed(?ServerRequest $request = null): array
    {
        $request ??= Router::getRequest();

        if (!$request instanceof ServerRequest) {
            return [];
        }

        return (array)$request->getSession()->read(SessionKey::FLASH_DATA, []);
    }

    /**
     * Retrieve and remove the flashed data from the session.
     *
     * @param \Cake\Http\ServerRequest|null $request Current request
     * @return array<string, mixed>
     */
    public function pullFlashed(?ServerRequest $request = null): array
    {
        $request ??= Router::getRequest();

        if (!$request instanceof ServerRequest) {
            return [];
        }

        return (array)$request->getSession()->consume(SessionKey::FLASH_DATA);
    }

    /**
     * The exception handler callback.
     *
     * @var \Closure|null
     */
    protected ?Closure $exceptionHandler = null;

    /**
     * Register a callback to handle HTTP exceptions for Inertia requests.
     *
     * @param callable $callback Callback receiving the exception response
     * @return void
     */
    public function handleExceptionsUsing(callable $callback): void
    {
        $this->exceptionHandler = $callback(...);
    }

    /**
     * Handle an HTTP exception for an Inertia request.
     *
     * @param \Throwable $exception Exception
     * @param \Cake\Http\ServerRequest $request Current request
     * @param int $status Status code
     * @return \Cake\Http\Response|null Null when no handler renders a page
     */
    public function handleException(Throwable $exception, ServerRequest $request, int $status = 500): ?Response
    {
        if (!$this->exceptionHandler instanceof Closure) {
            return null;
        }

        $handler = $this->exceptionHandler;
        $result = $handler(new ExceptionResponse(
            $exception,
            $request,
            (new Response())->withStatus($status),
            $this,
        ));

        if ($result instanceof ExceptionResponse) {
            return $result->toCakeResponse($request);
        }

        return $result instanceof Response ? $result : null;
    }
}
