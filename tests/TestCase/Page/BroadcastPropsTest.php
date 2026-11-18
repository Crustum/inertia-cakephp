<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\Test\TestCase\Page;

use Cake\Http\ServerRequest;
use Crustum\InertiaCakephp\Inertia;
use Crustum\InertiaCakephp\Page\Page;
use Crustum\InertiaCakephp\Support\Header;
use Crustum\InertiaCakephp\Test\TestCase\InertiaTestCase;
use RuntimeException;
use TestApp\Support\BroadcastOrderProperties;
use TestApp\Support\BroadcastOrderResource;
use TestApp\Support\BroadcastOrderSummary;
use TestApp\Support\BroadcastOrderUpdated;

/**
 * Broadcast props test.
 *
 * DevTools recorder tests travel with P7.
 */
class BroadcastPropsTest extends InertiaTestCase
{
    /**
     * Broadcast props with an explicit request.
     *
     * @param array<array-key, mixed> $props Props
     * @param \Cake\Http\ServerRequest|null $request Request
     * @return array{__inertia: array{props: array<array-key, mixed>}}
     */
    protected function broadcastProps(array $props, ?ServerRequest $request = null): array
    {
        return $this->inertia->broadcastProps($props, $request ?? $this->makeRequest('/broadcast'));
    }

    /**
     * Render a page and return its array form.
     *
     * @param array<array-key, mixed> $props Props
     * @param array<string, string> $headers Headers
     * @param string $component Component name
     * @param string $url URL
     * @param string $version Asset version
     * @param array<string, mixed> $shared Shared props
     * @return array<string, mixed>
     */
    protected function renderPage(
        array $props,
        array $headers = ['X-Inertia' => 'true'],
        string $component = 'Orders/Show',
        string $url = '/orders/1',
        string $version = '123',
        array $shared = [],
    ): array {
        $page = new Page($component, [], $props, 'app', $version);

        return $page->toArray($this->makeRequest($url, 'GET', $headers));
    }

    /**
     * Returns the Inertia props envelope and nothing else.
     *
     * @return void
     */
    public function testReturnsTheInertiaPropsEnvelopeAndNothingElse(): void
    {
        $payload = $this->broadcastProps([
            'order' => ['id' => 1],
        ]);

        $this->assertSame(['__inertia'], array_keys($payload));
        $this->assertSame(['props'], array_keys($payload['__inertia']));
        $this->assertSame(['order' => ['id' => 1]], $payload['__inertia']['props']);
    }

    /**
     * Arrayable value resolves to the same array as a page prop.
     *
     * @return void
     */
    public function testAnArrayableValueResolvesToTheSameArrayAsAPageProp(): void
    {
        $order = ['id' => 1, 'total' => 125];

        $page = $this->renderPage([
            'order' => BroadcastOrderResource::make($order),
        ]);

        $payload = $this->broadcastProps([
            'order' => BroadcastOrderResource::make($order),
        ]);

        $this->assertSame($page['props']['order'], $payload['__inertia']['props']['order']);
    }

    /**
     * Closure value resolves against the request.
     *
     * @return void
     */
    public function testAClosureValueResolves(): void
    {
        $payload = $this->broadcastProps([
            'path' => fn(ServerRequest $request): string => trim($request->getUri()->getPath(), '/'),
        ], $this->makeRequest('/orders/1'));

        $this->assertSame('orders/1', $payload['__inertia']['props']['path']);
    }

    /**
     * Arrayable value resolves.
     *
     * @return void
     */
    public function testAnArrayableValueResolves(): void
    {
        $payload = $this->broadcastProps([
            'order' => new BroadcastOrderSummary(),
        ]);

        $this->assertSame(['id' => 1, 'total' => 125], $payload['__inertia']['props']['order']);
    }

    /**
     * Every prop named in the payload is resolved.
     *
     * @return void
     */
    public function testEveryPropNamedInThePayloadIsResolved(): void
    {
        $payload = $this->broadcastProps([
            'order' => ['id' => 1],
            'deferred' => Inertia::defer(fn(): string => 'deferred-value'),
            'optional' => Inertia::optional(fn(): string => 'optional-value'),
        ]);

        $this->assertSame([
            'order' => ['id' => 1],
            'deferred' => 'deferred-value',
            'optional' => 'optional-value',
        ], $payload['__inertia']['props']);
    }

    /**
     * Rescued prop is left out of the payload.
     *
     * @return void
     */
    public function testARescuedPropIsLeftOutOfThePayload(): void
    {
        $payload = $this->broadcastProps([
            'order' => ['id' => 1],
            'stats' => Inertia::defer(function (): void {
                throw new RuntimeException('Rescue this broadcast prop');
            }, rescue: true),
        ]);

        $this->assertSame(['order' => ['id' => 1]], $payload['__inertia']['props']);
        $this->assertArrayNotHasKey('stats', $payload['__inertia']['props']);
    }

    /**
     * Rescued prop returned from a closure is left out of the payload.
     *
     * @return void
     */
    public function testARescuedPropReturnedFromAClosureIsLeftOutOfThePayload(): void
    {
        $payload = $this->broadcastProps([
            'order' => ['id' => 1],
            'stats' => fn() => Inertia::defer(function (): void {
                throw new RuntimeException('Rescue this broadcast prop');
            }, rescue: true),
        ]);

        $this->assertSame(['order' => ['id' => 1]], $payload['__inertia']['props']);
    }

    /**
     * Once prop the client already has is still broadcast.
     *
     * @return void
     */
    public function testAOncePropTheRequestingClientAlreadyHasIsStillBroadcast(): void
    {
        $request = $this->makeRequest('/orders/1', 'GET', [
            Header::INERTIA => 'true',
            Header::EXCEPT_ONCE_PROPS => 'settings',
        ]);

        $payload = $this->broadcastProps([
            'settings' => Inertia::once(fn(): array => ['theme' => 'dark']),
        ], $request);

        $this->assertSame(['theme' => 'dark'], $payload['__inertia']['props']['settings']);
    }

    /**
     * Partial reload headers do not filter the payload.
     *
     * @return void
     */
    public function testPartialReloadHeadersDoNotFilterThePayload(): void
    {
        $request = $this->makeRequest('/orders/1', 'GET', [
            Header::INERTIA => 'true',
            Header::PARTIAL_COMPONENT => 'Orders/Show',
            Header::PARTIAL_EXCEPT => 'order',
        ]);

        $payload = $this->broadcastProps([
            'order' => ['id' => 1],
        ], $request);

        $this->assertSame(['id' => 1], $payload['__inertia']['props']['order']);
    }

    /**
     * Always broadcast prop still resolves.
     *
     * @return void
     */
    public function testAnAlwaysBroadcastPropStillResolves(): void
    {
        $payload = $this->broadcastProps([
            'always' => Inertia::always('always-value'),
        ]);

        $this->assertSame('always-value', $payload['__inertia']['props']['always']);
    }

    /**
     * Dot path keys stay flat and literal.
     *
     * @return void
     */
    public function testDotPathKeysStayFlatAndLiteral(): void
    {
        $payload = $this->broadcastProps([
            'order.total' => 125,
        ]);

        $this->assertSame(['order.total' => 125], $payload['__inertia']['props']);
        $this->assertArrayNotHasKey('order', $payload['__inertia']['props']);
    }

    /**
     * Author's own sibling keys in broadcast with are untouched.
     *
     * @return void
     */
    public function testTheAuthorsOwnSiblingKeysInBroadcastWithAreUntouched(): void
    {
        $payload = (new BroadcastOrderUpdated())->broadcastWith();

        $this->assertSame(['id', 'event', '__inertia'], array_keys($payload));
        $this->assertSame(1, $payload['id']);
        $this->assertSame('order.updated', $payload['event']);
        $this->assertSame(['status' => 'paid'], $payload['__inertia']['props']);
    }

    /**
     * Multiple props resolve in one call.
     *
     * @return void
     */
    public function testMultiplePropsResolveInOneCall(): void
    {
        $payload = $this->broadcastProps([
            'order' => ['id' => 1],
            'status' => 'paid',
        ]);

        $this->assertSame([
            'order' => ['id' => 1],
            'status' => 'paid',
        ], $payload['__inertia']['props']);
    }

    /**
     * Numerically keyed property provider contributes its own keys.
     *
     * @return void
     */
    public function testANumericallyKeyedPropertyProviderContributesItsOwnKeys(): void
    {
        $payload = $this->broadcastProps([
            new BroadcastOrderProperties(),
        ]);

        $this->assertSame(['id' => 1, 'status' => 'paid'], $payload['__inertia']['props']);
    }
}
