<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\Test\TestCase\Prop;

use Cake\Core\Container;
use Cake\Http\ServerRequest;
use Cake\TestSuite\TestCase;
use Crustum\InertiaCakephp\Support\ContainerRegistry;
use TestApp\Support\CallableUser;
use TestApp\Support\ResolvableService;

/**
 * ResolvesCallablesTrait test.
 *
 * Adaptation coverage for container-based dependency resolution.
 */
class ResolvesCallablesTraitTest extends TestCase
{
    /**
     * Reset the registry after each test.
     *
     * @return void
     */
    protected function tearDown(): void
    {
        ContainerRegistry::setInstance(null);
        parent::tearDown();
    }

    /**
     * Services resolve from the container registry.
     *
     * @return void
     */
    public function testResolvesServiceFromContainer(): void
    {
        $container = new Container();
        $container->add(ResolvableService::class);
        ContainerRegistry::setInstance($container);

        $user = new CallableUser();
        $result = $user->resolve(fn(ResolvableService $service): string => $service->marker());

        $this->assertSame('resolved', $result);
    }

    /**
     * Request resolves from the container when registered.
     *
     * @return void
     */
    public function testResolvesRequestFromContainer(): void
    {
        $request = new ServerRequest();
        $container = new Container();
        $container->add(ServerRequest::class, $request);
        ContainerRegistry::setInstance($container);

        $user = new CallableUser();
        $result = $user->resolve(fn(ServerRequest $resolved): ServerRequest => $resolved);

        $this->assertSame($request, $result);
    }

    /**
     * Request resolves from the request cycle.
     *
     * @return void
     */
    public function testResolvesRequest(): void
    {
        ContainerRegistry::setInstance(new Container());

        $user = new CallableUser();
        $result = $user->resolve(fn(ServerRequest $request): ServerRequest => $request);

        $this->assertInstanceOf(ServerRequest::class, $result);
    }

    /**
     * Non-callables pass through untouched.
     *
     * @return void
     */
    public function testPassThrough(): void
    {
        $user = new CallableUser();

        $this->assertSame('date', $user->resolve('date'));
        $this->assertSame(42, $user->resolve(42));
    }
}
