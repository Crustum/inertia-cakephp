<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\Test\TestCase;

use Authentication\Middleware\AuthenticationMiddleware;
use Cake\Http\MiddlewareQueue;
use Crustum\InertiaCakephp\InertiaCakephpPlugin;
use Crustum\InertiaCakephp\Middleware\InertiaMiddleware;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Plugin middleware registration test.
 */
class InertiaCakephpPluginTest extends InertiaTestCase
{
    /**
     * Minimal middleware standing in for the authentication layer.
     *
     * @return \Psr\Http\Server\MiddlewareInterface
     */
    protected function authMiddleware(): MiddlewareInterface
    {
        return new class implements MiddlewareInterface {
            /**
             * @inheritDoc
             */
            public function process(
                ServerRequestInterface $request,
                RequestHandlerInterface $handler,
            ): ResponseInterface {
                return $handler->handle($request);
            }
        };
    }

    /**
     * Middleware class names in queue order.
     *
     * @param \Cake\Http\MiddlewareQueue $queue Queue
     * @return array<int, object|string>
     */
    protected function queueOrder(MiddlewareQueue $queue): array
    {
        $order = [];
        foreach ($queue as $middleware) {
            $order[] = $middleware;
        }

        return $order;
    }

    /**
     * Inertia middleware lands right after the authentication middleware.
     *
     * @return void
     */
    public function testMiddlewareIsInsertedAfterAuthentication(): void
    {
        $auth = new class extends AuthenticationMiddleware {
            /**
             * @inheritDoc
             */
            public function __construct()
            {
            }
        };

        $queue = (new MiddlewareQueue())
            ->add($this->authMiddleware())
            ->add($auth);

        $queue = (new InertiaCakephpPlugin())->middleware($queue);

        $order = $this->queueOrder($queue);

        $position = null;
        foreach ($order as $index => $middleware) {
            if ($middleware instanceof InertiaMiddleware) {
                $position = $index;
            }
        }

        $this->assertNotNull($position);
        $this->assertInstanceOf(AuthenticationMiddleware::class, $order[$position - 1]);
    }

    /**
     * Without authentication middleware the registration falls back to queue end.
     *
     * @return void
     */
    public function testMiddlewareFallsBackToQueueEnd(): void
    {
        $queue = (new MiddlewareQueue())->add($this->authMiddleware());

        $queue = (new InertiaCakephpPlugin())->middleware($queue);

        $order = $this->queueOrder($queue);

        $this->assertInstanceOf(InertiaMiddleware::class, end($order));
    }

    /**
     * Registration never duplicates the middleware.
     *
     * @return void
     */
    public function testMiddlewareIsRegisteredOnce(): void
    {
        $plugin = new InertiaCakephpPlugin();
        $queue = $plugin->middleware(new MiddlewareQueue());
        $queue = $plugin->middleware($queue);

        $count = 0;
        foreach ($queue as $middleware) {
            if ($middleware instanceof InertiaMiddleware) {
                $count++;
            }
        }

        $this->assertSame(1, $count);
    }
}
