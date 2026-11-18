<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\TestSuite;

use BackedEnum;
use Cake\Core\Configure;
use Cake\Utility\Hash;
use Closure;
use Crustum\InertiaCakephp\Prop\ArrayableInterface;
use Crustum\InertiaCakephp\Support\Header;
use LogicException;
use PHPUnit\Framework\Assert as PHPUnit;
use Psr\Http\Message\ResponseInterface;
use UnitEnum;

/**
 * Fluent Inertia page assertions.
 *
 * Cake-native port of the upstream testing assertions: scoped `has` / `where` /
 * `missing` checks with interaction tracking, `reload` / `reloadOnly` /
 * `reloadExcept` / `loadDeferredProps` follow-up requests through an injected
 * reloader, and `hasFlash` / `missingFlash` checks.
 *
 * Instances are created through `InertiaAssertionsTrait::assertInertia()` (which
 * wires the HTTP reloader) or directly through `fromArray()`, `fromPage()`,
 * and `fromResponse()` for unit tests with a hand-written reloader.
 */
class AssertableInertia
{
    /**
     * The page props in the current scope.
     *
     * @var array<array-key, mixed>
     */
    protected array $props;

    /**
     * The dot path to the current scope.
     *
     * @var string|null
     */
    protected ?string $path;

    /**
     * The Inertia component name for the page.
     *
     * @var string|null
     */
    protected ?string $component = null;

    /**
     * The current page URL.
     *
     * @var string|null
     */
    protected ?string $url = null;

    /**
     * The current asset version.
     *
     * @var string|null
     */
    protected ?string $version = null;

    /**
     * Whether history state should be encrypted.
     *
     * @var bool
     */
    protected bool $encryptHistory = false;

    /**
     * Whether history should be cleared.
     *
     * @var bool
     */
    protected bool $clearHistory = false;

    /**
     * The deferred props grouped by request group.
     *
     * @var array<string, array<int, string>>
     */
    protected array $deferredProps = [];

    /**
     * The flash data for the page.
     *
     * @var array<string, mixed>
     */
    protected array $flash = [];

    /**
     * The list of interacted property segments in the current scope.
     *
     * @var array<int, string>
     */
    protected array $interacted = [];

    /**
     * Reissues the page request with Inertia headers.
     *
     * Receives the page URL and the request headers, returns the page array.
     *
     * @var \Closure|null
     */
    protected ?Closure $reloader;

    /**
     * Create a new assertable instance.
     *
     * @param array<array-key, mixed> $props Properties in the current scope
     * @param string|null $path Dot path to the current scope
     * @param \Closure|null $reloader Page request reloader
     */
    public function __construct(array $props, ?string $path = null, ?Closure $reloader = null)
    {
        $this->props = $props;
        $this->path = $path;
        $this->reloader = $reloader;
    }

    /**
     * Create an instance from a props array.
     *
     * @param array<array-key, mixed> $props Page props
     * @param \Closure|null $reloader Page request reloader
     * @return static
     */
    public static function fromArray(array $props, ?Closure $reloader = null): static
    {
        return new static($props, null, $reloader);
    }

    /**
     * Create an instance from a page array.
     *
     * @param array<string, mixed> $page Page object
     * @param \Closure|null $reloader Page request reloader
     * @return static
     */
    public static function fromPage(array $page, ?Closure $reloader = null): static
    {
        $props = $page['props'] ?? [];
        PHPUnit::assertIsArray($props, 'Not a valid Inertia response.');

        $instance = static::fromArray($props, $reloader);
        $instance->component = isset($page['component']) && is_string($page['component'])
            ? $page['component']
            : null;
        $instance->url = isset($page['url']) && is_string($page['url']) ? $page['url'] : null;
        $instance->version = isset($page['version']) && is_string($page['version'])
            ? $page['version']
            : null;
        $instance->encryptHistory = isset($page['encryptHistory']);
        $instance->clearHistory = isset($page['clearHistory']);
        $instance->deferredProps = isset($page['deferredProps']) && is_array($page['deferredProps'])
            ? $page['deferredProps']
            : [];
        $instance->flash = isset($page['flash']) && is_array($page['flash']) ? $page['flash'] : [];

        return $instance;
    }

    /**
     * Create an instance from an HTTP response.
     *
     * @param \Psr\Http\Message\ResponseInterface $response HTTP response
     * @param \Closure|null $reloader Page request reloader
     * @return static
     */
    public static function fromResponse(ResponseInterface $response, ?Closure $reloader = null): static
    {
        $page = json_decode((string)$response->getBody(), true);

        if (
            !is_array($page)
            || !isset($page['component'], $page['props'], $page['url'], $page['version'])
        ) {
            PHPUnit::fail('Not a valid Inertia response.');
        }

        if (($page['preserveBigIntegers'] ?? false) === true) {
            $page['props'] = static::decodeBigIntegers($page['props']);
            $page['flash'] = static::decodeBigIntegers($page['flash'] ?? []);
        }

        return static::fromPage($page, $reloader);
    }

    /**
     * Turn big integer markers back into integers.
     *
     * Assertions run against the values that were passed to the response.
     *
     * @param array<array-key, mixed> $value Page props or flash data
     * @return array<array-key, mixed>
     */
    protected static function decodeBigIntegers(array $value): array
    {
        foreach ($value as $key => $nested) {
            if (!is_array($nested)) {
                continue;
            }

            $value[$key] = is_string($nested['$bigint'] ?? null)
                ? (int)$nested['$bigint']
                : static::decodeBigIntegers($nested);
        }

        return $value;
    }

    /**
     * Assert that the page uses the given component.
     *
     * @param string|null $value Expected component name
     * @param bool|null $shouldExist Force the page file existence check on or off
     * @return static
     */
    public function component(?string $value = null, ?bool $shouldExist = null): static
    {
        PHPUnit::assertSame($value, $this->component, 'Unexpected Inertia page component.');

        if ($shouldExist ?? (bool)Configure::read('InertiaCakephp.testing.ensure_pages_exist', true)) {
            PHPUnit::assertTrue(
                $value !== null && $this->findComponent($value),
                sprintf('Inertia page component file [%s] does not exist.', (string)$value),
            );
        }

        return $this;
    }

    /**
     * Assert that the current page URL matches the expected value.
     *
     * @param string $value Expected URL
     * @return static
     */
    public function url(string $value): static
    {
        PHPUnit::assertSame($value, $this->url, 'Unexpected Inertia page url.');

        return $this;
    }

    /**
     * Assert that the current asset version matches the expected value.
     *
     * @param string $value Expected version
     * @return static
     */
    public function version(string $value): static
    {
        PHPUnit::assertSame($value, $this->version, 'Unexpected Inertia asset version.');

        return $this;
    }

    /**
     * Assert that a prop exists, optionally with the expected size or scope.
     *
     * @param string|int $key Prop key or root size
     * @param \Closure|int|null $length Expected size, or a scope callback
     * @param \Closure|null $callback Scope callback
     * @return static
     */
    public function has(string|int $key, int|Closure|null $length = null, ?Closure $callback = null): static
    {
        if (is_int($key) && $length === null) {
            return $this->count($key);
        }

        $key = (string)$key;

        PHPUnit::assertTrue(
            Hash::check($this->props, $key),
            sprintf('Property [%s] does not exist.', $this->dotPath($key)),
        );

        $this->interactsWith($key);

        if ($callback instanceof Closure) {
            return $this->has($key, function (AssertableInertia $scope) use ($length, $callback): void {
                if (is_int($length)) {
                    $scope->count($length);
                }

                $scope->first($callback)->etc();
            });
        }

        if (is_callable($length)) {
            return $this->scope($key, $length);
        }

        if ($length !== null) {
            return $this->count($key, $length);
        }

        return $this;
    }

    /**
     * Assert that all of the given props exist.
     *
     * @param array<array-key, string|int>|string $keys Prop keys or key-to-count map
     * @return static
     */
    public function hasAll(array|string $keys): static
    {
        foreach ((array)$keys as $prop => $count) {
            if (is_int($prop)) {
                $this->has((string)$count);
            } elseif (is_int($count)) {
                $this->has($prop, $count);
            } else {
                $this->has($prop);
            }
        }

        return $this;
    }

    /**
     * Assert that the given prop does not exist.
     *
     * @param string $key Prop key
     * @return static
     */
    public function missing(string $key): static
    {
        PHPUnit::assertNotTrue(
            Hash::check($this->props, $key),
            sprintf('Property [%s] was found while it was expected to be missing.', $this->dotPath($key)),
        );

        return $this;
    }

    /**
     * Assert that none of the given props exist.
     *
     * @param array<array-key, string>|string $keys Prop keys
     * @return static
     */
    public function missingAll(array|string $keys): static
    {
        foreach ((array)$keys as $prop) {
            $this->missing((string)$prop);
        }

        return $this;
    }

    /**
     * Assert that a prop matches the expected value.
     *
     * @param string $key Prop key
     * @param \Closure|mixed $expected Expected value or truth-test callback
     * @return static
     */
    public function where(string $key, mixed $expected): static
    {
        $this->has($key);

        $actual = $this->prop($key);

        if ($expected instanceof Closure) {
            PHPUnit::assertTrue(
                $expected(is_array($actual) ? collection($actual) : $actual),
                sprintf('Property [%s] was marked as invalid using a closure.', $this->dotPath($key)),
            );

            return $this;
        }

        $expected = $expected instanceof ArrayableInterface
            ? $expected->toArray()
            : $this->enumValue($expected);

        $this->ensureSorted($expected);
        $this->ensureSorted($actual);

        PHPUnit::assertSame(
            $expected,
            $actual,
            sprintf('Property [%s] does not match the expected value.', $this->dotPath($key)),
        );

        return $this;
    }

    /**
     * Assert that the prop is of the expected size.
     *
     * @param string|int $key Prop key or root size
     * @param int|null $length Expected size
     * @return static
     */
    public function count(string|int $key, ?int $length = null): static
    {
        if ($length === null) {
            PHPUnit::assertCount(
                (int)$key,
                $this->props,
                'Root level does not have the expected size.',
            );

            return $this;
        }

        PHPUnit::assertCount(
            $length,
            $this->prop((string)$key),
            sprintf('Property [%s] does not have the expected size.', $this->dotPath((string)$key)),
        );

        return $this;
    }

    /**
     * Instantiate a new scope on the first child element.
     *
     * @param \Closure $callback Scope callback
     * @return static
     */
    public function first(Closure $callback): static
    {
        $props = $this->props;

        $path = $this->dotPath();

        PHPUnit::assertNotEmpty($props, $path === ''
            ? 'Cannot scope directly onto the first element of the root level because it is empty.'
            : sprintf('Cannot scope directly onto the first element of property [%s] because it is empty.', $path));

        $key = (string)array_keys($props)[0];

        $this->interactsWith($key);

        return $this->scope($key, $callback);
    }

    /**
     * Instantiate a new scope on each child element.
     *
     * @param \Closure $callback Scope callback
     * @return static
     */
    public function each(Closure $callback): static
    {
        $props = $this->props;

        $path = $this->dotPath();

        PHPUnit::assertNotEmpty($props, $path === ''
            ? 'Cannot scope directly onto each element of the root level because it is empty.'
            : sprintf('Cannot scope directly onto each element of property [%s] because it is empty.', $path));

        foreach (array_keys($props) as $key) {
            $this->interactsWith((string)$key);

            $this->scope((string)$key, $callback);
        }

        return $this;
    }

    /**
     * Disables the interaction check for the current scope.
     *
     * @return static
     */
    public function etc(): static
    {
        $this->interacted = array_keys($this->props);

        return $this;
    }

    /**
     * Assert that all properties have been interacted with.
     *
     * @return void
     */
    public function interacted(): void
    {
        PHPUnit::assertSame(
            [],
            array_diff(array_keys($this->props), $this->interacted),
            $this->path !== null && $this->path !== ''
                ? sprintf('Unexpected properties were found in scope [%s].', $this->path)
                : 'Unexpected properties were found on the root level.',
        );
    }

    /**
     * Reload the Inertia page and perform assertions on the response.
     *
     * @param \Closure|null $callback Reload assertions
     * @param array<int, string>|string|null $only Props to include
     * @param array<int, string>|string|null $except Props to exclude
     * @return static
     */
    public function reload(
        ?Closure $callback = null,
        array|string|null $only = null,
        array|string|null $except = null,
    ): static {
        if (is_array($only)) {
            $only = implode(',', $only);
        }

        if (is_array($except)) {
            $except = implode(',', $except);
        }

        $headers = [Header::VERSION => $this->version ?? ''];

        if ($only !== null && trim($only) !== '') {
            $headers[Header::PARTIAL_COMPONENT] = (string)$this->component;
            $headers[Header::PARTIAL_ONLY] = $only;
        }

        if ($except !== null && trim($except) !== '') {
            $headers[Header::PARTIAL_COMPONENT] = (string)$this->component;
            $headers[Header::PARTIAL_EXCEPT] = $except;
        }

        $assertable = static::fromPage($this->reloadRequest($headers), $this->reloader);

        $assertable->component($this->component);
        $assertable->url((string)$this->url);
        $assertable->version($this->version ?? '');

        if ($callback instanceof Closure) {
            $callback($assertable);
        }

        return $this;
    }

    /**
     * Reload the page as a partial request with only the specified props.
     *
     * @param array<int, string>|string $only Props to include
     * @param \Closure|null $callback Reload assertions
     * @return static
     */
    public function reloadOnly(array|string $only, ?Closure $callback = null): static
    {
        return $this->reload(function (AssertableInertia $assertable) use ($only, $callback): void {
            $assertable->hasAll(is_array($only) ? $only : explode(',', $only));

            if ($callback instanceof Closure) {
                $callback($assertable);
            }
        }, $only);
    }

    /**
     * Reload the page as a partial request excluding the specified props.
     *
     * @param array<int, string>|string $except Props to exclude
     * @param \Closure|null $callback Reload assertions
     * @return static
     */
    public function reloadExcept(array|string $except, ?Closure $callback = null): static
    {
        return $this->reload(function (AssertableInertia $assertable) use ($except, $callback): void {
            $assertable->missingAll(is_array($except) ? $except : explode(',', $except));

            if ($callback instanceof Closure) {
                $callback($assertable);
            }
        }, null, $except);
    }

    /**
     * Load the deferred props for the given groups and assert the response.
     *
     * @param \Closure|array<int, string>|string $groupsOrCallback Groups or assertions
     * @param \Closure|null $callback Deferred assertions
     * @return static
     */
    public function loadDeferredProps(Closure|array|string $groupsOrCallback, ?Closure $callback = null): static
    {
        $callback = $groupsOrCallback instanceof Closure ? $groupsOrCallback : $callback;

        $groups = $groupsOrCallback instanceof Closure
            ? array_keys($this->deferredProps)
            : (array)$groupsOrCallback;

        $props = collection($groups)
            ->unfold(fn(string $group): array => $this->deferredProps[$group] ?? [])
            ->toList();

        return $this->reloadOnly(implode(',', $props), $callback);
    }

    /**
     * Assert that the flash data contains the given key.
     *
     * @param string $key Flash key in dot notation
     * @param mixed $expected Expected value
     * @param string $message Failure message appended on failure
     * @return static
     */
    public function hasFlash(string $key, mixed $expected = null, string $message = ''): static
    {
        if (func_num_args() === 1) {
            static::assertFlashHas($this->flash, $key);
        } elseif (func_num_args() === 2) {
            static::assertFlashHas($this->flash, $key, $expected);
        } else {
            static::assertFlashHas($this->flash, $key, $expected, $message);
        }

        return $this;
    }

    /**
     * Assert that the flash data does not contain the given key.
     *
     * @param string $key Flash key in dot notation
     * @param string $message Failure message appended on failure
     * @return static
     */
    public function missingFlash(string $key, string $message = ''): static
    {
        static::assertFlashMissing($this->flash, $key, $message);

        return $this;
    }

    /**
     * Assert that the given flash data contains the key.
     *
     * @param array<string, mixed> $flash Flash data
     * @param string $key Flash key in dot notation
     * @param mixed $expected Expected value
     * @param string $message Failure message appended on failure
     * @return void
     */
    public static function assertFlashHas(array $flash, string $key, mixed $expected = null, string $message = ''): void
    {
        PHPUnit::assertTrue(
            Hash::check($flash, $key),
            static::flashMessage(sprintf('Inertia Flash Data is missing key [%s].', $key), $message),
        );

        if (func_num_args() > 2) {
            PHPUnit::assertSame(
                $expected,
                Hash::get($flash, $key),
                static::flashMessage(
                    sprintf('Inertia Flash Data [%s] does not match expected value.', $key),
                    $message,
                ),
            );
        }
    }

    /**
     * Assert that the given flash data does not contain the key.
     *
     * @param array<string, mixed> $flash Flash data
     * @param string $key Flash key in dot notation
     * @param string $message Failure message appended on failure
     * @return void
     */
    public static function assertFlashMissing(array $flash, string $key, string $message = ''): void
    {
        PHPUnit::assertFalse(
            Hash::check($flash, $key),
            static::flashMessage(sprintf('Inertia Flash Data has unexpected key [%s].', $key), $message),
        );
    }

    /**
     * Append a custom failure message to an assertion message.
     *
     * @param string $message Assertion message
     * @param string $extra Custom message
     * @return string
     */
    protected static function flashMessage(string $message, string $extra): string
    {
        if ($extra === '') {
            return $message;
        }

        return $message . ' ' . $extra;
    }

    /**
     * Convert the instance to an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return array_merge(
            [
                'component' => $this->component,
                'props' => $this->props,
                'url' => $this->url,
                'version' => $this->version,
                'flash' => $this->flash,
            ],
            $this->encryptHistory ? ['encryptHistory' => true] : [],
            $this->clearHistory ? ['clearHistory' => true] : [],
        );
    }

    /**
     * Reissue the page request through the injected reloader.
     *
     * @param array<string, string> $headers Inertia request headers
     * @return array<string, mixed> Page object
     */
    protected function reloadRequest(array $headers): array
    {
        if (!$this->reloader instanceof Closure) {
            throw new LogicException(
                'Reloading requires a request reloader. Build the instance through InertiaAssertionsTrait::assertInertia().',
            );
        }

        $reloader = $this->reloader;

        return $reloader((string)$this->url, $headers);
    }

    /**
     * Compose the absolute dot path to the given key.
     *
     * @param string $key Prop key
     * @return string
     */
    protected function dotPath(string $key = ''): string
    {
        if ($this->path === null || $this->path === '') {
            return $key;
        }

        return rtrim(implode('.', [$this->path, $key]), '.');
    }

    /**
     * Retrieve a prop within the current scope using dot notation.
     *
     * @param string|null $key Prop key
     * @return mixed
     */
    protected function prop(?string $key = null): mixed
    {
        if ($key === null || $key === '') {
            return $this->props;
        }

        return Hash::get($this->props, $key);
    }

    /**
     * Instantiate a new scope at the path of the given key.
     *
     * @param string $key Prop key
     * @param \Closure $callback Scope callback
     * @return static
     */
    protected function scope(string $key, Closure $callback): static
    {
        $props = $this->prop($key);
        $path = $this->dotPath($key);

        PHPUnit::assertIsArray($props, sprintf('Property [%s] is not scopeable.', $path));

        $scope = new static($props, $path, $this->reloader);
        $callback($scope);
        $scope->interacted();

        return $this;
    }

    /**
     * Marks the property as interacted.
     *
     * @param string $key Prop key
     * @return void
     */
    protected function interactsWith(string $key): void
    {
        $segment = str_contains($key, '.') ? (string)strstr($key, '.', true) : $key;

        if (!in_array($segment, $this->interacted, true)) {
            $this->interacted[] = $segment;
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
                if (is_file(rtrim((string)$path, DS) . DS . $component . '.' . $extension)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Ensures that all properties are sorted the same way, recursively.
     *
     * @param mixed $value Value to sort
     * @return void
     */
    protected function ensureSorted(mixed &$value): void
    {
        if (!is_array($value)) {
            return;
        }

        foreach ($value as &$arg) {
            $this->ensureSorted($arg);
        }

        unset($arg);

        ksort($value);
    }

    /**
     * Unwrap a backed enum, unit enum, or plain value.
     *
     * @param mixed $value Value to unwrap
     * @return mixed
     */
    protected function enumValue(mixed $value): mixed
    {
        if ($value instanceof BackedEnum) {
            return $value->value;
        }

        if ($value instanceof UnitEnum) {
            return $value->name;
        }

        return $value;
    }
}
