<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\Page;

use BackedEnum;
use Cake\Http\ServerRequest;
use Closure;
use Crustum\InertiaCakephp\DevTool\DevTool;
use Crustum\InertiaCakephp\Prop\PreservesBigIntegersTrait;
use Crustum\InertiaCakephp\Prop\PropsResolver;
use Crustum\InertiaCakephp\Prop\ProvidesInertiaProperties;
use Crustum\InertiaCakephp\Prop\ResolvesCallablesTrait;
use Crustum\InertiaCakephp\Support\SessionKey;
use UnitEnum;

/**
 * Inertia page value object.
 *
 * Pure page data; rendering into an HTTP response lives in PageFactory.
 */
class Page
{
    use PreservesBigIntegersTrait;
    use ResolvesCallablesTrait;

    /**
     * The name of the root component.
     *
     * @var string
     */
    protected string $component;

    /**
     * The shared properties.
     *
     * @var array<array-key, mixed>
     */
    protected array $sharedProps;

    /**
     * The page props.
     *
     * @var array<array-key, mixed>
     */
    protected array $props;

    /**
     * The name of the root view.
     *
     * @var string
     */
    protected string $rootView;

    /**
     * The asset version.
     *
     * @var string
     */
    protected string $version;

    /**
     * Indicates if the browser history should be cleared.
     *
     * @var bool
     */
    protected bool $clearHistory;

    /**
     * Indicates if the browser history should be encrypted.
     *
     * @var bool
     */
    protected bool $encryptHistory;

    /**
     * Indicates if the URL fragment should be preserved across redirects.
     *
     * @var bool
     */
    protected bool $preserveFragment;

    /**
     * The URL resolver callback.
     *
     * @var \Closure|null
     */
    protected ?Closure $urlResolver;

    /**
     * The view data.
     *
     * @var array<string, mixed>
     */
    protected array $viewData = [];

    /**
     * Pending flash data set without a request.
     *
     * @var array<string, mixed>
     */
    protected array $pendingFlash = [];

    /**
     * Create a new Inertia page instance.
     *
     * @param string $component Component name
     * @param array<array-key, mixed> $sharedProps Shared props
     * @param array<array-key, mixed> $props Page props
     * @param string $rootView Root view name
     * @param string $version Asset version
     * @param bool $clearHistory Clear history flag
     * @param bool $encryptHistory Encrypt history flag
     * @param bool $preserveFragment Preserve fragment flag
     * @param \Closure|null $urlResolver URL resolver callback
     * @param bool $preserveBigIntegers Preserve big integers flag
     */
    public function __construct(
        string $component,
        array $sharedProps = [],
        array $props = [],
        string $rootView = 'app',
        string $version = '',
        bool $clearHistory = false,
        bool $encryptHistory = false,
        bool $preserveFragment = false,
        ?Closure $urlResolver = null,
        bool $preserveBigIntegers = false,
    ) {
        $this->component = $component;
        $this->sharedProps = $sharedProps;
        $this->props = $props;
        $this->rootView = $rootView;
        $this->version = $version;
        $this->clearHistory = $clearHistory;
        $this->encryptHistory = $encryptHistory;
        $this->preserveFragment = $preserveFragment;
        $this->urlResolver = $urlResolver;
        $this->preserveBigIntegers = $preserveBigIntegers;
    }

    /**
     * Add additional properties to the page.
     *
     * @param \Crustum\InertiaCakephp\Prop\ProvidesInertiaProperties|array<string, mixed>|string $key Key, map, or provider
     * @param mixed $value Value
     * @return static
     */
    public function with(string|array|ProvidesInertiaProperties $key, mixed $value = null): static
    {
        if ($key instanceof ProvidesInertiaProperties) {
            $this->props[] = $key;
        } elseif (is_array($key)) {
            $this->props = array_merge($this->props, $key);
        } else {
            $this->props[$key] = $value;
        }

        return $this;
    }

    /**
     * Add additional data to the view.
     *
     * @param array<string, mixed>|string $key Key or map
     * @param mixed $value Value
     * @return static
     */
    public function withViewData(string|array $key, mixed $value = null): static
    {
        if (is_array($key)) {
            $this->viewData = array_merge($this->viewData, $key);
        } else {
            $this->viewData[$key] = $value;
        }

        return $this;
    }

    /**
     * Get the view data.
     *
     * @return array<string, mixed>
     */
    public function getViewData(): array
    {
        return $this->viewData;
    }

    /**
     * Set the root view.
     *
     * @param string $rootView Root view name
     * @return static
     */
    public function rootView(string $rootView): static
    {
        $this->rootView = $rootView;

        return $this;
    }

    /**
     * Preserve integers outside JavaScript's safe range as BigInt values.
     *
     * @param bool $preserve Flag value
     * @return static
     */
    public function preserveBigIntegers(bool $preserve = true): static
    {
        $this->preserveBigIntegers = $preserve;

        return $this;
    }

    /**
     * Set pending flash data.
     *
     * @param array<string, mixed> $flash Flash data
     * @return static
     */
    public function setPendingFlash(array $flash): static
    {
        $this->pendingFlash = $flash;

        return $this;
    }

    /**
     * Add flash data to the page.
     *
     * @param \BackedEnum|\UnitEnum|array<string, mixed>|string $key Key or map
     * @param mixed $value Value
     * @return static
     */
    public function flash(BackedEnum|UnitEnum|string|array $key, mixed $value = null): static
    {
        if (!is_array($key)) {
            $key = match (true) {
                $key instanceof BackedEnum => (string)$key->value,
                $key instanceof UnitEnum => $key->name,
                default => $key,
            };

            $key = [$key => $value];
        }

        $this->pendingFlash = array_merge($this->pendingFlash, $key);

        return $this;
    }

    /**
     * Get the root view.
     *
     * @return string
     */
    public function getRootView(): string
    {
        return $this->rootView;
    }

    /**
     * Get the component name.
     *
     * @return string
     */
    public function getComponent(): string
    {
        return $this->component;
    }

    /**
     * Convert the page to its array form.
     *
     * @param \Cake\Http\ServerRequest $request Current request
     * @return array<string, mixed>
     */
    public function toArray(ServerRequest $request): array
    {
        $resolver = new PropsResolver($request, $this->component);
        [$resolvedProps, $resolvedMetadata] = $resolver->resolve($this->sharedProps, $this->props);

        $resolvedProps = $this->encodeBigIntegersWhenEnabled($resolvedProps);

        $page = array_merge(
            [
                'component' => $this->component,
                'props' => $resolvedProps,
                'url' => $this->getUrl($request),
                'version' => $this->version,
            ],
            $resolvedMetadata,
            $this->resolvePreserveBigIntegers(),
            $this->resolveClearHistory(),
            $this->resolveEncryptHistory(),
            $this->resolveFlashData($request),
            $this->resolvePreserveFragment(),
        );

        DevTool::recorder($request)?->pageRendered($request, $page, $resolvedProps);

        return $page;
    }

    /**
     * Resolve the clear history flag.
     *
     * @return array<string, mixed>
     */
    protected function resolveClearHistory(): array
    {
        return $this->clearHistory ? ['clearHistory' => true] : [];
    }

    /**
     * Resolve the encrypt history flag.
     *
     * @return array<string, mixed>
     */
    protected function resolveEncryptHistory(): array
    {
        return $this->encryptHistory ? ['encryptHistory' => true] : [];
    }

    /**
     * Resolve flash data from the session.
     *
     * Merges explicit flash data (pending API calls, `inertia.flash_data`)
     * with CakePHP `FlashComponent` messages (`Flash.{bag}` stacks), so
     * framework flashes reach Inertia pages without host wiring. Explicit
     * keys always win over derived ones.
     *
     * @param \Cake\Http\ServerRequest $request Current request
     * @return array<string, mixed>
     */
    protected function resolveFlashData(ServerRequest $request): array
    {
        $sessionFlash = $request->getSession()->consume(SessionKey::FLASH_DATA);

        $flash = array_merge(
            $this->resolveCakeFlash($request),
            $this->pendingFlash,
            is_array($sessionFlash) ? $sessionFlash : [],
        );

        if ($flash === []) {
            return [];
        }

        return ['flash' => $this->encodeBigIntegersWhenEnabled($flash)];
    }

    /**
     * Map CakePHP `FlashComponent` stacks to the Inertia flash contract.
     *
     * Every bag contributes its messages to the ordered `toasts` list
     * (`{type, message, bag}`); the default bag additionally provides the
     * single `toast` entry (`{type, message}`) the clients consume, last
     * message wins. Consumes the `Flash` session key like `FlashHelper`
     * does on read; this only runs while building an Inertia page.
     *
     * @param \Cake\Http\ServerRequest $request Current request
     * @return array<string, mixed>
     */
    protected function resolveCakeFlash(ServerRequest $request): array
    {
        $stored = $request->getSession()->consume('Flash');
        if (!is_array($stored) || $stored === []) {
            return [];
        }

        $toasts = [];
        $toast = null;
        foreach ($stored as $bag => $messages) {
            if (!is_array($messages)) {
                continue;
            }

            foreach (array_values($messages) as $message) {
                if (!is_array($message) || !isset($message['message'])) {
                    continue;
                }

                $entry = [
                    'type' => $this->flashType((string)($message['element'] ?? ''), (string)$bag),
                    'message' => (string)$message['message'],
                    'bag' => (string)$bag,
                ];
                $toasts[] = $entry;
                if ($bag === 'flash') {
                    $toast = ['type' => $entry['type'], 'message' => $entry['message']];
                }
            }
        }

        $flash = [];
        if ($toasts !== []) {
            $flash['toasts'] = $toasts;
        }

        if ($toast !== null) {
            $flash['toast'] = $toast;
        }

        return $flash;
    }

    /**
     * Map a CakePHP flash element to an Inertia toast type.
     *
     * Elements are stored as `flash/{name}` (plugin flashes as
     * `Plugin.flash/{name}`); anything outside the toast vocabulary
     * falls back to the bag name when it matches, else `info`.
     *
     * @param string $element Element name
     * @param string $bag Flash bag name
     * @return string
     */
    protected function flashType(string $element, string $bag): string
    {
        $short = strtolower((string)preg_replace('/^.*\//', '', $element));
        if (in_array($short, ['success', 'error', 'warning', 'info'], true)) {
            return $short;
        }

        $bag = strtolower($bag);
        if (in_array($bag, ['success', 'error', 'warning', 'info'], true)) {
            return $bag;
        }

        return 'info';
    }

    /**
     * Resolve the preserve big integers flag.
     *
     * @return array<string, mixed>
     */
    protected function resolvePreserveBigIntegers(): array
    {
        return $this->preserveBigIntegers ? ['preserveBigIntegers' => true] : [];
    }

    /**
     * Resolve the preserve fragment flag.
     *
     * @return array<string, mixed>
     */
    protected function resolvePreserveFragment(): array
    {
        return $this->preserveFragment ? ['preserveFragment' => true] : [];
    }

    /**
     * Get the URL from the request while preserving the trailing slash.
     *
     * @param \Cake\Http\ServerRequest $request Current request
     * @return string
     */
    protected function getUrl(ServerRequest $request): string
    {
        if ($this->urlResolver instanceof Closure) {
            $resolver = $this->urlResolver;

            return (string)$resolver($request);
        }

        $path = $request->getUri()->getPath();
        if ($path === '' || $path[0] !== '/') {
            $path = '/' . $path;
        }

        $query = $request->getUri()->getQuery();

        return $query !== '' ? "{$path}?{$query}" : $path;
    }
}
