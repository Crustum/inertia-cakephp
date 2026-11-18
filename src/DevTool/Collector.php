<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\DevTool;

use Cake\Utility\Hash;
use Crustum\InertiaCakephp\DevTool\Data\PropType;

/**
 * Prop collector.
 */
class Collector
{
    /**
     * Prop metadata by path.
     *
     * @var array<string, array<string, mixed>>
     */
    protected array $props = [];

    /**
     * Render source.
     *
     * @var array{file: string, line: int}|null
     */
    protected ?array $renderSource = null;

    /**
     * Share sources by key.
     *
     * @var array<string, array{file: string, line: int}>
     */
    protected array $shareSources = [];

    /**
     * Route data.
     *
     * @var array{name: string|null, uri: string, method: string}|null
     */
    protected ?array $route = null;

    /**
     * Top-level shared keys.
     *
     * @var array<int, string>
     */
    protected array $sharedKeys = [];

    /**
     * Route action.
     *
     * @var string|null
     */
    protected ?string $routeAction = null;

    /**
     * Route action source.
     *
     * @var array{file: string, line: int}|null
     */
    protected ?array $actionSource = null;

    /**
     * Component path.
     *
     * @var string|null
     */
    protected ?string $componentPath = null;

    /**
     * Resolved page props.
     *
     * @var array<string, mixed>
     */
    protected array $resolvedProps = [];

    /**
     * Create a new collector instance.
     *
     * @param string $component Component name
     * @param \Crustum\InertiaCakephp\DevTool\SourceLocator $sourceLocator Source locator
     */
    public function __construct(protected string $component, protected SourceLocator $sourceLocator)
    {
    }

    /**
     * Set the render source.
     *
     * @param string|null $file File
     * @param int|null $line Line
     * @return void
     */
    public function setRenderSource(?string $file, ?int $line): void
    {
        if ($file !== null && $line !== null) {
            $this->renderSource = ['file' => $file, 'line' => $line];
        }
    }

    /**
     * Set the share sources.
     *
     * @param array<string, array{file: string, line: int}> $sources Sources
     * @return void
     */
    public function setShareSources(array $sources): void
    {
        $this->shareSources = $sources;
    }

    /**
     * Set the route.
     *
     * @param string|null $name Route name
     * @param string $uri Route URI
     * @param string $method HTTP method
     * @return void
     */
    public function setRoute(?string $name, string $uri, string $method): void
    {
        $this->route = [
            'name' => $name,
            'uri' => $uri,
            'method' => $method,
        ];
    }

    /**
     * Set which top-level prop keys came from shared props.
     *
     * @param array<int, string> $keys Keys
     * @return void
     */
    public function setSharedKeys(array $keys): void
    {
        $this->sharedKeys = $keys;
    }

    /**
     * Record a prop's metadata.
     *
     * @param string $path Prop path
     * @param \Crustum\InertiaCakephp\DevTool\Data\PropType|null $inertiaType Inertia type
     * @param string|null $deferGroup Defer group
     * @param bool $reset Reset
     * @param bool $once Once
     * @param bool $live Live
     * @param string|null $mergeDirection Merge direction
     * @param bool $deepMerge Deep merge
     * @param bool $rescued Rescued
     * @return void
     */
    public function addProp(
        string $path,
        ?PropType $inertiaType = null,
        ?string $deferGroup = null,
        bool $reset = false,
        bool $once = false,
        bool $live = false,
        ?string $mergeDirection = null,
        bool $deepMerge = false,
        bool $rescued = false,
    ): void {
        $this->props[$path] = [
            'shared' => in_array($path, $this->sharedKeys, true),
            'inertiaType' => $inertiaType?->value,
        ];

        if ($deferGroup !== null) {
            $this->props[$path]['deferGroup'] = $deferGroup;
        }

        if (isset($this->shareSources[$path])) {
            $this->props[$path]['shareSource'] = $this->shareSources[$path];
        }

        if ($reset) {
            $this->props[$path]['reset'] = true;
        }

        if ($once) {
            $this->props[$path]['once'] = true;
        }

        if ($live) {
            $this->props[$path]['live'] = true;
        }

        if ($mergeDirection !== null) {
            $this->props[$path]['mergeDirection'] = $mergeDirection;
        }

        if ($deepMerge) {
            $this->props[$path]['deepMerge'] = true;
        }

        if ($rescued) {
            $this->props[$path]['rescued'] = true;
        }
    }

    /**
     * Store the route action and resolve its source location.
     *
     * @param string|null $action Action
     * @param mixed $uses Uses
     * @return void
     */
    public function setRouteAction(?string $action, mixed $uses = null): void
    {
        if ($action === null) {
            return;
        }

        $this->routeAction = $action;

        $this->actionSource = $this->sourceLocator->resolveActionSource($action, $uses);
    }

    /**
     * Store the resolved file path of the frontend component.
     *
     * @param string|null $path Path
     * @return void
     */
    public function setComponentPath(?string $path): void
    {
        if ($path !== null) {
            $this->componentPath = $path;
        }
    }

    /**
     * Store the resolved page props.
     *
     * @param array<string, mixed> $props Props
     * @return void
     */
    public function setResolvedProps(array $props): void
    {
        $this->resolvedProps = $props;
    }

    /**
     * Scan the render source file to find the line number of each non-shared prop key.
     *
     * @return void
     */
    protected function resolveRenderPropLines(): void
    {
        if ($this->renderSource === null) {
            return;
        }

        /** @var \Cake\Collection\CollectionInterface<string, array<string, mixed>> $collection */
        $collection = collection($this->props);

        $renderProps = $collection
            ->reject(fn(array $info): bool => $info['shared'] || isset($info['shareSource']))
            ->keys()
            ->toList();

        if ($renderProps === []) {
            return;
        }

        foreach ($renderProps as $propKey) {
            $line = $this->sourceLocator->findPropKeyLine(
                $this->renderSource['file'],
                $this->renderSource['line'],
                $propKey,
            );

            if ($line !== null) {
                $this->props[$propKey]['renderSource'] = [
                    'file' => $this->renderSource['file'],
                    'line' => $line,
                ];
            }
        }
    }

    /**
     * Drop deep prop paths that carry no devtools metadata.
     *
     * @return array<string, array<string, mixed>>
     */
    protected function pruneProps(): array
    {
        /** @var \Cake\Collection\CollectionInterface<string, array<string, mixed>> $collection */
        $collection = collection($this->props);

        return $collection
            ->filter(fn(array $meta, string $path): bool => !str_contains($path, '.') || $this->propHasMetadata($meta))
            ->toArray();
    }

    /**
     * Determine if prop metadata is worth keeping.
     *
     * @param array<string, mixed> $meta Meta
     * @return bool
     */
    protected function propHasMetadata(array $meta): bool
    {
        return $meta['shared'] === true
            || $meta['inertiaType'] !== null
            || count($meta) > 2;
    }

    /**
     * Pluck the value backing each metadata node.
     *
     * @param array<int, string> $paths Paths
     * @return array<string, mixed>
     */
    protected function extractPropValues(array $paths): array
    {
        if ($this->resolvedProps === []) {
            return [];
        }

        $normalized = $this->normalizePropValues($this->resolvedProps);
        $values = [];

        foreach ($paths as $path) {
            if (Hash::check($normalized, $path)) {
                $values[$path] = Hash::get($normalized, $path);
            }
        }

        return $values;
    }

    /**
     * Cast the resolved props to plain arrays and scalars.
     *
     * @param array<string, mixed> $props Props
     * @return array<string, mixed>
     */
    protected function normalizePropValues(array $props): array
    {
        $encoded = json_encode($props);

        if (!is_string($encoded)) {
            return $props;
        }

        $decoded = json_decode($encoded, true);

        return is_array($decoded) ? $decoded : $props;
    }

    /**
     * Assemble the final devtools metadata array.
     *
     * @return array<string, mixed>
     */
    public function build(): array
    {
        $this->resolveRenderPropLines();

        $props = $this->pruneProps();

        $result = [
            'schemaVersion' => 1,
            'props' => $props,
            'component' => $this->component,
        ];

        if ($this->renderSource !== null) {
            $result['renderSource'] = $this->renderSource;
        }

        if ($this->route !== null) {
            $result['route'] = $this->route;
        }

        if ($this->routeAction !== null) {
            $result['route']['action'] = $this->routeAction;
        }

        if ($this->actionSource !== null) {
            $result['route']['actionSource'] = $this->actionSource;
        }

        if ($this->componentPath !== null) {
            $result['componentPath'] = $this->componentPath;
        }

        $propValues = $this->extractPropValues(array_keys($props));

        if ($propValues !== []) {
            $result['propValues'] = $propValues;
        }

        return $result;
    }
}
