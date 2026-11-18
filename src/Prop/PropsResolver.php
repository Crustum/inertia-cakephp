<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\Prop;

use Cake\Collection\CollectionInterface;
use Cake\Core\Configure;
use Cake\Http\ServerRequest;
use Cake\Log\Log;
use Cake\Utility\Hash;
use Closure;
use Crustum\InertiaCakephp\DevTool\DevTool;
use Crustum\InertiaCakephp\Support\Header;
use GuzzleHttp\Promise\PromiseInterface;
use JsonSerializable;
use Throwable;

/**
 * Props resolver.
 *
 * Resolves shared and page props, collecting client metadata along the way.
 */
class PropsResolver
{
    use ResolvesCallablesTrait;

    /**
     * The current request instance.
     *
     * @var \Cake\Http\ServerRequest
     */
    protected ServerRequest $request;

    /**
     * The component being rendered.
     *
     * @var string
     */
    protected string $component;

    /**
     * Whether this is a partial request for the given component.
     *
     * @var bool
     */
    protected bool $isPartial;

    /**
     * Whether this is an Inertia request.
     *
     * @var bool
     */
    protected bool $isInertia;

    /**
     * The props to include in the partial response.
     *
     * @var array<int, string>|null
     */
    protected ?array $only;

    /**
     * The props to exclude from the partial response.
     *
     * @var array<int, string>|null
     */
    protected ?array $except;

    /**
     * The props that should have their merge state reset.
     *
     * @var array<int, string>
     */
    protected array $resetProps;

    /**
     * The once-props that the client has already loaded.
     *
     * @var array<int, string>
     */
    protected array $loadedOnceProps;

    /**
     * The deferred props grouped by their defer group.
     *
     * @var array<string, array<int, string>>
     */
    protected array $deferredProps = [];

    /**
     * The deferred props that were rescued during resolution.
     *
     * @var array<int, string>
     */
    protected array $rescuedProps = [];

    /**
     * The props that should be appended to existing client-side data.
     *
     * @var array<int, string>
     */
    protected array $mergeProps = [];

    /**
     * The props that should be prepended to existing client-side data.
     *
     * @var array<int, string>
     */
    protected array $prependProps = [];

    /**
     * The props that should be deep merged with existing client-side data.
     *
     * @var array<int, string>
     */
    protected array $deepMergeProps = [];

    /**
     * The key matching strategies for mergeable props.
     *
     * @var array<int, string>
     */
    protected array $matchPropsOn = [];

    /**
     * The scroll pagination metadata for each scroll prop.
     *
     * @var array<string, array{pageName: string, previousPage: int|string|null, nextPage: int|string|null, currentPage: int|string|null, reset: bool}>
     */
    protected array $scrollProps = [];

    /**
     * The once-prop metadata for each once prop.
     *
     * @var array<string, array{prop: string, expiresAt: int|null}>
     */
    protected array $onceProps = [];

    /**
     * The live update listeners for each live prop.
     *
     * @var array<string, array{listeners: array<int, array{channel: array{name: string, type: string}, events: array<int, string>}>, throttle?: int}>
     */
    protected array $liveProps = [];

    /**
     * The top-level keys of shared props.
     *
     * @var array<int, string>
     */
    protected array $sharedPropKeys = [];

    /**
     * Create a new props resolver instance.
     *
     * @param \Cake\Http\ServerRequest $request Current request
     * @param string $component Component name
     */
    public function __construct(ServerRequest $request, string $component)
    {
        $this->request = $request;
        $this->component = $component;

        $this->isPartial = $request->getHeaderLine(Header::PARTIAL_COMPONENT) === $component;
        $this->isInertia = $request->getHeaderLine(Header::INERTIA) !== '';
        $this->only = $this->parseHeader(Header::PARTIAL_ONLY);
        $this->except = $this->parseHeader(Header::PARTIAL_EXCEPT);
        $this->resetProps = $this->parseHeader(Header::RESET) ?? [];
        $this->loadedOnceProps = $this->parseHeader(Header::EXCEPT_ONCE_PROPS) ?? [];
    }

    /**
     * Resolve the given shared and page props, collecting their metadata.
     *
     * @param array<array-key, mixed> $shared Shared props
     * @param array<array-key, mixed> $props Page props
     * @return array{0: array<string, mixed>, 1: array<string, mixed>}
     */
    public function resolve(array $shared, array $props): array
    {
        $props = array_merge($this->resolveSharedProps($shared), $props);

        return [
            $this->resolveProps($this->unpackDotProps($props)),
            $this->buildMetadata(),
        ];
    }

    /**
     * Resolve the given broadcast props.
     *
     * @param array<array-key, mixed> $props Broadcast props
     * @param string $prefix Path prefix
     * @return array<array-key, mixed>
     */
    public function resolveBroadcastProps(array $props, string $prefix = ''): array
    {
        $props = $this->resolvePropertyProviders($props);
        $result = [];

        foreach ($props as $key => $value) {
            $path = $prefix === '' ? (string)$key : "{$prefix}.{$key}";
            $prop = $value;

            $value = $this->resolveValue($prop, $path, $props);

            if ($value !== $prop && $this->isPropType($value)) {
                $value = $this->resolveValue($value, $path, $props);
            }

            if (in_array($path, $this->rescuedProps, true)) {
                continue;
            }

            $result[$key] = is_array($value)
                ? $this->resolveBroadcastProps($value, $path)
                : $value;
        }

        return $result;
    }

    /**
     * Resolve shared property providers and collect shared prop keys.
     *
     * @param array<array-key, mixed> $shared Shared props
     * @return array<string, mixed>
     */
    protected function resolveSharedProps(array $shared): array
    {
        $resolved = $this->resolvePropertyProviders($shared);

        if (!Configure::read('InertiaCakephp.expose_shared_prop_keys', true)) {
            return $resolved;
        }

        foreach (array_keys($resolved) as $key) {
            $this->sharedPropKeys[] = str_contains((string)$key, '.')
                ? (string)strstr((string)$key, '.', true)
                : (string)$key;
        }

        $this->sharedPropKeys = array_values(array_unique($this->sharedPropKeys));

        return $resolved;
    }

    /**
     * Resolve ProvidesInertiaProperties instances into keyed props.
     *
     * @param array<array-key, mixed> $props Props
     * @return array<string, mixed>
     */
    protected function resolvePropertyProviders(array $props): array
    {
        $context = null;
        $result = [];

        foreach ($props as $key => $value) {
            if (is_numeric($key) && $value instanceof ProvidesInertiaProperties) {
                $context ??= new RenderContext($this->component, $this->request);

                /** @var array<string, mixed> $provided */
                $provided = collection($value->toInertiaProperties($context))->toArray();
                $result = array_merge($result, $provided);
            } else {
                $result[$key] = $value;
            }
        }

        return $result;
    }

    /**
     * Build the non-empty metadata arrays for the page response.
     *
     * @return array<string, mixed>
     */
    protected function buildMetadata(): array
    {
        return array_filter([
            'sharedProps' => $this->sharedPropKeys,
            'mergeProps' => $this->mergeProps,
            'prependProps' => $this->prependProps,
            'deepMergeProps' => $this->deepMergeProps,
            'matchPropsOn' => $this->matchPropsOn,
            'deferredProps' => $this->deferredProps,
            'rescuedProps' => $this->rescuedProps,
            'scrollProps' => $this->scrollProps,
            'onceProps' => $this->onceProps,
            'liveProps' => $this->liveProps,
        ], fn(array $value): bool => count($value) > 0);
    }

    /**
     * Recursively resolve the props tree, collecting metadata along the way.
     *
     * @param array<array-key, mixed> $props Props
     * @param string $prefix Path prefix
     * @param bool $parentWasResolved Parent was resolved outside partial filters
     * @return array<string, mixed>
     */
    protected function resolveProps(array $props, string $prefix = '', bool $parentWasResolved = false): array
    {
        $props = $this->resolvePropertyProviders($props);
        $result = [];

        foreach ($props as $key => $value) {
            $path = $prefix === '' ? (string)$key : "{$prefix}.{$key}";
            $prop = $value;

            if (!$this->shouldIncludeInPartialResponse($prop, $path, $parentWasResolved)) {
                continue;
            }

            if (!$this->isPartial && $this->excludeFromInitialResponse($prop, $path)) {
                continue;
            }

            $value = $this->resolveValue($prop, $path, $props);

            if (in_array($path, $this->rescuedProps, true)) {
                continue;
            }

            if ($value !== $prop && $this->isPropType($value)) {
                $prop = $value;

                if (!$this->isPartial && $this->excludeFromInitialResponse($prop, $path)) {
                    continue;
                }

                $value = $this->resolveValue($prop, $path, $props);
            }

            $this->collectMetadata($prop, $path, $parentWasResolved);

            DevTool::recorder($this->request)?->propResolved($path, $prop);

            $result[$key] = is_array($value)
                ? $this->resolveProps($value, $path, $parentWasResolved || !is_array($prop))
                : $value;
        }

        return $result;
    }

    /**
     * Determine if a prop should be included in a partial response.
     *
     * @param mixed $prop Prop value
     * @param string $path Prop path
     * @param bool $parentWasResolved Parent was resolved outside partial filters
     * @return bool
     */
    protected function shouldIncludeInPartialResponse(mixed $prop, string $path, bool $parentWasResolved): bool
    {
        if (!$this->isPartial || $this->bypassesPartialFiltering($prop, $parentWasResolved)) {
            return true;
        }

        return $this->pathMatchesPartialRequest($path);
    }

    /**
     * Determine if a prop is resolved independently of partial request filters.
     *
     * @param mixed $prop Prop value
     * @param bool $parentWasResolved Parent was resolved outside partial filters
     * @return bool
     */
    protected function bypassesPartialFiltering(mixed $prop, bool $parentWasResolved): bool
    {
        return $prop instanceof AlwaysProp || $parentWasResolved;
    }

    /**
     * Determine if the given path matches the current partial request.
     *
     * @param string $path Prop path
     * @return bool
     */
    protected function pathMatchesPartialRequest(string $path): bool
    {
        if ($this->only !== null && !$this->matchesOnly($path) && !$this->leadsToOnly($path)) {
            return false;
        }

        if ($this->except !== null && $this->matchesExcept($path)) {
            return false;
        }

        return true;
    }

    /**
     * Determine if a prop should be excluded from the initial page response.
     *
     * @param mixed $prop Prop value
     * @param string $path Prop path
     * @return bool
     */
    protected function excludeFromInitialResponse(mixed $prop, string $path): bool
    {
        if ($prop instanceof SupportsLiveUpdates && $prop->isLive()) {
            $this->collectLiveMetadata($path, $prop, false);
        }

        if ($prop instanceof IgnoreFirstLoad) {
            return $this->excludeIgnoredProp($prop, $path);
        }

        if ($prop instanceof Deferrable && $prop->shouldDefer()) {
            return $this->excludeDeferredProp($prop, $path);
        }

        if ($this->isInertia && $this->wasAlreadyLoadedByClient($prop, $path)) {
            return $this->excludeAlreadyLoadedProp($prop, $path);
        }

        return false;
    }

    /**
     * Exclude an IgnoreFirstLoad prop from the initial response.
     *
     * @param mixed $prop Prop value
     * @param string $path Prop path
     * @return bool
     */
    protected function excludeIgnoredProp(mixed $prop, string $path): bool
    {
        if (
            $prop instanceof Deferrable && $prop->shouldDefer()
            && !$this->wasAlreadyLoadedByClient($prop, $path)
        ) {
            $this->collectDeferredPropMetadata($path, $prop);
        }

        if ($prop instanceof Mergeable && $prop->shouldMerge()) {
            $this->collectMergeableMetadata($path, $prop);
        }

        if ($prop instanceof Onceable && $prop->shouldResolveOnce()) {
            $this->collectOnceMetadata($path, $prop);
        }

        return true;
    }

    /**
     * Exclude a deferred prop from the initial response.
     *
     * @param \Crustum\InertiaCakephp\Prop\Deferrable $prop Prop value
     * @param string $path Prop path
     * @return bool
     */
    protected function excludeDeferredProp(Deferrable $prop, string $path): bool
    {
        $this->collectDeferredPropMetadata($path, $prop);

        if ($prop instanceof Mergeable && $prop->shouldMerge()) {
            $this->collectMergeableMetadata($path, $prop);
        }

        return true;
    }

    /**
     * Exclude a once-prop that the client has already loaded.
     *
     * @param mixed $prop Prop value
     * @param string $path Prop path
     * @return bool
     */
    protected function excludeAlreadyLoadedProp(mixed $prop, string $path): bool
    {
        $this->collectOnceMetadata($path, $prop);

        return true;
    }

    /**
     * Determine if a once-prop has already been loaded by the client.
     *
     * @param mixed $prop Prop value
     * @param string $path Prop path
     * @return bool
     */
    protected function wasAlreadyLoadedByClient(mixed $prop, string $path): bool
    {
        return $prop instanceof Onceable
            && $prop->shouldResolveOnce()
            && !$prop->shouldBeRefreshed()
            && in_array($prop->getKey() ?? $path, $this->loadedOnceProps, true);
    }

    /**
     * Resolve a single prop value through the resolution pipeline.
     *
     * @param mixed $value Prop value
     * @param string $path Prop path
     * @param array<string, mixed> $siblings Sibling props
     * @return mixed
     */
    protected function resolveValue(mixed $value, string $path, array $siblings): mixed
    {
        $original = $value;

        if ($value instanceof ScrollProp) {
            $value->configureMergeIntent($this->request);
        }

        $shouldRescue = $value instanceof Rescuable && $value->shouldRescue();

        try {
            $value = $this->resolveCallable($value);

            if ($value instanceof ProvidesInertiaProperty) {
                $value = $value->toInertiaProperty(new PropertyContext($path, $siblings, $this->request));
            }

            if ($value instanceof ArrayableInterface) {
                $value = $value->toArray();
            }

            if ($value instanceof CollectionInterface) {
                $value = $value->toArray();
            }

            if ($this->isPromise($value)) {
                $value = $value->wait();
            }

            if ($value instanceof ResponsableInterface) {
                $response = $value->toResponse($this->request);

                if (is_object($response) && method_exists($response, 'getData')) {
                    $value = $response->getData(true);
                }
            }

            if ($value instanceof JsonSerializable) {
                $value = $value->jsonSerialize();
            }

            return $value;
        } catch (Throwable $throwable) {
            if (!$shouldRescue) {
                throw $throwable;
            }

            Log::error($throwable->getMessage(), ['exception' => $throwable, 'path' => $path]);

            $this->rescuedProps[] = $path;
            DevTool::recorder($this->request)?->propRescued($path, $original);

            return null;
        }
    }

    /**
     * Determine if the value is a Guzzle promise.
     *
     * @param mixed $value Value to check
     * @return bool
     */
    protected function isPromise(mixed $value): bool
    {
        return is_object($value)
            && interface_exists(PromiseInterface::class)
            && $value instanceof PromiseInterface;
    }

    /**
     * Determine if the value is a prop type.
     *
     * @param mixed $value Value to check
     * @return bool
     */
    protected function isPropType(mixed $value): bool
    {
        return $value instanceof AlwaysProp
            || $value instanceof Deferrable
            || $value instanceof IgnoreFirstLoad
            || $value instanceof SupportsLiveUpdates
            || $value instanceof Mergeable
            || $value instanceof Onceable;
    }

    /**
     * Collect metadata for a prop that will be included in the response.
     *
     * @param mixed $prop Prop value
     * @param string $path Prop path
     * @param bool $parentWasResolved Parent was resolved outside partial filters
     * @return void
     */
    protected function collectMetadata(mixed $prop, string $path, bool $parentWasResolved): void
    {
        if ($prop instanceof Mergeable && $prop->shouldMerge()) {
            $this->collectMergeableMetadata($path, $prop);
        }

        if ($prop instanceof ScrollProp) {
            $this->collectScrollMetadata($path, $prop);
        }

        if ($prop instanceof Onceable && $prop->shouldResolveOnce()) {
            $this->collectOnceMetadata($path, $prop);
        }

        if ($prop instanceof SupportsLiveUpdates && $prop->isLive()) {
            $this->collectLiveMetadata($path, $prop, $parentWasResolved);
        }
    }

    /**
     * Collect the deferred prop and its group.
     *
     * @param string $path Prop path
     * @param \Crustum\InertiaCakephp\Prop\Deferrable $prop Prop value
     * @return void
     */
    protected function collectDeferredPropMetadata(string $path, Deferrable $prop): void
    {
        $this->deferredProps[$prop->group()][] = $path;
    }

    /**
     * Collect the merge strategy for a mergeable prop.
     *
     * @param string $path Prop path
     * @param \Crustum\InertiaCakephp\Prop\Mergeable $prop Prop value
     * @return void
     */
    protected function collectMergeableMetadata(string $path, Mergeable $prop): void
    {
        if (in_array($path, $this->resetProps, true)) {
            return;
        }

        if ($this->isPartial && !$this->isIncludedInPartialMetadata($path)) {
            return;
        }

        if ($prop->shouldDeepMerge()) {
            $this->deepMergeProps[] = $path;
        } elseif ($prop->appendsAtRoot()) {
            $this->mergeProps[] = $path;
        } elseif ($prop->prependsAtRoot()) {
            $this->prependProps[] = $path;
        } else {
            foreach ($prop->appendsAtPaths() as $appendPath) {
                $this->mergeProps[] = "{$path}.{$appendPath}";
            }

            foreach ($prop->prependsAtPaths() as $prependPath) {
                $this->prependProps[] = "{$path}.{$prependPath}";
            }
        }

        foreach ($prop->matchesOn() as $strategy) {
            $this->matchPropsOn[] = "{$path}.{$strategy}";
        }
    }

    /**
     * Collect scroll pagination metadata.
     *
     * @param string $path Prop path
     * @param \Crustum\InertiaCakephp\Prop\ScrollProp<mixed> $prop Prop value
     * @return void
     */
    protected function collectScrollMetadata(string $path, ScrollProp $prop): void
    {
        $this->scrollProps[$path] = [
            ...$prop->metadata(),
            'reset' => in_array($path, $this->resetProps, true),
        ];
    }

    /**
     * Collect once-prop metadata.
     *
     * @param string $path Prop path
     * @param mixed $prop Prop value
     * @return void
     */
    protected function collectOnceMetadata(string $path, mixed $prop): void
    {
        if (!$prop instanceof Onceable || !$prop->shouldResolveOnce()) {
            return;
        }

        if ($this->isPartial && !$this->isIncludedInPartialMetadata($path)) {
            return;
        }

        $this->onceProps[$prop->getKey() ?? $path] = [
            'prop' => $path,
            'expiresAt' => $prop->expiresAt(),
        ];
    }

    /**
     * Collect the live update listeners for a live prop.
     *
     * @param string $path Prop path
     * @param \Crustum\InertiaCakephp\Prop\SupportsLiveUpdates $prop Prop value
     * @param bool $parentWasResolved Parent was resolved outside partial filters
     * @return void
     */
    protected function collectLiveMetadata(string $path, SupportsLiveUpdates $prop, bool $parentWasResolved): void
    {
        if (
            $this->isPartial
            && !$this->bypassesPartialFiltering($prop, $parentWasResolved)
            && !$this->isIncludedInPartialMetadata($path)
        ) {
            return;
        }

        $this->liveProps[$path] = [
            'listeners' => $prop->liveListeners(),
        ];

        if ($prop->liveThrottle() !== null) {
            $this->liveProps[$path]['throttle'] = $prop->liveThrottle();
        }
    }

    /**
     * Determine if the path should contribute metadata during a partial request.
     *
     * @param string $path Prop path
     * @return bool
     */
    protected function isIncludedInPartialMetadata(string $path): bool
    {
        if ($this->only !== null && !$this->matchesOnly($path)) {
            return false;
        }

        if ($this->except !== null && $this->matchesExcept($path)) {
            return false;
        }

        return true;
    }

    /**
     * Determine if the path matches or is a descendant of an "only" filter path.
     *
     * @param string $path Prop path
     * @return bool
     */
    protected function matchesOnly(string $path): bool
    {
        foreach ($this->only ?? [] as $onlyPath) {
            if ($this->pathIsSameOrDescendant($path, $onlyPath)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Determine if the path is an ancestor of an "only" filter path.
     *
     * @param string $path Prop path
     * @return bool
     */
    protected function leadsToOnly(string $path): bool
    {
        foreach ($this->only ?? [] as $onlyPath) {
            if (str_starts_with($onlyPath, "{$path}.")) {
                return true;
            }
        }

        return false;
    }

    /**
     * Determine if the path matches or is a descendant of an "except" filter path.
     *
     * @param string $path Prop path
     * @return bool
     */
    protected function matchesExcept(string $path): bool
    {
        foreach ($this->except ?? [] as $exceptPath) {
            if ($this->pathIsSameOrDescendant($path, $exceptPath)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Determine if a dot path matches another path or belongs to its subtree.
     *
     * @param string $path Prop path
     * @param string $parent Parent path
     * @return bool
     */
    protected function pathIsSameOrDescendant(string $path, string $parent): bool
    {
        return $path === $parent || str_starts_with($path, "{$parent}.");
    }

    /**
     * Unpack top-level dot-notation keys into nested arrays.
     *
     * @param array<array-key, mixed> $props Props
     * @return array<array-key, mixed>
     */
    protected function unpackDotProps(array $props): array
    {
        foreach ($props as $key => $value) {
            if (!is_string($key) || !str_contains($key, '.')) {
                continue;
            }

            if ($value instanceof Closure) {
                $value = $this->resolveCallable($value);
            }

            if ($value instanceof ArrayableInterface || $value instanceof CollectionInterface) {
                $value = $value->toArray();
            }

            $this->ensurePathIsTraversable($props, $key);
            $props = Hash::insert($props, $key, $value);
            unset($props[$key]);
        }

        return $props;
    }

    /**
     * Resolve closures and Arrayable values along the intermediate segments.
     *
     * @param array<array-key, mixed> $props Props
     * @param string $dotKey Dot-notation key
     * @return void
     */
    protected function ensurePathIsTraversable(array &$props, string $dotKey): void
    {
        $segments = explode('.', $dotKey);
        array_pop($segments);

        $current = &$props;

        foreach ($segments as $segment) {
            if (!isset($current[$segment])) {
                return;
            }

            if ($current[$segment] instanceof Closure) {
                $current[$segment] = $this->resolveCallable($current[$segment]);
            }

            if ($current[$segment] instanceof ArrayableInterface || $current[$segment] instanceof CollectionInterface) {
                $current[$segment] = $current[$segment]->toArray();
            }

            if (!is_array($current[$segment])) {
                return;
            }

            $current = &$current[$segment];
        }
    }

    /**
     * Parse a comma-separated header value into an array.
     *
     * @param string $key Header name
     * @return array<int, string>|null
     */
    protected function parseHeader(string $key): ?array
    {
        $value = $this->request->getHeaderLine($key);

        return array_filter(explode(',', $value)) ?: null;
    }
}
