<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\DevTool\Middleware;

use Cake\Core\Configure;
use Cake\Http\Response;
use Cake\Http\ServerRequest;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Devtools authorize middleware.
 */
class AuthorizeMiddleware implements MiddlewareInterface
{
    /**
     * Gate callback.
     *
     * @var callable|null
     */
    protected mixed $gate = null;

    /**
     * Create a new middleware instance.
     *
     * @param callable|null $gate Gate callback receiving the user
     */
    public function __construct(?callable $gate = null)
    {
        $this->gate = $gate;
    }

    /**
     * Authorize the devtools request.
     *
     * @param \Psr\Http\Message\ServerRequestInterface $request Request
     * @param \Psr\Http\Server\RequestHandlerInterface $handler Handler
     * @return \Psr\Http\Message\ResponseInterface
     */
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        assert($request instanceof ServerRequest);

        if ($this->allows($request)) {
            return $handler->handle($request);
        }

        return (new Response())
            ->withStatus(403)
            ->withType('application/json')
            ->withStringBody((string)json_encode(['message' => 'Forbidden.']));
    }

    /**
     * Determine if the request is allowed.
     *
     * @param \Cake\Http\ServerRequest $request Current request
     * @return bool
     */
    protected function allows(ServerRequest $request): bool
    {
        if ((bool)Configure::read('debug', false)) {
            return true;
        }

        $gate = $this->gate ?? Configure::read('InertiaCakephp.devtools.gate');

        if (!is_callable($gate)) {
            return false;
        }

        return (bool)$gate($request->getAttribute('identity'), $request);
    }
}
