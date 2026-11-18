<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\DevTool\Middleware;

use Cake\Http\ServerRequest;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Prevent previous URL tracking middleware.
 */
class PreventPreviousUrlTrackingMiddleware implements MiddlewareInterface
{
    /**
     * Mark the request as XHR so it is not stored as the previous URL.
     *
     * @param \Psr\Http\Message\ServerRequestInterface $request Request
     * @param \Psr\Http\Server\RequestHandlerInterface $handler Handler
     * @return \Psr\Http\Message\ResponseInterface
     */
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        assert($request instanceof ServerRequest);

        return $handler->handle($request->withHeader('X-Requested-With', 'XMLHttpRequest'));
    }
}
